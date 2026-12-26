<?php

namespace App\Http\Controllers\Backend\PaymentMethodsV2;

use App\Http\Controllers\Backend\PaymentMethodController;
use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Métodos de Pago v2 — Ficha Ver / Crear / Editar (Ecommerce-payment-methods.dc.html). Guarda con las reglas de
 * PaymentMethodController (pantalla clásica) más las del diseño. Las claves de cobro no van aquí: viven en Integraciones.
 */
class FichaController extends Controller
{
    public const TABS = [
        'general' => ['General', 'info'], 'detalle' => ['Detalle del método', 'sliders'],
        'disponibilidad' => ['Disponibilidad', 'filter'], 'historial' => ['Historial', 'history'],
    ];

    public function create(Request $request)
    {
        $m = new PaymentMethod(['type' => 'transferencia', 'name' => '', 'is_active' => true, 'channels' => ['online']]);
        $m->allows_invoicing = true;
        $note = null;
        if ($src = PaymentMethod::find((int) $request->query('copiar'))) {
            $m = $src->replicate();
            $m->name = mb_substr($src->name, 0, 92) . ' (copia)';
            $m->is_active = false;
            $note = 'Copia de «' . $src->name . '»: nace inactiva.';
        }
        $m->sort_order = (int) PaymentMethod::max('sort_order') + 1;

        return $this->page($m, 'crear', $request, $note);
    }

    public function show(Request $request, PaymentMethod $method)
    {
        return $this->page($method, 'ver', $request);
    }

    public function edit(Request $request, PaymentMethod $method)
    {
        return $this->page($method, 'editar', $request);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new PaymentMethod(), 'Método creado');
    }

    public function update(Request $request, PaymentMethod $method): JsonResponse
    {
        return $this->save($request, $method, 'Método guardado');
    }

    private function save(Request $request, PaymentMethod $m, string $done): JsonResponse
    {
        $this->check($request, $m);
        $classic = app(PaymentMethodController::class);
        $data = $classic->validatePaymentMethod($request);

        if ($data['type'] !== 'transferencia') {
            $data = array_merge($data, ['bank_name' => null, 'clabe' => null, 'account_number' => null, 'beneficiary_name' => null]);
        }
        // «Llave pública» ya no se captura aquí; la que guardó la pantalla clásica se conserva con el mismo procesador.
        $old = $m->details ?? [];
        if (array_key_exists('llave_publica', $data['details'] ?? []) && ($old['processor'] ?? null) === $data['details']['processor']) {
            $data['details']['llave_publica'] = $old['llave_publica'] ?? null;
        }
        $classic->fillPaymentMethod($m, $data, $request)->save();

        return response()->json(['ok' => true, 'id' => $m->id, 'url' => PaymentMethodsData::showUrl($m->id), 'message' => $done . ': «' . $m->name . '»']);
    }

    /** Reglas del diseño con el mensaje en el campo que corresponde; limpia nombre y CLABE antes de validar. */
    private function check(Request $request, PaymentMethod $current): void
    {
        $text = fn (string $k) => is_scalar($v = $request->input($k)) ? trim((string) $v) : '';
        $name = preg_replace('/\s+/u', ' ', $text('name'));
        $clabe = preg_replace('/\s+/', '', $text('clabe'));
        $request->merge(['name' => $name, 'clabe' => $clabe !== '' ? $clabe : null]);
        $type = $text('type');
        $e = [];

        if (! isset(PaymentMethodsData::TYPES[$type])) {
            $e['type'] = 'Elige el tipo de método.';
        }
        if ($name === '') {
            $e['name'] = 'El nombre del método es obligatorio.';
        } elseif (mb_strlen($name) > 100) {
            $e['name'] = 'El nombre admite hasta 100 caracteres.';
        } elseif (mb_strtolower($name) !== mb_strtolower((string) $current->name) && PaymentMethodsData::nameTaken($name, $current->id)) {
            $e['name'] = 'Ya existe un método de pago llamado «' . $name . '».';
        }
        foreach (['description' => ['La descripción', 140], 'logo_url' => ['La URL del logo', 255], 'bank_name' => ['El banco', 100], 'account_number' => ['El número de cuenta', 30],
            'beneficiary_name' => ['El beneficiario', 150], 'details.swift_aba' => ['SWIFT / ABA', 34], 'details.convenio' => ['El convenio', 150], 'details.instrucciones' => ['Las instrucciones', 500]] as $k => [$l, $max]) {
            if (mb_strlen($text($k)) > $max) {
                $e[$k] = $l . ($k === 'details.instrucciones' ? ' admiten' : ' admite') . ' hasta ' . $max . ' caracteres.';
            }
        }
        if ($text('sort_order') !== '' && (! ctype_digit($text('sort_order')) || (int) $text('sort_order') > 9999)) {
            $e['sort_order'] = 'El orden debe ser un número entero de 0 a 9999.';
        }
        $number = function (string $k, string $label, ?float $max = null) use ($text, &$e): ?float {
            $v = $text($k);
            if ($v === '') {
                return null;
            }
            if (! is_numeric($v) || (float) $v < 0 || (float) $v > ($max ?? 9999999999)) {
                $e[$k] = $label . ($max !== null ? ' debe estar entre 0 y ' . (int) $max . '.' : ' debe ser un número mayor o igual a 0.');

                return null;
            }

            return (float) $v;
        };
        if ($type === 'transferencia' && $clabe !== '' && ! preg_match('/^\d{18}$/', $clabe)) {
            $e['clabe'] = 'La CLABE debe tener 18 dígitos (tiene ' . strlen($clabe) . ').';
        }
        if (in_array($type, ['pasarela', 'digital'], true)) {
            if ($type === 'pasarela' && ! isset(PaymentMethodsData::PROCESSORS[$text('details.processor')])) {
                $e['details.processor'] = 'Selecciona el procesador de la pasarela.';
            }
            $number('details.comision_percent', 'La comisión', 100);
            $number('details.comision_fija', 'La comisión fija');
        }
        if ($type === 'credito') {
            $number('details.linea_credito', 'La línea de crédito');
        }
        $min = $number('min_amount', 'El monto mínimo');
        $max = $number('max_amount', 'El monto máximo');
        if ($min !== null && $max !== null && $max < $min) {
            $e['max_amount'] = 'El monto máximo debe ser mayor o igual al mínimo.';
        }
        if (! array_intersect(array_keys(PaymentMethodsData::CHANNELS), (array) $request->input('channels'))) {
            $e['channels.online'] = 'Elige al menos un canal donde esté disponible.';
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }
    }

    private function page(PaymentMethod $m, string $mode, Request $request, ?string $note = null)
    {
        $tab = (string) $request->query('tab');
        $user = $request->user();

        return view('admin.payment-methods-v2.ficha.show', [
            'method' => $m,
            'mode' => $mode,
            'editing' => $mode !== 'ver',
            'note' => $note,
            'tabs' => self::TABS,
            'activeTab' => isset(self::TABS[$tab]) ? $tab : 'general',
            'd' => $m->details ?? [],
            'shop' => PaymentMethodsData::shop($m),
            'mpReady' => PaymentMethodsData::mercadoPagoReady(),
            'orders' => PaymentMethodsData::ordersCount($m),
            'historyItems' => PaymentMethodsData::history($m),
            'integrationsUrl' => $user->hasPermission('settings', 'view') ? route('admin.integrations-v2.show', 'mercadopago') : null,
        ]);
    }
}

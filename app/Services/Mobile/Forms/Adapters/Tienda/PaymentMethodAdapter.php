<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\PaymentMethodController;
use App\Models\PaymentMethod;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Métodos de pago: solo edición (con confirmación) y activar/desactivar.
 * PaymentMethodController::update(): transferencia exige Banco + CLABE o número
 * de cuenta; `details` se arma por tipo. En la app los campos de `details` van
 * planos (`detail_<campo>`) y aquí se traducen a `details[<campo>]`.
 *
 * `details.llave_publica` (pasarelas) no se muestra ni se edita desde la app:
 * se conserva. Mercado Pago = tipo pasarela/digital con processor «mercadopago»
 * (así lo detecta el checkout); desactivarlo quita la opción de pago con
 * tarjeta de la tienda, por eso `is_active` solo cambia con las acciones.
 */
class PaymentMethodAdapter extends TiendaAdapter
{
    private const KEYS = [
        'type', 'name', 'description', 'bank_name', 'clabe', 'account_number', 'beneficiary_name',
        'sort_order', 'min_amount', 'max_amount',
    ];

    /** Campos de `details` editables desde la app. */
    private const DETAILS = [
        'moneda', 'swift_aba', 'processor', 'comision_percent', 'comision_fija', 'msi', 'captura_manual',
        'convenio', 'vigencia', 'instrucciones', 'plazo_credito', 'linea_credito', 'requiere_aprobacion',
    ];

    public function values(Model $record): array
    {
        /** @var PaymentMethod $record */
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        $out['channels'] = array_values((array) ($record->channels ?? []));
        $out['allows_invoicing'] = (bool) $record->allows_invoicing;
        $out['is_active'] = (bool) $record->is_active;
        $out['is_mercadopago'] = $this->isMercadoPago($record);
        $details = (array) ($record->details ?? []);
        foreach (self::DETAILS as $d) {
            $out['detail_' . $d] = $details[$d] ?? null;
        }

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Los métodos de pago se dan de alta en el panel web.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var PaymentMethod $record */
        $input = $this->currentInput($record);
        $input = $this->merge($input, $data, self::KEYS);
        if (array_key_exists('channels', $data)) {
            $input['channels'] = array_values((array) $data['channels']);
        }
        if (array_key_exists('allows_invoicing', $data) && $data['allows_invoicing'] !== null) {
            $input['allows_invoicing'] = $this->bool($data['allows_invoicing']);
        }
        foreach (self::DETAILS as $d) {
            if (array_key_exists('detail_' . $d, $data)) {
                $input['details'][$d] = $data['detail_' . $d];
            }
        }
        // is_active NO se toma del formulario: solo con activate/deactivate.

        return $this->save($record, $input, $ctx);
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Los métodos de pago se eliminan en el panel web.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var PaymentMethod $record */
        return match ($action) {
            'activate', 'deactivate' => $this->setActive($record, $action === 'activate', $ctx),
            default => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'activate' => ! $record->is_active,
            'deactivate' => (bool) $record->is_active,
            default => false,
        };
    }

    private function setActive(PaymentMethod $method, bool $active, WriteContext $ctx): Model
    {
        if ((bool) $method->is_active === $active) {
            return $method;
        }
        $input = $this->currentInput($method);
        $input['is_active'] = $this->bool($active);
        if (! $active && $this->isMercadoPago($method)) {
            $this->warnings[] = 'Mercado Pago quedó desactivado: la tienda ya no ofrece pago con tarjeta ni Checkout Pro.';
        }

        return $this->save($method, $input, $ctx);
    }

    private function save(PaymentMethod $method, array $input, WriteContext $ctx): Model
    {
        return DB::transaction(function () use ($method, $input, $ctx) {
            $this->callPanel(PaymentMethodController::class, 'update', $input, $ctx, ['id' => $method->getKey()]);

            return $method->fresh();
        });
    }

    private function isMercadoPago(PaymentMethod $m): bool
    {
        return in_array($m->type, ['pasarela', 'digital'], true)
            && (($m->details['processor'] ?? null) === 'mercadopago');
    }

    private function currentInput(PaymentMethod $m): array
    {
        $input = [];
        foreach (self::KEYS as $key) {
            $input[$key] = $m->getAttribute($key);
        }
        $input['logo_url'] = $m->getRawOriginal('logo_url');
        $input['channels'] = $m->channels;
        $input['allows_invoicing'] = $this->bool($m->allows_invoicing);
        $input['is_active'] = $this->bool($m->is_active);
        $input['details'] = (array) ($m->details ?? []);

        return array_filter($input, fn ($v) => $v !== null);
    }
}

<?php

namespace App\Http\Controllers\Backend\PaymentMethodsV2;

use App\Models\PaymentMethod;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoPaymentService;
use App\Support\SapDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Métodos de Pago v2 — datos que comparten la hoja, la ficha y el diálogo Eliminar
 * (Ecommerce-payment-methods.dc.html).
 */
class PaymentMethodsData
{
    public const TYPES = [
        'transferencia' => 'Transferencia bancaria', 'pasarela' => 'Pasarela de pago', 'referencia' => 'Pago por referencia',
        'credito' => 'Crédito empresarial', 'digital' => 'Billetera digital', 'otro' => 'Otro',
    ];

    public const PROCESSORS = [
        'mercadopago' => 'Mercado Pago', 'stripe' => 'Stripe', 'conekta' => 'Conekta', 'openpay' => 'Openpay', 'paypal' => 'PayPal', 'clip' => 'Clip',
    ];

    public const CHANNELS = ['online' => 'Tienda en línea', 'cotizaciones' => 'Cotizaciones', 'mostrador' => 'Mostrador'];

    public const VALIDITY = ['24h' => '24 horas', '48h' => '48 horas', '72h' => '72 horas', '7dias' => '7 días'];

    public const TERMS = ['15' => '15 días', '30' => '30 días', '45' => '45 días', '60' => '60 días'];

    public const MSI = PaymentMethod::MONTHS;

    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'],
        'warn' => ['#a16207', '#fef3c7', '#f59e0b'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'],
    ];

    /** Tablas que guardan payment_method_id: con registros ahí, el método no se elimina (igual que en la lupa F4). */
    private const USED_IN = [
        'store_orders' => ['pedido de la tienda', 'pedidos de la tienda'], 'orders' => ['orden anterior', 'órdenes anteriores'],
        'payments' => ['cobro o pago', 'cobros y pagos'], 'receivables' => ['cuenta por cobrar', 'cuentas por cobrar'],
        'collection_activities' => ['gestión de cobranza', 'gestiones de cobranza'], 'payables' => ['cuenta por pagar', 'cuentas por pagar'],
    ];

    public static function norm(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    public static function showUrl($id): string
    {
        return rtrim(route('admin.payment-methods-v2.index'), '/') . '/' . $id;
    }

    public static function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return PaymentMethod::when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])->exists();
    }

    public static function mercadoPagoReady(): bool
    {
        return MercadoPagoPaymentService::isReady('api') || MercadoPagoPaymentService::isReady('checkout_pro');
    }

    /**
     * Qué pasa hoy con el método en la tienda. Misma regla que PaymentMethod::availableInShop().
     *
     * @return array{0:string,1:string,2:string} clave, etiqueta, motivo
     */
    public static function shop(PaymentMethod $m, ?bool $mpReady = null): array
    {
        if (! $m->is_active) {
            return ['no', 'No se muestra', 'Está inactivo'];
        }
        if (! $m->sellsOnline()) {
            return ['no', 'No se muestra', 'No tiene marcado el canal «Tienda en línea»'];
        }
        if ($m->isMercadoPago()) {
            return ($mpReady ?? self::mercadoPagoReady())
                ? ['si', 'Se muestra', 'Cobra en línea con Mercado Pago']
                : ['claves', 'Faltan claves', 'No se muestra hasta guardar las claves en Integraciones'];
        }
        if (in_array($m->type, ['pasarela', 'digital'], true)) {
            return ['sin-cobro', 'Sin cobro en línea', 'Se muestra, pero la tienda solo cobra en línea con Mercado Pago'];
        }

        return ['si', 'Se muestra', 'El pedido queda pendiente hasta confirmar el pago'];
    }

    /** «Solo en pedidos de $500.00 a $10,000.00»; null si no tiene límites. */
    public static function amountRule(PaymentMethod $m): ?string
    {
        $money = fn ($n) => '$' . number_format((float) $n, 2);

        return match (true) {
            $m->min_amount !== null && $m->max_amount !== null => 'Solo en pedidos de ' . $money($m->min_amount) . ' a ' . $money($m->max_amount),
            $m->min_amount !== null => 'Solo en pedidos desde ' . $money($m->min_amount),
            $m->max_amount !== null => 'Solo en pedidos de hasta ' . $money($m->max_amount),
            default => null,
        };
    }

    /** Resumen de una línea; las cuentas solo con sus últimos 4 dígitos. */
    public static function detail(PaymentMethod $m): string
    {
        $d = $m->details ?? [];
        $money = fn ($n) => '$' . number_format((float) $n, 2);
        $last4 = fn (string $label, ?string $v) => filled($v) ? $label . ' ···· ' . substr($v, -4) : null;
        $parts = match ($m->type) {
            'transferencia' => [$m->bank_name, $last4('CLABE', $m->clabe) ?? $last4('Cuenta', $m->account_number), $d['moneda'] ?? null],
            'pasarela', 'digital' => [
                self::PROCESSORS[$d['processor'] ?? ''] ?? null,
                collect([isset($d['comision_percent']) ? (float) $d['comision_percent'] . ' %' : null, ! empty($d['comision_fija']) ? $money($d['comision_fija']) : null])->filter()->implode(' + '),
                ! empty($d['msi']) ? 'MSI ' . implode('/', $d['msi']) : null,
            ],
            'referencia' => [$d['convenio'] ?? null, isset($d['vigencia']) ? 'vigencia ' . (self::VALIDITY[$d['vigencia']] ?? $d['vigencia']) : null],
            'credito' => [
                isset($d['plazo_credito']) ? 'Plazo ' . $d['plazo_credito'] . ' días' : null,
                ! empty($d['linea_credito']) ? 'línea hasta ' . $money($d['linea_credito']) : null,
                ! empty($d['requiere_aprobacion']) ? 'requiere aprobación' : null,
            ],
            default => [],
        };

        return implode(' · ', array_filter($parts)) ?: 'Sin configuración adicional';
    }

    /** @return array<string, array<int,int>> tabla => [método => registros] */
    private static function usage(): array
    {
        $out = [];
        foreach (array_keys(self::USED_IN) as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'payment_method_id')) {
                $out[$table] = DB::table($table)->whereNotNull('payment_method_id')->groupBy('payment_method_id')
                    ->selectRaw('payment_method_id as id, COUNT(*) as c')->pluck('c', 'id')->map(fn ($c) => (int) $c)->all();
            }
        }

        return $out;
    }

    /** Filas de la hoja, en el orden en que las ve el cliente. */
    public static function rows()
    {
        $usage = self::usage();
        $ready = self::mercadoPagoReady();

        return PaymentMethod::orderBy('sort_order')->orderBy('name')->get()->map(function (PaymentMethod $m) use ($usage, $ready) {
            [$shop, $shopLabel, $why] = self::shop($m, $ready);

            return [
                'id' => $m->id, 'label' => $m->name, 'sku' => $m->name, 'name' => $m->name,
                'sort_order' => (int) $m->sort_order,
                'type' => $m->type, 'type_label' => self::TYPES[$m->type] ?? ucfirst((string) $m->type),
                'detail' => self::detail($m),
                'channels' => implode(' · ', array_intersect_key(self::CHANNELS, array_flip($m->channels ?? []))) ?: 'Sin definir',
                'shop' => $shop, 'shop_label' => $shopLabel, 'shop_why' => implode('. ', array_filter([$why, $shop !== 'no' ? self::amountRule($m) : null])),
                'uses' => array_sum(array_map(fn ($t) => $t[$m->id] ?? 0, $usage)),
                'is_active' => $m->is_active ? '1' : '0', 'status_label' => $m->is_active ? 'Activo' : 'Inactivo',
                'url' => self::showUrl($m->id),
            ];
        })->values();
    }

    public static function ordersCount(PaymentMethod $m): int
    {
        return $m->exists ? DB::table('store_orders')->where('payment_method_id', $m->id)->count() : 0;
    }

    /** «Dónde se usa» del diálogo Eliminar. */
    public static function dependencies(PaymentMethod $m): array
    {
        $blockers = [];
        foreach (self::usage() as $table => $counts) {
            if ($n = $counts[$m->id] ?? 0) {
                $blockers[] = ['key' => $table, 'label' => number_format($n) . ' ' . self::USED_IN[$table][$n === 1 ? 0 : 1]];
            }
        }
        $warnings = [];
        if ($m->is_active) {
            $warnings[] = PaymentMethod::where('is_active', true)->where('id', '!=', $m->id)->exists()
                ? ['key' => 'active', 'label' => 'Está activo: deja de ofrecerse al pagar']
                : ['key' => 'only', 'label' => 'Es el único método activo: la tienda se queda sin forma de pago'];
        }

        return [
            'id' => $m->id, 'name' => $m->name, 'label' => $m->name, 'confirm' => $m->name,
            'is_active' => (bool) $m->is_active, 'status' => $m->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
            'meta' => (self::TYPES[$m->type] ?? $m->type) . ' · ' . self::detail($m),
            'can_delete' => ! $blockers, 'blockers' => $blockers, 'warnings' => $warnings,
        ];
    }

    /** Historial desde Auditoría: dice qué cambió; de las cuentas nunca el número. */
    public static function history(PaymentMethod $m): array
    {
        if (! $m->exists) {
            return [];
        }
        $labels = [
            'type' => 'el tipo', 'name' => 'el nombre', 'description' => 'la descripción', 'logo_url' => 'el logo', 'bank_name' => 'el banco', 'clabe' => 'la CLABE',
            'account_number' => 'el número de cuenta', 'beneficiary_name' => 'el beneficiario', 'details' => 'el detalle del método', 'channels' => 'los canales',
            'min_amount' => 'el monto mínimo', 'max_amount' => 'el monto máximo', 'allows_invoicing' => 'la facturación', 'sort_order' => 'el orden',
        ];
        $logs = SystemLog::where('entity_type', 'payment_method')->where('entity_id', $m->id)->orderByDesc('performed_at')->orderByDesc('id')->limit(200)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $logs->map(function (SystemLog $log) use ($labels, $users) {
            $new = is_array($log->new_value) ? $log->new_value : [];
            $what = [];
            if ($log->action === 'created') {
                $what[] = 'Creó el método';
            } else {
                if (array_key_exists('is_active', $new)) {
                    $what[] = $new['is_active'] ? 'Lo activó' : 'Lo desactivó';
                }
                if ($changed = array_values(array_intersect_key($labels, $new))) {
                    $what[] = 'Cambió ' . implode(', ', $changed);
                }
            }
            $u = $users[$log->performed_by_user_id] ?? null;

            return [
                'what' => implode(' · ', $what) ?: 'Actualizó el método',
                'who' => $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema',
                'when_label' => $log->performed_at ? SapDate::dt($log->performed_at) : '',
            ];
        })->all();
    }
}

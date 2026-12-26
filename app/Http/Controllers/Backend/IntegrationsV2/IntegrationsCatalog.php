<?php

namespace App\Http\Controllers\Backend\IntegrationsV2;

use App\Http\Controllers\Backend\Integrations\MailAccountController;
use App\Models\ApiClient;
use App\Models\Mail\EmailAccount;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\Webhook;
use App\Models\WhatsappAccount;
use App\Support\ActivityContext;
use App\Support\SapDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Integraciones v2 — lista fija de integraciones, su estado real y su bitácora. Las claves viven en `settings`
 * (grupo «integraciones»); las secretas van cifradas y de aquí solo salen sus últimos 4 caracteres.
 */
class IntegrationsCatalog
{
    public const ENTITY = 'integration';

    /** slug => [id de la hoja, nombre, grupo, para qué sirve, panel de la pantalla clásica]. */
    public const ITEMS = [
        'mercadopago' => [1, 'Mercado Pago', 'Pagos', 'Cobro en línea: Tarjeta y Checkout Pro', 'mercadopago'],
        'correo-smtp' => [2, 'Correo SMTP', 'Correo', 'Correos que envía el sistema: cotizaciones, requisiciones y avisos', 'smtp'],
        'correo-imap' => [3, 'Correo (buzón IMAP)', 'Correo', 'Recibe los correos en el sistema', 'mail-imap'],
        'whatsapp-api' => [4, 'WhatsApp API', 'WhatsApp', 'Cuentas oficiales de Meta', 'whatsapp-api'],
        'whatsapp-qr' => [5, 'WhatsApp QR', 'WhatsApp', 'Números conectados con código QR', 'whatsapp-web'],
        'webhooks' => [6, 'Webhooks', 'Sistemas', 'Avisos que el sistema manda a otros sistemas', 'webhooks'],
        'api' => [7, 'API / N8N', 'Sistemas', 'Clientes que consultan los datos del sistema', 'api-clients'],
    ];

    /** Las que se editan en esta pantalla; las demás se administran en su panel de la pantalla clásica. */
    public const EDITABLE = ['mercadopago', 'correo-smtp'];

    public const STATUS = [
        'ok' => ['Conectada', 'ok'], 'warn' => ['Incompleta', 'warn'],
        'bad' => ['Con errores', 'bad'], 'off' => ['Sin configurar', 'neu'],
    ];

    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'],
        'warn' => ['#a16207', '#fef3c7', '#f59e0b'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'],
    ];

    /** rol => [nombre, pestaña, qué ve el cliente]. */
    public const MP_ROLES = [
        'api' => ['Tarjeta', 'tarjeta', 'Tarjeta de crédito o débito'],
        'checkout_pro' => ['Checkout Pro', 'checkout-pro', 'Mercado Pago'],
    ];

    public static function classicUrl(string $slug): string
    {
        return route('admin.integrations.index', ['panel' => self::ITEMS[$slug][4]]);
    }

    public static function editUrl(string $slug): string
    {
        return in_array($slug, self::EDITABLE, true) ? route('admin.integrations-v2.edit', $slug) : self::classicUrl($slug);
    }

    // ── Claves ────────────────────────────────────────────────────────────────

    /** Clave secreta descifrada; null si no hay o si ya no se puede descifrar (cambió APP_KEY). */
    public static function secret(string $key): ?string
    {
        $value = Setting::get($key);
        if (blank($value)) {
            return null;
        }
        try {
            return Crypt::decryptString($value) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Texto para la pantalla: nunca el valor, solo que existe y cómo termina. */
    public static function hint(?string $secret): ?string
    {
        if (blank($secret)) {
            return null;
        }

        return mb_strlen($secret) >= 12 ? 'Guardada · termina en ' . mb_substr($secret, -4) : 'Guardada';
    }

    /** Respaldo del servidor (.env), que se usa cuando no hay nada guardado en el panel. */
    public static function mpEnv(string $role, string $what): ?string
    {
        $value = config("services.mercadopago.{$role}.env.{$what}");

        return filled($value) ? (string) $value : null;
    }

    /** Estado de una aplicación de Mercado Pago, con la misma regla que usa la tienda (MercadoPagoPaymentService::isReady). */
    public static function mpRole(string $role): array
    {
        $mode = Setting::get("mercadopago.{$role}.mode", 'sandbox') === 'live' ? 'live' : 'sandbox';
        $sets = [];
        foreach (['sandbox', 'live'] as $m) {
            $sets[$m] = [
                'public_key' => (string) Setting::get("mercadopago.{$role}.{$m}_public_key"),
                'access_token' => self::secret("mercadopago.{$role}.{$m}_access_token"),
            ];
        }
        $pk = $sets[$mode]['public_key'] ?: self::mpEnv($role, 'public_key');
        $tk = $sets[$mode]['access_token'] ?: self::mpEnv($role, 'access_token');
        $missing = array_values(array_filter([
            $role === 'api' && blank($pk) ? 'Public Key' : null,
            blank($tk) ? 'Access Token' : null,
        ]));

        return [
            'name' => self::MP_ROLES[$role][0],
            'shop_label' => self::MP_ROLES[$role][2],
            'mode' => $mode,
            'mode_label' => $mode === 'live' ? 'Producción' : 'Pruebas',
            'sets' => $sets,
            'token' => $tk,
            'from_env' => blank($sets[$mode]['access_token']) && filled($tk),
            'missing' => $missing,
            'ready' => ! $missing,
            'webhook_secret' => self::secret("mercadopago.{$role}.webhook_secret") ?: self::mpEnv($role, 'webhook_secret'),
        ];
    }

    public static function mp(): array
    {
        return array_map(fn ($r) => self::mpRole($r), array_combine(array_keys(self::MP_ROLES), array_keys(self::MP_ROLES)));
    }

    /** ¿Hay un método de pago activo de Mercado Pago? Sin él la tienda no lo ofrece aunque las claves estén bien. */
    public static function mpMethodActive(): bool
    {
        return PaymentMethod::where('is_active', true)->get()->contains(fn (PaymentMethod $m) => $m->isMercadoPago() && $m->sellsOnline());
    }

    /**
     * Qué pasa con los avisos de cada aplicación. MercadoPagoWebhookController acepta todo si no hay ninguna firma,
     * pero con una sola guardada rechaza los avisos de la otra.
     *
     * @return array<string, array{0:string,1:string}> rol => [texto, tono]
     */
    public static function mpWebhookState(array $mp): array
    {
        $any = collect($mp)->contains(fn ($r) => filled($r['webhook_secret']));

        return array_map(fn ($r) => filled($r['webhook_secret'])
            ? ['Se verifica', 'ok']
            : ($any ? ['Falta la firma: sus avisos se rechazan', 'bad'] : ['Sin firma: se aceptan sin verificar', 'warn']), $mp);
    }

    // ── Estado de cada integración ────────────────────────────────────────────

    /** @return array{0:string,1:string} [ok|warn|bad|off, detalle] */
    public static function state(string $slug): array
    {
        switch ($slug) {
            case 'mercadopago':
                $mp = self::mp();
                $ready = array_filter($mp, fn ($r) => $r['ready']);
                if (count($ready) === count($mp)) {
                    $modes = array_unique(array_column($mp, 'mode_label'));

                    return ['ok', 'Tarjeta y Checkout Pro · ' . (count($modes) === 1 ? $modes[0] : 'modos distintos')];
                }
                if (! $ready) {
                    $started = collect($mp)->contains(fn ($r) => collect($r['sets'])->flatten()->filter()->isNotEmpty());

                    return $started ? ['warn', 'Faltan claves en las dos aplicaciones'] : ['off', 'Sin claves guardadas'];
                }
                $miss = array_diff_key($mp, $ready);

                return ['warn', reset($ready)['name'] . ' lista · falta ' . reset($miss)['name']];
            case 'correo-smtp':
                if (blank(Setting::get('mail.host'))) {
                    return ['off', 'Usa la configuración del servidor'];
                }
                $miss = array_keys(array_filter([
                    'contraseña' => filled(Setting::get('mail.username')) && self::secret('mail.password') === null,
                    'correo remitente' => blank(Setting::get('mail.from_address')),
                ]));

                return $miss ? ['warn', 'Falta ' . implode(' y ', $miss)] : ['ok', (string) Setting::get('mail.from_address')];
            case 'correo-imap':
                $account = self::mailbox();
                if (! $account) {
                    return ['off', 'Ningún buzón conectado'];
                }
                if (filled($account->last_error)) {
                    return ['bad', 'La última sincronización falló'];
                }

                return $account->is_active ? ['ok', $account->email] : ['off', $account->email . ' · inactivo'];
            case 'whatsapp-api':
                return self::countState(WhatsappAccount::meta()->count(), WhatsappAccount::meta()->where('is_active', true)->count(), 'cuenta activa', 'cuentas activas', 'Ninguna cuenta');
            case 'whatsapp-qr':
                return self::countState(WhatsappAccount::qr()->count(), WhatsappAccount::qr()->where('session_status', 'connected')->count(), 'número conectado', 'números conectados', 'Ningún número conectado');
            case 'webhooks':
                $n = Webhook::count();

                return self::countState($n, $n, 'registrado', 'registrados', 'Ninguno registrado');
            default:
                return self::countState(ApiClient::count(), ApiClient::where('is_active', true)->count(), 'cliente activo', 'clientes activos', 'Ningún cliente');
        }
    }

    private static function countState(int $total, int $on, string $one, string $many, string $none): array
    {
        if ($total === 0) {
            return ['off', $none];
        }

        return [$on > 0 ? 'ok' : 'warn', $on . ' ' . ($on === 1 ? $one : $many) . ($on < $total ? ' de ' . $total : '')];
    }

    public static function mailbox(): ?EmailAccount
    {
        return Schema::hasTable('email_accounts') ? EmailAccount::query()->orderBy('id')->first() : null;
    }

    public static function mailboxStatus(EmailAccount $account): array
    {
        return MailAccountController::statusFor($account);
    }

    /** Filas de la hoja. */
    public static function rows(): Collection
    {
        $last = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', self::ENTITY)
            ->whereIn('id', SystemLog::where('entity_type', self::ENTITY)->selectRaw('MAX(id)')->groupBy('entity_id'))
            ->get()->keyBy('entity_id');

        return collect(self::ITEMS)->map(function ($it, $slug) use ($last) {
            [$est, $detail] = self::state($slug);
            $log = $last->get($it[0]);

            return [
                'id' => $it[0], 'slug' => $slug, 'name' => $it[1], 'label' => $it[1], 'sku' => $it[1],
                'group' => $it[2], 'purpose' => $it[3], 'detail' => $detail,
                'status' => $est, 'status_label' => self::STATUS[$est][0],
                'last_change' => $log ? SapDate::dt($log->performed_at) . ' · ' . self::who($log) : '',
                'last_ts' => $log?->performed_at?->timestamp ?? 0,
                'url' => route('admin.integrations-v2.show', $slug),
                'edit_url' => self::editUrl($slug),
                'classic_url' => self::classicUrl($slug),
            ];
        })->values();
    }

    // ── Bitácora ──────────────────────────────────────────────────────────────

    /** `settings` excluye el valor de su bitácora; aquí queda qué clave cambió, nunca su contenido. */
    public static function log(string $slug, string $what): void
    {
        SystemLog::create([
            'entity_type' => self::ENTITY,
            'entity_id' => self::ITEMS[$slug][0],
            'action' => 'updated',
            'source' => ActivityContext::source(),
            'batch_id' => ActivityContext::batchId(),
            'description' => mb_substr($what, 0, 250),
            'performed_by_user_id' => auth()->id(),
            'performed_at' => now(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    public static function history(string $slug): array
    {
        return SystemLog::with('performedBy:id,first_name,last_name')
            ->where('entity_type', self::ENTITY)->where('entity_id', self::ITEMS[$slug][0])
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn (SystemLog $l) => [
                'what' => $l->description, 'who' => self::who($l), 'when_label' => SapDate::dt($l->performed_at),
            ])->all();
    }

    private static function who(SystemLog $log): string
    {
        $u = $log->performedBy;

        return $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema';
    }

    public static function norm(string $s): string
    {
        return mb_strtolower(\Illuminate\Support\Str::ascii($s));
    }
}

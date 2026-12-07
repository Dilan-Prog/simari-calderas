<?php

namespace App\Support\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * Datos del "Buzón de la bandeja de leads" que hoy viven en `settings`
 * (Integraciones > Correo SMTP > Credenciales): mail.inbox.from_address,
 * mail.inbox.from_name, mail.inbox.username y mail.inbox.password (Crypt).
 *
 * Se usan para pre-llenar el alta del buzón IMAP (Gestión de correos) y para
 * el comando `mail:import-legacy-settings` / botón "Usar los datos del buzón
 * de leads", que crean la primera EmailAccount a partir de ellos.
 *
 * Lee la tabla directo (no Setting::get) para no depender del caché estático
 * por request de Setting.
 */
class LegacyInboxSettings
{
    public const HOSTINGER = [
        'imap_host'       => 'imap.hostinger.com',
        'imap_port'       => 993,
        'imap_encryption' => 'ssl',
        'smtp_host'       => 'smtp.hostinger.com',
        'smtp_port'       => 465,
        'smtp_encryption' => 'ssl',
    ];

    protected static function raw(string $key): ?string
    {
        $value = Setting::query()->where('key', $key)->value('value');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** Contraseña del buzón de leads descifrada, o null si no hay o no se puede descifrar. */
    public static function password(): ?string
    {
        $encrypted = static::raw('mail.inbox.password');
        if ($encrypted === null) {
            return null;
        }

        try {
            $plain = Crypt::decryptString($encrypted);
        } catch (\Throwable $e) {
            return null;
        }

        return $plain !== '' ? $plain : null;
    }

    /**
     * Valores sugeridos para el formulario (sin contraseña). Siempre trae los
     * servidores de Hostinger; correo/usuario/nombre salen de mail.inbox.*.
     */
    public static function defaults(): array
    {
        $username = static::raw('mail.inbox.username');
        $email = static::raw('mail.inbox.from_address') ?: $username;
        $fromName = static::raw('mail.inbox.from_name');

        return array_merge(static::HOSTINGER, [
            'name'      => $fromName ?: ($email ? 'Buzón ' . $email : 'Buzón principal'),
            'email'     => $email,
            'from_name' => $fromName,
            'username'  => $username ?: $email,
        ]);
    }

    /** ¿Hay datos suficientes (usuario + contraseña) para crear el buzón? */
    public static function available(): bool
    {
        $d = static::defaults();

        return ! empty($d['email']) && ! empty($d['username']) && static::password() !== null;
    }

    /**
     * Crea la primera EmailAccount desde mail.inbox.* (idempotente).
     *
     * @return array{status:'created'|'exists'|'missing', account:?EmailAccount, message:string}
     */
    public static function import(): array
    {
        $existing = EmailAccount::query()->orderBy('id')->first();
        if ($existing) {
            return [
                'status'  => 'exists',
                'account' => $existing,
                'message' => "Ya existe un buzón configurado ({$existing->email}); no se creó otro.",
            ];
        }

        $d = static::defaults();
        $password = static::password();
        if (empty($d['email']) || empty($d['username']) || $password === null) {
            return [
                'status'  => 'missing',
                'account' => null,
                'message' => 'Faltan datos del buzón de leads (usuario, correo o contraseña) en Integraciones > Correo SMTP.',
            ];
        }

        $account = EmailAccount::create(array_merge($d, [
            'password'     => $password,
            'is_active'    => true,
            'sync_enabled' => true,
            'intake_mode'  => 'n8n',
            'import_days'  => null, // todo el historial (el usuario quiere traer todos sus correos)
        ]));

        return [
            'status'  => 'created',
            'account' => $account,
            'message' => "Buzón {$account->email} creado con los datos del buzón de leads.",
        ];
    }
}

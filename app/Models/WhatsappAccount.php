<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Cuenta de WhatsApp Business (Meta Cloud API). El access_token real nunca
 * se guarda en claro — se cifra con Crypt::encryptString() en
 * `encrypted_access_token`, mismo patrón que Credential::storePayload().
 */
class WhatsappAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'phone_number',
        'phone_number_id',
        'whatsapp_business_account_id',
        'provider',
        'connection_type',
        'session_id',
        'session_status',
        'webhook_verify_token',
        'encrypted_access_token',
        'encrypted_app_secret',
        'webhook_url',
        'is_active',
    ];

    protected $hidden = [
        'encrypted_access_token',
        'encrypted_app_secret',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'provider' => 'meta_cloud_api',
    ];

    /**
     * Access token descifrado, listo para usarse en la llamada a Graph API.
     * Nunca se serializa (ver $hidden); se accede explícitamente desde
     * WhatsappService.
     */
    public function getAccessTokenAttribute(): ?string
    {
        if (empty($this->encrypted_access_token)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_access_token);
        } catch (DecryptException $e) {
            return null;
        }
    }

    public static function encryptAccessToken(string $token): string
    {
        return Crypt::encryptString($token);
    }

    /**
     * App Secret de la app de Meta, usado para verificar la firma
     * X-Hub-Signature-256 del webhook. Mismo patrón de cifrado que el
     * access token; nunca se serializa (ver $hidden).
     */
    public function getAppSecretAttribute(): ?string
    {
        if (empty($this->encrypted_app_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_app_secret);
        } catch (DecryptException $e) {
            return null;
        }
    }

    public static function encryptAppSecret(string $secret): string
    {
        return Crypt::encryptString($secret);
    }

    public function conversations()
    {
        return $this->hasMany(WhatsappConversation::class, 'account_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // ── Tipo de conexión: API oficial de Meta o WhatsApp Web por QR (Baileys) ──

    public const CONNECTION_META = 'meta_cloud_api';
    public const CONNECTION_QR = 'baileys_qr';

    /** Cuenta conectada escaneando un QR (microservicio whatsapp-qr-service). */
    public function isQr(): bool
    {
        return $this->connection_type === self::CONNECTION_QR;
    }

    /** Cuenta de la API oficial de Meta (las cuentas viejas tienen connection_type null). */
    public function isMeta(): bool
    {
        return ! $this->isQr();
    }

    /** La sesión de WhatsApp Web está vinculada y lista (solo aplica a cuentas QR). */
    public function isQrConnected(): bool
    {
        return $this->isQr() && $this->session_status === 'connected';
    }

    /** Puede enviar ahora: QR conectado, o Meta con número y token. */
    public function canSend(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->isQr()
            ? $this->isQrConnected()
            : (bool) ($this->phone_number_id && $this->access_token);
    }

    public function scopeMeta($query)
    {
        return $query->where(fn ($q) => $q->whereNull('connection_type')->orWhere('connection_type', self::CONNECTION_META));
    }

    public function scopeQr($query)
    {
        return $query->where('connection_type', self::CONNECTION_QR);
    }

    /** Etiqueta corta para la interfaz. */
    public function connectionLabel(): string
    {
        return $this->isQr() ? 'WhatsApp QR' : 'WhatsApp API';
    }

    /** Cuenta preferida para atender (Embudo de Venta > Configuración), o null si no hay una activa elegida. */
    public static function funnelDefault(): ?self
    {
        $id = (int) Setting::get('funnel.whatsapp_account_id');

        return $id > 0 ? static::active()->find($id) : null;
    }
}

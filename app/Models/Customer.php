<?php

namespace App\Models;

use App\Support\TrafficChannel;
use App\Support\UploadPath;
use App\Traits\LogsActivity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;


class Customer extends Authenticatable
{
    use HasFactory, Notifiable, LogsActivity;

    protected static function logEntityType(): string
    {
        return 'customer';
    }

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'whatsapp',
        'password_hash',
        'document_type',
        'status',
        'source',
        'company',
        'website',
        'rfc',
        'tipo_persona',
        'notes',
        'portal_access',
        'visitor_uuid',
        'channel',
        'channel_referrer',
        'channel_page',
        'channel_campaign',
        'click_ids',
        'channel_manual',
        'channel_lead_id',
    ];

    protected $casts = [
        'portal_access' => 'boolean',
        'click_ids' => 'array',
        'channel_manual' => 'boolean',
    ];

    protected $hidden = [
        'password_hash',
    ];

    public function getAuthPassword(): string
    {
        // Nullable: los clientes creados desde el admin pueden no tener
        // contraseña hasta que se les otorga acceso (o la establecen vía
        // "olvidé mi contraseña"). Cadena vacía => attempt() siempre falla.
        return $this->password_hash ?? '';
    }

    /**
     * La notificación default de Laravel enlaza a route('password.reset')
     * (flujo del admin); los clientes deben recibir el enlace de la tienda.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\CustomerResetPassword($token));
    }

    public function customer_addresses()
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress()
    {
        return $this->hasOne(CustomerAddress::class)->where('is_default', true);
    }

    // FIX QA-11: Added missing relations — destroy() in ClientManageController
    // called withCount(['orders', 'quotes', 'serviceReports']), but none of
    // those relation methods existed on this model, so every delete attempt
    // crashed with a BadMethodCallException. 'services' (table `services`,
    // App\Models\TechnicalService) is this domain's actual "order" concept —
    // there is no separate Order model. Quote has no customer_id (guest-only
    // fields), so it cannot be related here.
    public function services()
    {
        return $this->hasMany(TechnicalService::class);
    }

    public function serviceReports()
    {
        return $this->hasMany(ServiceReport::class);
    }

    public function portalRequest()
    {
        return $this->hasOne(CustomerPortalRequest::class);
    }

    public function deals()
    {
        return $this->hasMany(\App\Models\Deal::class);
    }

    public function quotes()
    {
        return $this->hasMany(\App\Models\Quote::class);
    }

    // Órdenes de compra (PDF) que el cliente sube desde el portal.
    public function customerPurchaseOrders()
    {
        return $this->hasMany(\App\Models\CustomerPurchaseOrder::class);
    }

    // Visita de anuncio (gclid/wbraid/UTM) que originó a este cliente, si se
    // identificó (login/registro) en una sesión donde ya se había capturado.
    public function adVisit()
    {
        return $this->belongsTo(\App\Models\AdVisit::class, 'visitor_uuid', 'visitor_uuid');
    }

    public const LOGO_DIR = 'uploads/customer-logos';

    /** En producción las migraciones no corren solas: sin la columna, la ficha no ofrece el logo. */
    public static function supportsLogo(): bool
    {
        return (bool) Cache::remember('customers.logo_ready', 600, fn () => Schema::hasColumn('customers', 'logo_url'));
    }

    public function getLogoUrlAttribute(?string $value): ?string
    {
        return UploadPath::url($value);
    }

    /** Solo borra archivos de la carpeta de logos. */
    public static function deleteLogoFile(?string $path): void
    {
        if ($path && preg_match('#^' . self::LOGO_DIR . '/[A-Za-z0-9]+\.[a-z]+$#', $path)) {
            @unlink(UploadPath::full($path));
        }
    }

    public function getChannelLabelAttribute(): ?string
    {
        return TrafficChannel::label($this->channel);
    }

    /**
     * Copia «Llegó por» del lead. Se conserva el primer origen conocido; solo lo reemplaza una corrección a mano
     * hecha en el mismo lead (o la misma visita) de donde salió, y nunca pisa lo corregido en el cliente.
     */
    public function inheritChannel(Lead $lead): void
    {
        if (! $lead->channel || $this->channel_manual || ! AdVisit::supportsChannel()) {
            return;
        }
        $sameOrigin = $this->channel_lead_id
            ? (int) $this->channel_lead_id === (int) $lead->id
            : $this->visitor_uuid && $this->visitor_uuid === $lead->visitor_uuid;
        if ($this->channel && ! ($lead->channel_manual && $sameOrigin)) {
            return;
        }

        $this->forceFill([
            'channel' => $lead->channel,
            'channel_referrer' => $lead->channel_referrer,
            'channel_page' => $lead->channel_page,
            'channel_campaign' => $lead->utm_campaign ? mb_substr($lead->utm_campaign, 0, 191) : null,
            'click_ids' => $lead->click_ids,
            'channel_lead_id' => $lead->id,
        ])->save();
    }

    /** Sin visita ni canal en el lead: «Llegó por» sale del medio de captura (WhatsApp, correo, formulario…). */
    public function channelFromSource(?Lead $lead = null): void
    {
        if ($this->channel || ! AdVisit::supportsChannel() || ! ($channel = TrafficChannel::fromSource($this->source))) {
            return;
        }
        $this->forceFill(['channel' => $channel, 'channel_lead_id' => $lead?->id])->save();
    }

    /** Alta en la tienda: el origen sale de su visita. Un cliente de antes que inicia sesión no cuenta como llegada. */
    private function channelFromVisit(): void
    {
        if ($this->channel || ! $this->visitor_uuid || ! $this->isDirty('visitor_uuid')
            || ($this->exists && ! $this->created_at?->gt(now()->subHour())) || ! AdVisit::supportsChannel()) {
            return;
        }
        $visit = AdVisit::where('visitor_uuid', $this->visitor_uuid)->first();
        if ($visit?->channel) {
            $this->channel = $visit->channel;
            $this->channel_referrer = $visit->referrer;
            $this->channel_page = $visit->page_url;
            $this->channel_campaign = $visit->utm_campaign ? mb_substr($visit->utm_campaign, 0, 191) : null;
            $this->click_ids = $visit->click_ids;
        }
    }

    public function waterAnalysisReports()
    {
        return $this->hasMany(\App\Models\WaterAnalysisReport::class);
    }

    // Roles y usuarios adicionales del equipo en el portal /customer.
    public function portalRoles()
    {
        return $this->hasMany(\App\Models\CustomerPortalRole::class);
    }

    public function portalUsers()
    {
        return $this->hasMany(\App\Models\CustomerPortalUser::class);
    }

    /** Etiquetas reutilizables (tabla tags, compartida con Negocios). */
    public function tags(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Tag::class, 'customer_tag')->withTimestamps()->orderBy('name');
    }

    /** Personas de contacto (Clientes v2). El principal es espejo de nombre, correo y teléfono del cliente. */
    public function contacts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomerContact::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }

    public function primaryContact(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CustomerContact::class)->where('is_primary', true);
    }

    public function salesOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function receivables(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Receivable::class);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function fullName(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));
    }

    /**
     * Mantiene el contacto principal igual a los datos de persona del cliente, venga el cambio de
     * donde venga (panel clásico, app móvil, API, tienda, leads). Decisión D1 de Clientes v2.
     */
    protected static function booted(): void
    {
        // Solo el nombre es indispensable para dar de alta un cliente. Estas columnas son NOT NULL: sin dato se guarda ''.
        static::saving(function (Customer $customer) {
            foreach (['last_name', 'phone', 'company', 'document_type'] as $k) {
                $customer->{$k} ??= '';
            }
            $customer->source ??= 'admin';
        });
        static::deleted(fn (Customer $customer) => self::deleteLogoFile($customer->getRawOriginal('logo_url')));
        static::saving(fn (Customer $customer) => $customer->channelFromVisit());
        static::saved(function (Customer $customer) {
            if (!$customer->wasRecentlyCreated && !$customer->wasChanged(['first_name', 'last_name', 'email', 'phone'])) {
                return;
            }
            if (!self::contactsTableExists()) {
                return;
            }
            $name = $customer->fullName();
            $data = ['name' => $name !== '' ? $name : 'Contacto principal', 'email' => $customer->email, 'phone' => $customer->phone];
            $primary = CustomerContact::where('customer_id', $customer->id)->where('is_primary', true)->first();
            if ($primary) {
                $primary->fill($data);
                if ($primary->isDirty()) {
                    $primary->save();
                }
            } else {
                CustomerContact::create($data + ['customer_id' => $customer->id, 'is_primary' => true, 'sort_order' => 0]);
            }
        });
    }

    private static ?bool $contactsTable = null;

    private static function contactsTableExists(): bool
    {
        if (self::$contactsTable !== true) {
            self::$contactsTable = \Illuminate\Support\Facades\Schema::hasTable('customer_contacts');
        }

        return self::$contactsTable;
    }
}

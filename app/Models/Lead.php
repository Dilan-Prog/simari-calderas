<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Lead unificado (bandeja): una fila por contacto con oportunidad abierta,
 * venga de WhatsApp, formulario, llamada, correo o captura manual.
 * Conserva la atribución: primer clic (nunca se sobreescribe) y último clic.
 */
class Lead extends Model
{
    use LogsActivity;

    public const SOURCES = [
        'whatsapp'   => 'WhatsApp',
        'formulario' => 'Formulario',
        'llamada'    => 'Llamada',
        'correo'     => 'Correo',
        'cotizacion' => 'Cotización',
        'manual'     => 'Manual',
    ];

    /** Las dos bandejas del menú Ventas > Bandeja de leads. */
    public const INBOX_ENTRADA = 'entrada';
    public const INBOX_CORREO = 'correo';

    public const STATUSES = [
        'nuevo'      => 'Nuevo',
        'contactado' => 'Contactado',
        'calificado' => 'Calificado',
        'descartado' => 'Descartado',
        'convertido' => 'Convertido',
    ];

    /** Estados que cuentan como "lead abierto" para detectar duplicados. */
    public const OPEN_STATUSES = ['nuevo', 'contactado', 'calificado'];

    protected static function logEntityType(): string
    {
        return 'lead';
    }

    private static ?bool $hasInboxClosed = null;

    /**
     * «Cerrar conversación» en la bandeja (leads.inbox_closed_at). En producción las migraciones no corren
     * solas: mientras la columna no exista el botón se oculta y la bandeja no filtra cerradas.
     */
    public static function supportsInboxClose(): bool
    {
        return self::$hasInboxClosed ??= (bool) Cache::remember(
            'leads.has_inbox_closed',
            600,
            fn () => Schema::hasColumn('leads', 'inbox_closed_at')
        );
    }

    protected $fillable = [
        'source', 'status',
        'contact_name', 'contact_company', 'contact_position', 'contact_phone', 'phone_normalized', 'contact_whatsapp', 'whatsapp_normalized', 'contact_email', 'contact_website',
        'customer_id', 'deal_id', 'whatsapp_conversation_id', 'pool_calculator_lead_id', 'assigned_to',
        'visitor_uuid', 'gclid', 'gbraid', 'wbraid',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term',
        'click_at', 'first_click', 'last_click',
        'first_contact_at', 'last_activity_at', 'notes',
    ];

    protected $casts = [
        'click_at'         => 'datetime',
        'first_contact_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'reply_pending_at' => 'datetime',
        'inbox_closed_at'  => 'datetime',
        'first_click'      => 'array',
        'last_click'       => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Negocio principal / mas reciente (leads.deal_id). Todos los negocios del lead: deals(). */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /** Negocios del lead (deals.lead_id), el mas reciente primero. */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'lead_id')->latest('id');
    }

    /**
     * Negocios que se muestran en la ficha: los del lead (deals.lead_id), el negocio
     * principal heredado (leads.deal_id) y los del mismo cliente aunque se hayan creado
     * desde Negocios, una cotización u otro lead. El más reciente primero.
     */
    public function relatedDealsQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Deal::query()
            ->where(function ($q) {
                $q->where('lead_id', $this->id);
                if ($this->deal_id) {
                    $q->orWhere('id', $this->deal_id);
                }
                if ($this->customer_id) {
                    $q->orWhere('customer_id', $this->customer_id);
                }
            })
            ->latest('id');
    }

    public function whatsappConversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class);
    }

    public function poolCalculatorLead(): BelongsTo
    {
        return $this->belongsTo(PoolCalculatorLead::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function calls(): HasMany
    {
        return $this->hasMany(LeadCall::class)->orderByDesc('started_at');
    }

    /** Notas internas del hilo (tabla lead_notes). Ojo: NO se llama `notes` porque choca con la columna de texto `leads.notes`. */
    public function noteEntries(): HasMany
    {
        return $this->hasMany(LeadNote::class)->latest('id');
    }

    public function adVisit(): BelongsTo
    {
        return $this->belongsTo(AdVisit::class, 'visitor_uuid', 'visitor_uuid');
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    public function conversionUploads(): HasMany
    {
        return $this->hasMany(GoogleConversionUpload::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * Bandeja a la que pertenece un lead: «entrada» (WhatsApp, llamadas, formularios, manuales y lo que
     * se integre después) o «correo» (los que llegaron por correo). Juntas cubren todos los leads.
     */
    public function scopeInbox($query, string $inbox)
    {
        return $inbox === self::INBOX_CORREO
            ? $query->where('source', 'correo')
            : $query->where(fn ($q) => $q->where('source', '!=', 'correo')->orWhereNull('source'));
    }

    /** Conversaciones que siguen en la bandeja (no cerradas). Sin la columna aún, no filtra nada. */
    public function scopeInboxActive($query)
    {
        return self::supportsInboxClose() ? $query->whereNull($this->qualifyColumn('inbox_closed_at')) : $query;
    }

    /** Conversaciones cerradas desde la bandeja. Sin la columna aún, ninguna. */
    public function scopeInboxClosed($query)
    {
        return self::supportsInboxClose() ? $query->whereNotNull($this->qualifyColumn('inbox_closed_at')) : $query->whereRaw('1 = 0');
    }

    public function isInboxClosed(): bool
    {
        return self::supportsInboxClose() && $this->inbox_closed_at !== null;
    }

    public function inboxCloser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inbox_closed_by');
    }

    public static function inboxOf(?string $source): string
    {
        return $source === 'correo' ? self::INBOX_CORREO : self::INBOX_ENTRADA;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->contact_name ?: ($this->contact_phone ?: ($this->contact_email ?: 'Lead #' . $this->id));
    }

    /** Número (E.164) al que se escribe por WhatsApp: el propio del lead o, si no tiene, el teléfono. */
    public function getWhatsappTargetAttribute(): ?string
    {
        return $this->whatsapp_normalized ?: $this->phone_normalized;
    }

    /** Número tal como se muestra en pantalla (el propio de WhatsApp o el teléfono). */
    public function getWhatsappDisplayAttribute(): ?string
    {
        return $this->contact_whatsapp ?: $this->contact_phone;
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getStatusToneAttribute(): string
    {
        return match ($this->status) {
            'nuevo'      => 'warn',
            'contactado' => 'neutral',
            'calificado' => 'ok',
            'convertido' => 'ok',
            'descartado' => 'bad',
            default      => 'neutral',
        };
    }

    /** Identificador de clic vigente (GCLID gana sobre GBRAID/WBRAID). */
    public function getClickIdentifierAttribute(): ?array
    {
        foreach (['gclid', 'gbraid', 'wbraid'] as $type) {
            if (! empty($this->{$type})) {
                return ['type' => $type, 'value' => $this->{$type}];
            }
        }

        return null;
    }

    /** Etiquetas reutilizables (tabla tags, compartida con Negocios). */
    public function tags(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Tag::class, 'lead_tag')->withTimestamps()->orderBy('name');
    }
}

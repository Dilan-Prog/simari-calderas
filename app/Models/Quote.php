<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    use LogsActivity;

    protected static function logEntityType(): string
    {
        return 'quote';
    }

    protected $fillable = [
        'quote_number',
        'project_id',
        'service_page_id',
        'created_by_user_id',
        'customer_id',
        'visitor_uuid',
        'visitor_uuid_confidence',
        'status',
        'guest_name',
        'guest_email',
        'guest_phone',
        'guest_company',
        'guest_rfc',
        'currency',
        'exchange_rate',
        'subtotal',
        'discount_total',
        'tax_rate',
        'tax_total',
        'isr_retention_rate',
        'isr_retention_total',
        'total',
        'valid_until',
        'delivery_time',
        'delivery_date',
        'sent_at',
        'last_reminder_sent_at',
        'accepted_at',
        'rejected_at',
        'notes',
        'terms_conditions',
        'terms_selection',
        'converted_to_order_id',
        // Cotizaciones v2 (diseño SAP, 13 dic 2026). Ver 2026_12_13_600000_add_sap_fields_to_quotes.
        'contact_id',
        'discount_percent',
        'warranty',
        'payment_terms',
        'internal_notes',
        'cfdi_use',
        'tax_regime',
        'fiscal_zip',
        'sat_payment_method',
        'sat_payment_form',
        'credit_days',
        'advance_percent',
        'shipping_method',
        'shipping_carrier',
        'shipping_address_id',
        'shipping_cost',
        'service_type_id',
        'service_date',
        'service_time',
        'service_duration',
        'technician_user_id',
        'service_address_id',
        // Cambios de diseño 13 dic (2026_12_13_700000): almacén de cabecera y varios técnicos.
        'warehouse_id',
        'service_technician_ids',
        // Origen de la cotización (Seguimiento, 18 dic 2026): quién y cuándo lo asignó se llenan solos.
        'quote_origin_id',
    ];

    protected $casts = [
        'subtotal'             => 'decimal:2',
        'discount_total'       => 'decimal:2',
        'tax_rate'             => 'decimal:2',
        'exchange_rate'        => 'decimal:4',
        'tax_total'            => 'decimal:2',
        'isr_retention_rate'   => 'decimal:2',
        'isr_retention_total'  => 'decimal:2',
        'total'                => 'decimal:2',
        'valid_until'          => 'date',
        'delivery_date'        => 'date',
        'terms_selection'      => 'array',
        'sent_at'              => 'datetime',
        'last_reminder_sent_at' => 'datetime',
        'accepted_at'          => 'datetime',
        'rejected_at'          => 'datetime',
        'discount_percent'     => 'decimal:2',
        'advance_percent'      => 'decimal:2',
        'shipping_cost'        => 'decimal:2',
        'service_date'         => 'date',
        'service_technician_ids' => 'array',
        'quote_origin_set_at'  => 'datetime',
    ];

    protected static function booted(): void
    {
        // Al asignar o cambiar el origen, guarda quién y cuándo (se muestra en Seguimiento).
        static::saving(function (self $q) {
            // Una cotización nueva sin origen toma el «Llegó por» de su cliente, la cree quien la cree.
            if (! $q->exists && ! $q->quote_origin_id && $q->customer_id) {
                $origin = QuoteOrigin::forChannel(Customer::whereKey($q->customer_id)->first()?->channel);
                if ($origin) {
                    $q->quote_origin_id = $origin->id;
                }
            }
            if ($q->isDirty('quote_origin_id')) {
                $q->quote_origin_set_by = $q->quote_origin_id ? auth()->id() : null;
                $q->quote_origin_set_at = $q->quote_origin_id ? now() : null;
            }
        });
    }

    /** Origen de la cotización (tienda en línea, orgánico, pagado…). */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(QuoteOrigin::class, 'quote_origin_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Lead de la Bandeja al que se mandó a seguimiento («Dar seguimiento»). */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** Negocios a los que está ligada (tabla deal_quote). */
    public function deals(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Deal::class, 'deal_quote')->withTimestamps();
    }

    /** El "Servicio ID": el servicio web (página de servicio) al que corresponde este documento. */
    public function servicePage(): BelongsTo
    {
        return $this->belongsTo(ServicePage::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    // Visita de anuncio (gclid/wbraid/UTM) conectada a esta cotización --
    // ver Backend\QuoteController::store()/update() para cómo se puebla
    // (exact vía customer, o matched_by_contact vía email/teléfono).
    public function adVisit(): BelongsTo
    {
        return $this->belongsTo(AdVisit::class, 'visitor_uuid', 'visitor_uuid');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('sort_order');
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    // ── Cotizaciones v2 (diseño SAP) ─────────────────────────────────────────

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'contact_id');
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_user_id');
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'shipping_address_id');
    }

    public function serviceAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'service_address_id');
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function isEditable(?\App\Models\User $user = null): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }
        return in_array($this->status, ['draft', 'sent']);
    }

    /**
     * Entrega general para vistas y PDF: la fecha (DD/MM/AAAA) si la hay; si no, el texto anterior
     * (delivery_time, cotizaciones previas a la fecha). null si no hay ninguno.
     */
    public function deliveryLabel(): ?string
    {
        if ($this->delivery_date) {
            return \App\Support\SapDate::d($this->delivery_date);
        }

        return filled($this->delivery_time) ? (string) $this->delivery_time : null;
    }

    /** «Fecha de entrega» con fecha; «Tiempo de entrega» con el texto anterior. */
    public function deliveryCaption(): string
    {
        return $this->delivery_date ? 'Fecha de entrega' : 'Tiempo de entrega';
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(now()->startOfDay());
    }

    public function getHasServiceItemsAttribute(): bool
    {
        return $this->items->contains(fn (QuoteItem $item) => $item->isService());
    }

    public function getHasProductItemsAttribute(): bool
    {
        return $this->items->contains(fn (QuoteItem $item) => $item->isProduct());
    }

    public function getHasEmailAttribute(): bool
    {
        return filled($this->customer?->email) || filled($this->guest_email);
    }

    public function getHasWhatsappAttribute(): bool
    {
        return filled($this->customer?->phone) || filled($this->guest_phone);
    }

    public static function statusLabel(string $status): string
    {
        return match($status) {
            // Nomenclatura SAP ECC / S/4HANA (ver QuoteCatalogs::STATUS).
            'draft'    => 'Abierta',
            'sent'     => 'Enviada',
            'accepted' => 'Tratada completamente',
            'rejected' => 'Rechazada',
            'expired'  => 'Validez vencida',
            default    => $status,
        };
    }
}

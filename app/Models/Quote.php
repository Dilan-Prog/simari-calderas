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
        'sent_at',
        'last_reminder_sent_at',
        'accepted_at',
        'rejected_at',
        'notes',
        'terms_conditions',
        'terms_selection',
        'converted_to_order_id',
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
        'terms_selection'      => 'array',
        'sent_at'              => 'datetime',
        'last_reminder_sent_at' => 'datetime',
        'accepted_at'          => 'datetime',
        'rejected_at'          => 'datetime',
    ];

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
            'draft'    => 'Borrador',
            'sent'     => 'Enviada',
            'accepted' => 'Aceptada',
            'rejected' => 'Rechazada',
            'expired'  => 'Vencida',
            default    => $status,
        };
    }
}

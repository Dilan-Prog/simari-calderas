<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reseña de un producto escrita por el cliente que lo compró («Compra verificada»): una por producto y pedido.
 * Nada se publica solo: pendiente → publicada / rechazada / oculta (motivo obligatorio para rechazar u ocultar).
 * El texto del cliente nunca se edita en el admin; solo se modera y se responde en público. Ver App\Support\ProductReviews.
 */
class ProductReview extends Model
{
    public const ST_PENDING = 'pendiente';
    public const ST_PUBLISHED = 'publicada';
    public const ST_REJECTED = 'rechazada';
    public const ST_HIDDEN = 'oculta';

    public const STATUSES = [
        self::ST_PENDING => ['Pendiente', 'warn'],
        self::ST_PUBLISHED => ['Publicada', 'ok'],
        self::ST_REJECTED => ['Rechazada', 'bad'],
        self::ST_HIDDEN => ['Oculta', 'neu'],
    ];

    public const ORIGINS = ['enlace' => 'Enlace', 'cuenta' => 'Cuenta'];

    protected $fillable = [
        'product_id', 'order_type', 'order_id', 'order_item_id', 'review_request_id', 'customer_id', 'origin',
        'rating', 'title', 'body', 'display_name', 'consent_at', 'status', 'status_reason', 'reply', 'replied_at',
        'replied_by_user_id', 'published_at', 'moderated_at', 'moderated_by_user_id', 'submitted_ip',
    ];

    protected $casts = [
        'rating' => 'integer',
        'consent_at' => 'datetime',
        'replied_at' => 'datetime',
        'published_at' => 'datetime',
        'moderated_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ReviewRequest::class, 'review_request_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ReviewPhoto::class)->orderBy('sort')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReviewEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function scopePublished($q)
    {
        return $q->where('status', self::ST_PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::ST_PUBLISHED;
    }

    /** El cliente puede cambiarla mientras no se haya moderado (pendiente). */
    public function isEditableByCustomer(): bool
    {
        return $this->status === self::ST_PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? (string) $this->status;
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status][1] ?? 'neu';
    }
}

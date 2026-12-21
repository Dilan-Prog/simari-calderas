<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * «Pedir reseña» de un pedido: enlace único /r/{token} (sin iniciar sesión) que vence a los 90 días. Queda el registro de
 * quién lo pidió, por qué canal (WhatsApp, correo, copiar enlace) y cuántas veces se mandó.
 */
class ReviewRequest extends Model
{
    public const VALID_DAYS = 90;

    protected $fillable = [
        'token', 'order_type', 'order_id', 'customer_id', 'contact_name', 'contact_email', 'contact_phone', 'product_ids',
        'template', 'message', 'channel', 'sent_count', 'created_by_user_id', 'expires_at', 'last_sent_at', 'opened_at',
    ];

    protected $casts = [
        'product_ids' => 'array',
        'sent_count' => 'integer',
        'expires_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'opened_at' => 'datetime',
    ];

    public static function newToken(): string
    {
        do {
            $t = Str::random(4) . '-' . Str::random(6);
        } while (static::where('token', $t)->exists());

        return $t;
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReviewEvent::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function url(): string
    {
        return route('reviews.link', $this->token);
    }
}

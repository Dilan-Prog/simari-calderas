<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de una reseña o de una solicitud: pidió, abrió, envió, editó, publicó, rechazó, ocultó, respondió. */
class ReviewEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_review_id', 'review_request_id', 'event', 'detail', 'user_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

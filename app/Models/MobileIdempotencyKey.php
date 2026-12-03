<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Clave de idempotencia de una escritura de la app móvil y la respuesta guardada
 * (middleware App\Http\Middleware\MobileIdempotency).
 */
class MobileIdempotencyKey extends Model
{
    protected $table = 'mobile_idempotency_keys';

    protected $fillable = [
        'key', 'user_id', 'method', 'path', 'request_hash',
        'status_code', 'response_body', 'completed_at',
    ];

    protected $casts = [
        'status_code'  => 'integer',
        'completed_at' => 'datetime',
    ];
}

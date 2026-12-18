<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Gestión de cobranza de una cuenta por cobrar (llamada, correo, visita…), con promesa de pago opcional. */
class CollectionActivity extends Model
{
    public const TYPES = ['llamada' => 'Llamada', 'correo' => 'Correo', 'whatsapp' => 'WhatsApp', 'visita' => 'Visita', 'sms' => 'Mensaje SMS'];

    protected $fillable = ['receivable_id', 'activity_date', 'type', 'contact', 'result', 'promise_date', 'promise_amount', 'created_by_user_id'];

    protected $casts = [
        'activity_date' => 'date',
        'promise_date' => 'date',
        'promise_amount' => 'decimal:2',
    ];

    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }
}

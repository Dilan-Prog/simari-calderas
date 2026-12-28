<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Lead (o cliente: customer_id) agregado a mano a una audiencia personalizada (Audience::TYPE_MANUAL). */
class AudienceMember extends Model
{
    public const SOURCES = [
        'inbox_entrada' => 'Inbox de entrada',
        'inbox_correo'  => 'Inbox de correo',
        'audiencias'    => 'Audiencias',
        'ficha_lead'    => 'Ficha del lead',
        'ficha_cliente' => 'Ficha del cliente',
        'lista_clientes' => 'Lista de clientes',
    ];

    protected $fillable = ['audience_id', 'lead_id', 'customer_id', 'source', 'added_by'];

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    /** ¿Ya corrió la migración que deja agregar clientes? */
    public static function supportsCustomers(): bool
    {
        return (bool) Cache::remember('audiences.customers_ready', 600, fn () => Schema::hasColumn('audience_members', 'customer_id'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}

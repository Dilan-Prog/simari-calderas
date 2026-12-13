<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Persona de contacto de un cliente (Clientes v2, decisión D1).
 * El principal (is_primary) es espejo de first_name/last_name/email/phone del cliente.
 */
class CustomerContact extends Model
{
    use LogsActivity;

    protected $fillable = ['customer_id', 'name', 'position', 'email', 'phone', 'is_primary', 'notes', 'sort_order'];

    protected $casts = ['is_primary' => 'boolean'];

    protected static function logEntityType(): string
    {
        return 'customer_contact';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'contact_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'contact_id');
    }
}

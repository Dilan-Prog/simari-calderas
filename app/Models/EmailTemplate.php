<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class EmailTemplate extends Model
{
    use HasFactory, LogsActivity;

    protected static function logEntityType(): string
    {
        return 'email_template';
    }

    private static ?bool $ready = null;

    protected $fillable = [
        'name',
        'subject',
        'html_body',
        'type',
        'purpose',
        'is_active',
        'created_by',
        'blocks_json',
        'builder_mode',
        'is_system',
        'system_key',
    ];

    protected $casts = [
        'blocks_json' => 'array',
        'is_system'   => 'boolean',
        'is_active'   => 'boolean',
    ];

    /** ¿Ya corrió la migración de «para qué es» y «activa»? Mientras no, todo sigue saliendo como antes. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready ?: Schema::hasColumn('email_templates', 'purpose');
    }

    /** Las que se pueden elegir para un uso, por nombre. */
    public function scopeAvailable(Builder $q, string $purpose): Builder
    {
        return self::ready() ? $q->where('purpose', $purpose)->where('is_active', true)->orderBy('name') : $q->whereRaw('1 = 0');
    }

    /** Listas de campañas, secuencias, flujos y redacción: sin las de pedidos (ahí no hay pedido que las llene) ni las inactivas. */
    public function scopeGeneral(Builder $q): Builder
    {
        return self::ready() ? $q->where('is_active', true)->where(fn ($w) => $w->whereNull('purpose')->orWhere('purpose', '!=', 'pedido')) : $q;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

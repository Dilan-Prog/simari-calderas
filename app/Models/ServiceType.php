<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceType extends Model
{
    protected $table = 'service_types';

    // La tabla no tiene created_at/updated_at (sin esto el panel daba 500 al guardar).
    public $timestamps = false;

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    // ── Relations ──────────────────────────────────────────────────────────────

    public function services(): HasMany
    {
        return $this->hasMany(TechnicalService::class, 'service_type_id');
    }

    // ── Scopes ─────────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}

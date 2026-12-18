<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plantilla del panel «Exportar productos»: columnas, formato y opciones. Privada o compartida. */
class ExportTemplate extends Model
{
    protected $fillable = ['name', 'user_id', 'shared', 'columns', 'format', 'options'];

    protected $casts = ['shared' => 'boolean', 'columns' => 'array', 'options' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo($query, int $userId)
    {
        return $query->where(fn ($q) => $q->where('user_id', $userId)->orWhere('shared', true));
    }
}

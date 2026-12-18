<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una importación real del asistente de Productos v2; permite «Deshacer importación» durante 15 min. */
class ImportBatch extends Model
{
    public const UNDO_MINUTES = 15;

    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'mode', 'file_name', 'created_ids', 'updated_snapshot', 'rows_created', 'rows_updated', 'created_at', 'undone_at'];

    protected $casts = [
        'created_ids' => 'array',
        'updated_snapshot' => 'array',
        'created_at' => 'datetime',
        'undone_at' => 'datetime',
    ];

    public function undoUntil(): ?\Illuminate\Support\Carbon
    {
        return $this->created_at ? $this->created_at->copy()->addMinutes(self::UNDO_MINUTES) : null;
    }

    public function canBeUndone(): bool
    {
        return $this->undone_at === null && $this->undoUntil() && now()->lessThanOrEqualTo($this->undoUntil())
            && ($this->rows_created + $this->rows_updated) > 0;
    }
}

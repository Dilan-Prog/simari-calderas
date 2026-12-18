<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de exportaciones de Productos v2; el archivo se conserva 7 días. */
class ExportRun extends Model
{
    public const KEEP_DAYS = 7;

    public $timestamps = false;

    protected $fillable = ['user_id', 'template_id', 'format', 'file_name', 'columns', 'filters', 'rows', 'file_path', 'created_at'];

    protected $casts = ['columns' => 'array', 'filters' => 'array', 'created_at' => 'datetime'];

    public function template()
    {
        return $this->belongsTo(ExportTemplate::class, 'template_id');
    }
}

<?php

namespace App\Models;

use App\Support\UploadPath;
use Illuminate\Database\Eloquent\Model;

class ProductDocument extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'type',
        'path',
        'original_name',
        'created_at',
    ];

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }

    public function getUrlAttribute(): string
    {
        return UploadPath::url($this->path);
    }

    /** El archivo ya no está en el servidor (p. ej. se subió a public/ antes del 23 jul 2026 y un deploy lo borró). */
    public function fileMissing(): bool
    {
        $path = trim((string) $this->path);

        return $path === '' || ! is_file(UploadPath::full($path));
    }

    /**
     * Documentos sin archivo de todo el catálogo: [product_id => ['Ficha Técnica', …]]. Una sola pasada por petición
     * (lo usan el indicador «PDF rotos», su filtro y la columna del Índice de productos).
     */
    public static function brokenByProduct(): array
    {
        $req = app()->bound('request') ? request() : null;
        if ($req && $req->attributes->has('sap_broken_docs')) {
            return $req->attributes->get('sap_broken_docs');
        }
        $out = [];
        static::query()->select(['id', 'product_id', 'type', 'path'])->orderBy('id')->each(function (self $d) use (&$out) {
            if ($d->product_id && $d->fileMissing()) {
                $out[$d->product_id][] = static::typeLabel((string) $d->type);
            }
        });
        $req?->attributes->set('sap_broken_docs', $out);

        return $out;
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'ficha' => 'Ficha Técnica',
            'manual' => 'Manual de Instalación',
            'catalogo' => 'Catálogo del Producto',
            'certificacion' => 'Certificaciones',
            'garantia' => 'Garantía',
            default => 'Documento Adicional',
        };
    }
}

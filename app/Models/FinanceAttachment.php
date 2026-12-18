<?php

namespace App\Models;

use App\Support\PrivateUploadPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Archivo privado de Finanzas (compartido por CxC y CxP): comprobante de cobro/pago, XML o PDF del CFDI.
 * attachable_type = receivable | payable | payment (clave corta, ver TYPES). Vive en PrivateUploadPath y
 * solo se entrega por FinanceAttachmentController (permiso del módulo del documento).
 */
class FinanceAttachment extends Model
{
    /** clave => [clase, módulo de permisos] */
    public const TYPES = [
        'receivable' => [Receivable::class, 'receivables'],
        'payable' => [Payable::class, 'payables'],
        'payment' => [Payment::class, 'payments'],
    ];

    public const KINDS = ['comprobante' => 'Comprobante', 'cfdi_xml' => 'XML del CFDI', 'cfdi_pdf' => 'PDF del CFDI', 'otro' => 'Otro'];

    /** Extensiones aceptadas y tamaño máximo (KB) para la validación de Laravel. */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'xml'];
    public const MAX_KB = 10240;

    /**
     * Extensiones extra por módulo dueño, además de EXTENSIONS (los módulos que no aparecen aquí aceptan solo
     * EXTENSIONS). CxP acepta hojas de cálculo (conciliaciones del proveedor) según el diseño aprobado.
     */
    public const EXTRA_EXTENSIONS = [
        'payable' => ['xlsx'],
    ];

    /** Extensiones aceptadas para archivos de ese tipo de documento (receivable | payable | payment). */
    public static function extensionsFor(?string $type): array
    {
        return array_values(array_unique(array_merge(self::EXTENSIONS, self::EXTRA_EXTENSIONS[$type] ?? [])));
    }

    /** «PDF, JPG, PNG o XML» / «PDF, JPG, PNG, XML o XLSX» para mensajes y ayudas. */
    public static function extensionsLabel(?string $type): string
    {
        $l = array_map('strtoupper', array_values(array_diff(self::extensionsFor($type), ['jpeg'])));
        $last = array_pop($l);

        return $l ? implode(', ', $l) . ' o ' . $last : (string) $last;
    }

    protected $fillable = [
        'attachable_type', 'attachable_id', 'kind', 'payment_id', 'path', 'original_name', 'mime', 'extension',
        'size', 'meta', 'uploaded_by_user_id',
    ];

    protected $casts = [
        'meta' => 'array',
        'size' => 'integer',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function scopeFor(Builder $q, string $type, int $id): Builder
    {
        return $q->where('attachable_type', $type)->where('attachable_id', $id);
    }

    /** Documento dueño (Receivable, Payable o Payment) o null. */
    public function attachable(): ?Model
    {
        $class = self::TYPES[$this->attachable_type][0] ?? null;

        return $class ? $class::find($this->attachable_id) : null;
    }

    public static function permissionModule(string $type): ?string
    {
        return self::TYPES[$type][1] ?? null;
    }

    public function absolutePath(): string
    {
        return PrivateUploadPath::path($this->path);
    }

    public function isSpreadsheet(): bool
    {
        return strtolower((string) $this->extension) === 'xlsx';
    }

    /** PDF | JPG | PNG | XML | XLSX */
    public function typeLabel(): string
    {
        $e = strtolower((string) $this->extension);

        return $e === 'jpeg' ? 'JPG' : strtoupper($e ?: 'archivo');
    }

    public function sizeLabel(): string
    {
        $b = (int) $this->size;

        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }

    public function isImage(): bool
    {
        return in_array(strtolower((string) $this->extension), ['jpg', 'jpeg', 'png'], true);
    }

    public function isPdf(): bool
    {
        return strtolower((string) $this->extension) === 'pdf';
    }

    public function isXml(): bool
    {
        return strtolower((string) $this->extension) === 'xml';
    }
}

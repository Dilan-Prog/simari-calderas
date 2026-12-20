<?php

namespace App\Models;

use App\Support\Cfdi\CfdiXml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos del CFDI (factura) de un documento de Finanzas, compartido por CxC y CxP: uno por documento
 * (cfdiable_type = receivable | payable). El XML/PDF adjuntos son FinanceAttachment (kind cfdi_xml / cfdi_pdf).
 */
class FinanceCfdi extends Model
{
    protected $fillable = [
        'cfdiable_type', 'cfdiable_id', 'uuid', 'series', 'folio', 'issue_date', 'issuer_rfc', 'issuer_name',
        'receiver_rfc', 'receiver_name', 'cfdi_use', 'payment_method', 'payment_form', 'currency', 'total',
        'xml_attachment_id', 'pdf_attachment_id',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'total' => 'decimal:2',
    ];

    public static function for(string $type, int $id): ?self
    {
        return static::query()->where('cfdiable_type', $type)->where('cfdiable_id', $id)->first();
    }

    public static function forOrNew(string $type, int $id): self
    {
        return static::for($type, $id) ?? new static(['cfdiable_type' => $type, 'cfdiable_id' => $id]);
    }

    public function xmlAttachment(): BelongsTo
    {
        return $this->belongsTo(FinanceAttachment::class, 'xml_attachment_id');
    }

    public function pdfAttachment(): BelongsTo
    {
        return $this->belongsTo(FinanceAttachment::class, 'pdf_attachment_id');
    }

    public function isPpd(): bool
    {
        return $this->payment_method === 'PPD';
    }

    /** «A-0012» con serie y folio, o solo lo que haya. */
    public function seriesFolio(): string
    {
        return trim((string) $this->series . ($this->series && $this->folio ? '-' : '') . (string) $this->folio);
    }

    /** Reglas de validación de los campos capturables (mismas para CxC y CxP). */
    public static function rules(): array
    {
        return [
            'uuid' => ['nullable', 'string', 'regex:' . CfdiXml::UUID_PATTERN],
            'series_folio' => ['nullable', 'string', 'max:60'],
            'issue_date' => ['nullable', 'date'],
            'receiver_rfc' => ['nullable', 'string', 'regex:' . CfdiXml::RFC_PATTERN],
            'issuer_rfc' => ['nullable', 'string', 'regex:' . CfdiXml::RFC_PATTERN],
            'cfdi_use' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\SapCatalog::map('cfdi-uses')))],
            'payment_method' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\SapCatalog::map('sat-payment-methods')))],
            'payment_form' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\SapCatalog::map('sat-payment-forms')))],
            'total' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
        ];
    }

    public static function messages(): array
    {
        return [
            'uuid.regex' => 'El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.',
            'receiver_rfc.regex' => 'El RFC receptor no tiene el formato de RFC (12 o 13 caracteres).',
            'issuer_rfc.regex' => 'El RFC emisor no tiene el formato de RFC (12 o 13 caracteres).',
            'issue_date.date' => 'La fecha de emisión del CFDI no es una fecha válida (DD/MM/AAAA).',
            'total.gt' => 'El total del CFDI debe ser un número mayor a 0.',
            'cfdi_use.in' => 'Elige un Uso del CFDI del catálogo.',
            'payment_method.in' => 'Elige PUE o PPD.',
            'payment_form.in' => 'Elige una forma de pago del catálogo.',
        ];
    }
}

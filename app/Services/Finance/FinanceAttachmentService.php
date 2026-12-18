<?php

namespace App\Services\Finance;

use App\Models\FinanceAttachment;
use App\Models\User;
use App\Support\Cfdi\CfdiXml;
use App\Support\Cfdi\CfdiXmlException;
use App\Support\PrivateUploadPath;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Archivos privados de Finanzas (compartido por CxC y CxP).
 *
 *   $svc->store($file, 'receivable', $id, 'comprobante', $paymentId, auth()->id());
 *   $svc->store($xml, 'payable', $id, 'cfdi_xml');   // lee el CFDI y guarda sus datos en meta['cfdi']
 *   $svc->delete($attachment);
 *   FinanceAttachmentService::fileRules()             // reglas de Laravel: PDF/JPG/PNG/XML, máx. 10 MB
 *   FinanceAttachmentService::fileRules(true, 'payable') // + las extensiones extra del módulo (CxP: XLSX)
 *   FinanceAttachmentService::can($user, $att|$type, 'view'|'edit')
 *
 * Los archivos quedan en PrivateUploadPath::base()/finance/{tipo}/{id}/ con nombre aleatorio (nunca bajo /media).
 */
class FinanceAttachmentService
{
    /** $type = tipo de documento dueño; null (o uno sin extras) deja las reglas de siempre. */
    public static function fileRules(bool $required = true, ?string $type = null): array
    {
        $exts = FinanceAttachment::extensionsFor($type);
        if ($exts === FinanceAttachment::EXTENSIONS) {
            return [$required ? 'required' : 'nullable', 'file', 'max:' . FinanceAttachment::MAX_KB, 'mimes:' . implode(',', FinanceAttachment::EXTENSIONS)];
        }
        // Un XLSX es un ZIP: según libmagic su contenido se detecta como xlsx o zip. La extensión del nombre
        // la exige la regla extensions (y store() otra vez), así que un .zip no entra.
        $mimes = in_array('xlsx', $exts, true) ? array_merge($exts, ['zip']) : $exts;

        return [$required ? 'required' : 'nullable', 'file', 'max:' . FinanceAttachment::MAX_KB, 'extensions:' . implode(',', $exts), 'mimes:' . implode(',', $mimes)];
    }

    public static function fileMessages(string $field = 'file', ?string $type = null): array
    {
        $only = 'Solo se aceptan ' . FinanceAttachment::extensionsLabel($type) . '.';

        return [
            $field . '.required' => 'Elige un archivo.',
            $field . '.max' => 'El archivo pesa más de 10 MB.',
            $field . '.mimes' => $only,
            $field . '.extensions' => $only,
            $field . '.file' => 'No se recibió el archivo.',
            $field . '.uploaded' => 'No se pudo subir el archivo (¿pesa más de 10 MB?).',
        ];
    }

    /** ¿El usuario puede ver ('view') o modificar ('edit') archivos de ese tipo de documento? */
    public static function can(?User $user, FinanceAttachment|string $typeOrAtt, string $action = 'view'): bool
    {
        $type = $typeOrAtt instanceof FinanceAttachment ? $typeOrAtt->attachable_type : $typeOrAtt;
        $module = FinanceAttachment::permissionModule($type);

        return $user && $module && method_exists($user, 'hasPermission') && $user->hasPermission($module, $action);
    }

    /**
     * Guarda el archivo. kind=cfdi_xml exige un CFDI legible (DomainException con el motivo si no lo es).
     * @throws DomainException
     */
    public function store(UploadedFile $file, string $type, int $id, string $kind = 'comprobante', ?int $paymentId = null, ?int $userId = null): FinanceAttachment
    {
        $class = FinanceAttachment::TYPES[$type][0] ?? null;
        if (! $class || ! $class::whereKey($id)->exists()) {
            throw new DomainException('El documento ya no existe.');
        }
        if (! isset(FinanceAttachment::KINDS[$kind])) {
            throw new DomainException('Tipo de archivo inválido.');
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        if (! in_array($ext, FinanceAttachment::extensionsFor($type), true)) {
            throw new DomainException('Solo se aceptan ' . FinanceAttachment::extensionsLabel($type) . '.');
        }
        if ($file->getSize() > FinanceAttachment::MAX_KB * 1024) {
            throw new DomainException('El archivo pesa más de 10 MB.');
        }
        if ($kind === 'cfdi_xml' && $ext !== 'xml') {
            throw new DomainException('El CFDI debe ser un archivo XML.');
        }
        if ($kind === 'cfdi_pdf' && $ext !== 'pdf') {
            throw new DomainException('La representación impresa del CFDI debe ser un PDF.');
        }

        $meta = null;
        if ($ext === 'xml' && $kind === 'cfdi_xml') {
            try {
                $meta = ['cfdi' => CfdiXml::parseFile($file->getRealPath())];
            } catch (CfdiXmlException $e) {
                throw new DomainException($e->getMessage());
            }
        }

        $dir = 'finance/' . $type . '/' . $id;
        $abs = PrivateUploadPath::base() . '/' . $dir;
        if (! is_dir($abs)) {
            @mkdir($abs, 0750, true);
        }
        $name = Str::random(24) . '.' . $ext;
        $original = mb_substr(preg_replace('/[\x00-\x1F\/\\\\]+/u', '_', $file->getClientOriginalName() ?: ('archivo.' . $ext)), 0, 200);
        $size = (int) $file->getSize();
        $mime = $file->getClientMimeType();
        $file->move($abs, $name);

        return FinanceAttachment::create([
            'attachable_type' => $type,
            'attachable_id' => $id,
            'kind' => $kind,
            'payment_id' => $paymentId,
            'path' => $dir . '/' . $name,
            'original_name' => $original,
            'mime' => $mime,
            'extension' => $ext,
            'size' => $size,
            'meta' => $meta,
            'uploaded_by_user_id' => $userId,
        ]);
    }

    public function delete(FinanceAttachment $att): void
    {
        $path = null;
        try {
            $path = $att->absolutePath();
        } catch (\InvalidArgumentException $e) {
        }
        $att->delete();
        if ($path && is_file($path)) {
            @unlink($path);
        }
    }

    /** Filas para una tabla (ALV) de archivos: id, nombre, tipo, cobro ligado, fecha, subido por, tamaño, urls. */
    public static function rows(iterable $attachments): array
    {
        $out = [];
        foreach ($attachments as $a) {
            $out[] = [
                'id' => $a->id,
                'name' => $a->original_name,
                'type' => $a->typeLabel(),
                'kind' => $a->kind,
                'payment' => $a->payment?->number,
                'payment_id' => $a->payment_id,
                'date' => $a->created_at?->format('d/m/Y'),
                'by' => $a->uploadedBy?->name ?? '—',
                'size' => $a->sizeLabel(),
                'bytes' => (int) $a->size,
                'is_image' => $a->isImage(),
                'is_pdf' => $a->isPdf(),
                'is_xml' => $a->isXml(),
                'cfdi_total' => $a->meta['cfdi']['total'] ?? null,
                'view_url' => route('admin.finance-attachments.show', $a->id),
                'download_url' => route('admin.finance-attachments.download', $a->id),
                'delete_url' => route('admin.finance-attachments.destroy', $a->id),
            ];
        }

        return $out;
    }
}

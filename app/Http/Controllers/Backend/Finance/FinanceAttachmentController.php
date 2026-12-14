<?php

namespace App\Http\Controllers\Backend\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAttachment;
use App\Services\Finance\FinanceAttachmentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Archivos privados de Finanzas (CxC, CxP, pagos): subir, ver en línea, descargar y quitar.
 * El permiso se toma del módulo del documento dueño (receivables / payables / payments): ver = view,
 * subir y quitar = edit. Ningún archivo vive bajo /media.
 */
class FinanceAttachmentController extends Controller
{
    public function __construct(private FinanceAttachmentService $files)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $type = (string) $request->input('attachable_type');
        $data = $request->validate([
            'attachable_type' => ['required', 'string', 'in:' . implode(',', array_keys(FinanceAttachment::TYPES))],
            'attachable_id' => ['required', 'integer', 'min:1'],
            'kind' => ['nullable', 'string', 'in:' . implode(',', array_keys(FinanceAttachment::KINDS))],
            'payment_id' => ['nullable', 'integer', 'exists:payments,id'],
            'file' => FinanceAttachmentService::fileRules(true, $type),
        ], FinanceAttachmentService::fileMessages('file', $type));
        abort_unless(FinanceAttachmentService::can($request->user(), $data['attachable_type'], 'edit'), 403);

        try {
            $att = $this->files->store($request->file('file'), $data['attachable_type'], (int) $data['attachable_id'], $data['kind'] ?? 'comprobante', $data['payment_id'] ?? null, $request->user()?->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['file' => [$e->getMessage()]]], 422);
        }

        return response()->json(['ok' => true, 'attachment' => FinanceAttachmentService::rows([$att->load('payment', 'uploadedBy')])[0]]);
    }

    public function show(Request $request, int $attachment)
    {
        return $this->serve($request, $attachment, 'inline');
    }

    public function download(Request $request, int $attachment)
    {
        return $this->serve($request, $attachment, 'attachment');
    }

    public function destroy(Request $request, int $attachment): JsonResponse
    {
        $att = FinanceAttachment::findOrFail($attachment);
        abort_unless(FinanceAttachmentService::can($request->user(), $att, 'edit'), 403);
        $name = $att->original_name;
        $this->files->delete($att);

        return response()->json(['ok' => true, 'message' => 'Se quitó «' . $name . '».']);
    }

    private function serve(Request $request, int $id, string $disposition)
    {
        $att = FinanceAttachment::findOrFail($id);
        abort_unless(FinanceAttachmentService::can($request->user(), $att, 'view'), 403);
        $path = $att->absolutePath();
        abort_unless(is_file($path), 404, 'El archivo ya no está en el servidor.');

        $mime = match (strtolower((string) $att->extension)) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'xml' => 'text/plain; charset=UTF-8', // se muestra como texto: nunca se interpreta en el navegador
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition . '; filename="' . addcslashes($att->original_name, '"\\') . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }
}

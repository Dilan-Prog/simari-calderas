<?php

namespace App\Http\Controllers\Backend\Mail;

use App\Http\Controllers\Controller;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Support\UploadPath;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Descarga / vista previa de adjuntos de correo. Solo con sesión y permiso 'emails' (la ruta lo exige);
 * los archivos viven fuera de las URL públicas («mail-attachments/…» bajo UploadPath) y nunca se
 * enlazan directo. La ruta guardada se valida contra la carpeta de adjuntos (sin «..»).
 *
 * Vista previa en el navegador solo para PDF e imágenes rasterizadas; lo demás (incluido SVG y HTML)
 * siempre se descarga, con nosniff y CSP sandbox.
 */
class MailAttachmentController extends Controller
{
    public const PREVIEWABLE = ['application/pdf', 'image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp', 'image/bmp'];

    public function show(Request $request, EmailAttachment $attachment): BinaryFileResponse
    {
        $attachment->loadMissing('message');
        $account = EmailAccount::primary();
        abort_unless($account && $attachment->message && (int) $attachment->message->account_id === (int) $account->id, 404);

        $real = $this->resolvePath($attachment);
        abort_unless($real, 404, 'El archivo del adjunto no está disponible.');

        $mime = strtolower(trim(explode(';', (string) $attachment->mime)[0]));
        $preview = in_array($mime, self::PREVIEWABLE, true) && ! $request->boolean('download');
        $name = $this->safeName($attachment->filename);
        $fallback = preg_replace('/[^\x20-\x7E]|[\\\\\/"%]/', '_', $name) ?: 'adjunto';

        $headers = [
            'Content-Type'            => $preview ? $mime : 'application/octet-stream',
            'X-Content-Type-Options'  => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
            'Cache-Control'           => 'private, max-age=600',
            'Referrer-Policy'         => 'no-referrer',
        ];
        // Los PDF se ven con el visor del navegador: un sandbox estricto lo bloquea en algunos navegadores.
        if ($mime === 'application/pdf' && $preview) {
            $headers['Content-Security-Policy'] = "default-src 'none'; object-src 'self'; frame-ancestors 'self'";
        }

        $response = new BinaryFileResponse($real, 200, $headers, false);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            $preview ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            $fallback
        ));

        return $response;
    }

    /** Ruta real del archivo solo si está dentro de la carpeta de adjuntos de correo. */
    private function resolvePath(EmailAttachment $attachment): ?string
    {
        $rel = str_replace('\\', '/', (string) $attachment->path);
        $rel = ltrim($rel, '/');
        if ($rel === '' || str_contains($rel, "\0") || preg_match('#(^|/)\.\.(/|$)#', $rel)
            || ! str_starts_with($rel, EmailAttachment::DIR . '/')) {
            return null;
        }

        $full = $attachment->fullPath();
        $real = $full ? realpath($full) : false;
        if (! $real || ! is_file($real)) {
            return null;
        }

        $roots = array_filter([
            realpath(UploadPath::base() . '/' . EmailAttachment::DIR),
            realpath(public_path(EmailAttachment::DIR)),
        ]);
        foreach ($roots as $root) {
            if (str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    private function safeName(?string $name): string
    {
        $name = trim(str_replace(["\r", "\n", "\0", '/', '\\'], ' ', (string) $name));

        return $name !== '' ? mb_substr($name, 0, 180) : 'adjunto';
    }
}

<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Support\UploadPath;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Archivos recibidos/enviados por WhatsApp QR (imágenes, audios, videos, PDF).
 *
 * Antes se guardaban en storage/app/public y se servían por /storage/… (enlace
 * simbólico de `storage:link`). En Hostinger el auto-deploy borra lo que no está
 * en git dentro del árbol desplegado, así que el enlace (y a veces los archivos)
 * desaparecían y la imagen salía rota. Ahora se guardan en UploadPath (fuera de
 * public_html en producción, igual que las fotos de productos) y se sirven aquí,
 * solo con sesión del panel. Las URL viejas /storage/whatsapp-media/… también
 * llegan aquí cuando el archivo no existe en public/storage.
 */
class WhatsappMediaController extends Controller
{
    public const DIR = 'whatsapp-media';

    public function show(Request $request, string $path): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('leads-inbox') || $user->hasPermission('whatsapp') || $user->hasPermission('sales-funnel')), 403);

        $path = str_replace('\\', '/', $path);
        abort_if($path === '' || str_contains($path, "\0") || preg_match('#(^|/)\.\.(/|$)#', $path), 404);
        $rel = self::DIR . '/' . ltrim($path, '/');

        $file = null;
        foreach ([UploadPath::full($rel), storage_path('app/public/' . $rel)] as $candidate) {
            if (is_file($candidate)) {
                $file = $candidate;
                break;
            }
        }
        abort_unless($file, 404, 'El archivo ya no está disponible en el servidor.');

        $mime = mime_content_type($file) ?: 'application/octet-stream';
        $inline = preg_match('#^(image|audio|video)/|^application/pdf$#', $mime);

        return response()->file($file, [
            'Content-Type'           => $mime,
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition'    => ($inline ? 'inline' : 'attachment') . '; filename="' . basename($file) . '"',
        ]);
    }

    /** URL para mostrar un archivo guardado en whatsapp-media/… (relativo a esa carpeta). */
    public static function urlFor(string $relativeToDir): string
    {
        return route('whatsapp-media.show', ['path' => ltrim($relativeToDir, '/')]);
    }
}

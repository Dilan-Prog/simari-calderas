<?php

namespace App\Http\Controllers;

use App\Support\UploadPath;
use Symfony\Component\HttpFoundation\Response;

/**
 * Publicly serves files stored under UploadPath::base() (products,
 * service-reports, product-documents, uploads). These are public assets —
 * no auth check — this route exists only so the files can live outside
 * public_html (see UploadPath) while still being reachable by URL.
 */
class MediaServeController extends Controller
{
    private const ALLOWED_FOLDERS = ['products', 'service-reports', 'product-documents', 'uploads', 'review-photos'];

    public function show(string $path): Response
    {
        $folder = strtok($path, '/');

        if (!in_array($folder, self::ALLOWED_FOLDERS, true)) {
            abort(404);
        }

        $full = realpath(UploadPath::full($path));

        if (!$full || !is_file($full)) {
            abort(404);
        }

        // UploadPath::full() puede resolver a la ubicación legacy
        // (public_path()) para archivos pre-migración -- ver su docblock --
        // así que ambas bases cuentan como válidas aquí, no solo la actual.
        $base = realpath(UploadPath::base());
        $legacyBase = realpath(public_path());
        $isAllowed = ($base && str_starts_with($full, $base)) || ($legacyBase && str_starts_with($full, $legacyBase));

        if (!$isAllowed) {
            abort(404);
        }

        $headers = ['Cache-Control' => 'public, max-age=31536000, immutable'];
        if (strtolower(pathinfo($full, PATHINFO_EXTENSION)) === 'svg') {
            // Abierto directo en el navegador un SVG es una página: que no pueda ejecutar ni cargar nada.
            $headers += [
                'Content-Type' => 'image/svg+xml',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox",
            ];
        }

        return response()->file($full, $headers);
    }
}

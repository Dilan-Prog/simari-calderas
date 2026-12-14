<?php

namespace App\Support;

/**
 * Carpeta de archivos PRIVADOS (comprobantes, XML/PDF de CFDI…). Nunca bajo UploadPath::base(): la ruta
 * /media/ sirve todo lo que hay ahí. Orden: config('uploads.private_path') → carpeta hermana de
 * uploads.base_path con sufijo «-private» (fuera de public_html, sobrevive al auto-deploy) →
 * storage/app/private (dev local). Los archivos se entregan solo por un controlador con permisos.
 */
class PrivateUploadPath
{
    public static function base(): string
    {
        $p = config('uploads.private_path');
        if ($p) {
            return rtrim($p, '/\\');
        }
        $pub = config('uploads.base_path');
        if ($pub) {
            return rtrim($pub, '/\\') . '-private';
        }

        return storage_path('app/private');
    }

    /** Ruta absoluta de un archivo relativo («finance/receivable/12/abc.pdf»); rechaza «..». */
    public static function path(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            throw new \InvalidArgumentException('Ruta privada inválida.');
        }

        return self::base() . '/' . $relative;
    }
}

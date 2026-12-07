<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAttachment;
use App\Support\UploadPath;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Guarda los adjuntos de correo en la carpeta privada de subidas:
 * UploadPath::full('mail-attachments/Y/m/{messageId}/{nombre-seguro}').
 *
 * Nunca se exponen por URL pública (/media): la descarga la hace un controlador
 * con sesión y permiso leyendo EmailAttachment::fullPath().
 */
class AttachmentStore
{
    /** Tamaño máximo por adjunto (25 MB). Los más grandes se omiten y se registra en el log. */
    public const MAX_BYTES = 25 * 1024 * 1024;

    /**
     * Escribe el contenido y devuelve la ruta relativa (para EmailAttachment::path).
     *
     * @throws RuntimeException si excede el tamaño máximo o no se puede escribir.
     */
    public function put(string $contents, string $filename, int $messageId): string
    {
        $size = strlen($contents);
        if ($size > self::MAX_BYTES) {
            Log::warning('Correo: adjunto omitido por tamaño', ['message_id' => $messageId, 'filename' => $filename, 'bytes' => $size]);
            throw new RuntimeException('Adjunto demasiado grande (' . round($size / 1048576, 1) . ' MB): ' . $filename);
        }

        $this->protectRoot();
        $dir = EmailAttachment::DIR . '/' . now()->format('Y/m') . '/' . $messageId;
        $full = UploadPath::full($dir);
        if (! is_dir($full) && ! @mkdir($full, 0775, true) && ! is_dir($full)) {
            throw new RuntimeException('No se pudo crear la carpeta de adjuntos: ' . $dir);
        }

        $name = self::safeName($filename);
        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $candidate = $name;
        for ($i = 2; file_exists($full . '/' . $candidate); $i++) {
            $candidate = $base . '-' . $i . ($ext !== '' ? '.' . $ext : '');
        }

        if (file_put_contents($full . '/' . $candidate, $contents) === false) {
            throw new RuntimeException('No se pudo guardar el adjunto: ' . $candidate);
        }

        return $dir . '/' . $candidate;
    }

    /** Contenido del adjunto o null si el archivo ya no existe. */
    public function get(EmailAttachment $attachment): ?string
    {
        $path = $attachment->fullPath();
        if (! $path || ! is_file($path)) {
            return null;
        }
        $data = file_get_contents($path);

        return $data === false ? null : $data;
    }

    /** Borra el archivo físico de un adjunto (si existe). */
    public function delete(EmailAttachment $attachment): void
    {
        $path = $attachment->fullPath();
        if ($path && is_file($path)) {
            @unlink($path);
        }
    }

    /** Nombre de archivo seguro: sin rutas, sin caracteres de control ni reservados, máx. 150. */
    public static function safeName(?string $filename): string
    {
        $name = basename(str_replace('\\', '/', (string) $filename));
        $name = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '', $name);
        $name = trim(preg_replace('/\s+/u', ' ', $name), " .");
        $ext = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = Str::slug(Str::ascii($base), '-') ?: 'adjunto';
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        // Extensiones que el servidor podría ejecutar si algún día quedaran en public.
        if (in_array($ext, ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'htaccess', 'cgi', 'pl', 'asp', 'aspx', 'jsp'], true)) {
            $ext .= '.txt';
        }
        $base = mb_substr($base, 0, 140);

        return $base . ($ext !== '' ? '.' . $ext : '');
    }

    /**
     * Defensa extra: si la base de subidas es public/ (dev local o servidor sin
     * UPLOADS_BASE_PATH), los adjuntos quedarían descargables por URL directa.
     * Se deja un .htaccess que niega todo + index.html vacío en la raíz de
     * mail-attachments. (/media ya no sirve esta carpeta: no está en su lista.)
     */
    protected function protectRoot(): void
    {
        $root = UploadPath::full(EmailAttachment::DIR);
        if (! is_dir($root) && ! @mkdir($root, 0775, true) && ! is_dir($root)) {
            return;
        }
        if (! is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "# Adjuntos de correo: privados (se descargan solo desde el panel)\nRequire all denied\nDeny from all\n");
        }
        if (! is_file($root . '/index.html')) {
            @file_put_contents($root . '/index.html', '');
        }
    }
}

<?php

namespace App\Services\Mail;

/**
 * Detecta el rol de una carpeta IMAP (inbox|sent|drafts|trash|spam|archive|custom).
 *
 * Primero usa los atributos SPECIAL-USE del servidor (RFC 6154: \Sent, \Drafts,
 * \Trash, \Junk, \Archive); si no hay, compara el último segmento de la ruta
 * (o la ruta completa) contra los nombres comunes en inglés y español
 * (Hostinger/Dovecot usa "INBOX.Sent", Outlook "Elementos enviados", etc.).
 * El rol "inbox" solo se asigna a INBOX (sin importar mayúsculas).
 */
class FolderRoleDetector
{
    /** Atributo SPECIAL-USE (en minúsculas, sin "\") → rol. */
    private const ATTRIBUTES = [
        'sent'    => 'sent',
        'drafts'  => 'drafts',
        'trash'   => 'trash',
        'junk'    => 'spam',
        'spam'    => 'spam',
        'archive' => 'archive',
        'all'     => 'archive',
    ];

    /** Nombre normalizado (minúsculas, sin acentos) → rol. */
    private const NAMES = [
        'sent' => 'sent', 'sent items' => 'sent', 'sent messages' => 'sent', 'sent mail' => 'sent',
        'enviados' => 'sent', 'elementos enviados' => 'sent', 'correo enviado' => 'sent', 'mensajes enviados' => 'sent',
        'drafts' => 'drafts', 'draft' => 'drafts', 'borradores' => 'drafts', 'borrador' => 'drafts',
        'trash' => 'trash', 'deleted items' => 'trash', 'deleted messages' => 'trash', 'deleted' => 'trash', 'bin' => 'trash',
        'papelera' => 'trash', 'elementos eliminados' => 'trash', 'eliminados' => 'trash',
        'junk' => 'spam', 'spam' => 'spam', 'junk e-mail' => 'spam', 'junk email' => 'spam', 'bulk mail' => 'spam',
        'correo no deseado' => 'spam', 'no deseado' => 'spam',
        'archive' => 'archive', 'archives' => 'archive', 'archivo' => 'archive', 'archivados' => 'archive',
    ];

    public function detect(string $path, array $attributes = []): string
    {
        if (strtoupper(trim($path)) === 'INBOX') {
            return 'inbox';
        }

        foreach ($attributes as $attr) {
            $key = strtolower(ltrim(trim((string) $attr), '\\'));
            if (isset(self::ATTRIBUTES[$key])) {
                return self::ATTRIBUTES[$key];
            }
        }

        $full = $this->normalize($path);
        if (isset(self::NAMES[$full])) {
            return self::NAMES[$full];
        }

        // Último segmento con los delimitadores habituales ("INBOX.Sent", "INBOX/Enviados").
        // Solo se acepta como especial si cuelga directamente de la raíz o de INBOX,
        // para no tratar "Clientes/Archivo" como la carpeta de archivo del buzón.
        $segments = preg_split('/[.\/]/', $path) ?: [$path];
        if (count($segments) === 2 && strtoupper($segments[0]) === 'INBOX') {
            $last = $this->normalize($segments[1]);
            if (isset(self::NAMES[$last])) {
                return self::NAMES[$last];
            }
        }

        return 'custom';
    }

    /** Nombre visible: último segmento de la ruta (para carpetas personalizadas). */
    public static function displayName(string $path, ?string $delimiter = null): string
    {
        $parts = $delimiter !== null && $delimiter !== '' ? explode($delimiter, $path) : preg_split('/[.\/]/', $path);
        $last = trim((string) end($parts));

        return $last !== '' ? $last : $path;
    }

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return preg_replace('/\s+/', ' ', $s);
    }
}

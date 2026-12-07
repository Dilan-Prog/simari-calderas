<?php

namespace App\Http\Controllers\Backend\Mail\Support;

use App\Models\Mail\EmailFolder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ayudas de presentación de Gestión de correos (íconos, fechas, iniciales, tamaños
 * y árbol de carpetas). Sin estado; las usan las vistas de resources/views/admin/emails.
 */
class MailUi
{
    /** Trazos SVG (24x24, stroke) por nombre. */
    private const ICONS = [
        'inbox'    => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'drafts'   => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'sent'     => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'archive'  => '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',
        'spam'     => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>',
        'trash'    => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'custom'   => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>',
        'star'     => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>',
        'unread'   => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'clip'     => '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'tag'      => '<path d="M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5"/>',
        'reply'    => '<path d="M9 14 4 9l5-5"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>',
        'replyall' => '<path d="M7 14 2 9l5-5"/><path d="M12 14 7 9l5-5"/><path d="M22 20v-7a4 4 0 0 0-4-4H7"/>',
        'forward'  => '<path d="m15 14 5-5-5-5"/><path d="M4 20v-7a4 4 0 0 1 4-4h12"/>',
        'print'    => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'move'     => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/><path d="m12 10 3 3-3 3"/><path d="M8 13h7"/>',
        'restore'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'pen'      => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'user'     => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'back'     => '<path d="m15 18-6-6 6-6"/>',
        'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
        'more'     => '<circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/>',
        'eye'      => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'alert'    => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
        'link'     => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'file'     => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6"/>',
        'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
    ];

    public static function icon(string $name, string $class = 'mx-ic'): string
    {
        $paths = self::ICONS[$name] ?? self::ICONS['custom'];

        return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    }

    /** «hoy 10:32» → «10:32», ayer → «Ayer», este año → «5 dic», si no «05/12/2025». */
    public static function shortDate(?CarbonInterface $at): string
    {
        if (! $at) {
            return '';
        }
        $at = Carbon::instance($at)->setTimezone(config('app.timezone'));
        if ($at->isToday()) {
            return $at->format('H:i');
        }
        if ($at->isYesterday()) {
            return 'Ayer';
        }
        if ($at->year === now()->year) {
            return rtrim($at->locale('es')->translatedFormat('j M'), '.');
        }

        return $at->format('d/m/Y');
    }

    /** Fecha completa para el encabezado de un mensaje: «vie 5 dic 2026, 10:32». */
    public static function longDate(?CarbonInterface $at): string
    {
        if (! $at) {
            return '';
        }

        return Carbon::instance($at)->setTimezone(config('app.timezone'))->locale('es')->translatedFormat('D j M Y, H:i');
    }

    public static function initials(?string $name): string
    {
        $name = trim((string) $name);
        if (str_contains($name, '@')) {
            $name = preg_replace('/[._-]+/', ' ', strstr($name, '@', true));
        }
        $parts = array_values(array_filter(preg_split('/\s+/', $name) ?: [], fn ($p) => preg_match('/\pL/u', $p)));
        if (! $parts) {
            return '?';
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    }

    /** Color estable de avatar según el correo/nombre. */
    public static function avatarHue(?string $key): int
    {
        return abs(crc32(strtolower((string) $key))) % 360;
    }

    public static function size(?int $bytes): string
    {
        $bytes = (int) $bytes;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0) . ' KB';
        }

        return $bytes . ' B';
    }

    /** "Nombre <correo>" o solo el correo. */
    public static function address(?array $r): string
    {
        $email = (string) ($r['email'] ?? '');
        $name = trim((string) ($r['name'] ?? ''));

        return $name !== '' && strcasecmp($name, $email) !== 0 ? $name . ' <' . $email . '>' : $email;
    }

    /** Nombre corto para listas: el nombre si existe, si no el correo. */
    public static function who(?string $name, ?string $email): string
    {
        $name = trim((string) $name, " \t\"'");

        return $name !== '' ? $name : (string) $email;
    }

    public static function addressList(?array $list): string
    {
        return collect((array) $list)->filter(fn ($r) => ! empty($r['email']))->map(fn ($r) => self::address($r))->implode(', ');
    }

    /**
     * Carpetas ordenadas como Outlook: las del sistema por rol (Entrada, Borradores, Enviados, Archivo,
     * Spam, Papelera) y luego las personalizadas por ruta, con su nivel de anidación (por el delimitador).
     *
     * @param  Collection<int, EmailFolder>  $folders
     * @return array<int, array{folder:EmailFolder, depth:int, label:string}>
     */
    public static function folderTree(Collection $folders): array
    {
        $system = $folders->filter(fn ($f) => $f->role !== 'custom')
            ->sortBy(fn ($f) => sprintf('%03d-%s', EmailFolder::ROLE_ORDER[$f->role] ?? 100, $f->path))
            // Un rol repetido (dos «Enviados») se muestra con su nombre, no dos veces «Enviados».
            ->values();
        $seenRoles = [];
        $out = [];
        foreach ($system as $f) {
            $dup = isset($seenRoles[$f->role]);
            $seenRoles[$f->role] = true;
            $out[] = ['folder' => $f, 'depth' => 0, 'label' => $dup ? $f->name : $f->displayName()];
        }

        $custom = $folders->filter(fn ($f) => $f->role === 'custom')->sortBy(fn ($f) => mb_strtolower($f->path))->values();
        foreach ($custom as $f) {
            $delim = $f->delimiter ?: '.';
            $segments = array_values(array_filter(explode($delim, (string) $f->path), fn ($s) => $s !== ''));
            // Hostinger anida todo bajo INBOX.: «INBOX.Clientes» es de primer nivel.
            if (count($segments) > 1 && strtoupper($segments[0]) === 'INBOX') {
                array_shift($segments);
            }
            $depth = max(0, count($segments) - 1);
            $label = (string) (end($segments) ?: $f->name);
            $out[] = ['folder' => $f, 'depth' => min($depth, 4), 'label' => $label];
        }

        return $out;
    }
}

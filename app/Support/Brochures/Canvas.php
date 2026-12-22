<?php

namespace App\Support\Brochures;

use App\Support\UploadPath;
use Illuminate\Support\Facades\File;

/**
 * Piezas de dibujo de los folletos: cajas, textos e imágenes con posición absoluta en puntos sobre una hoja carta
 * (612 × 792). El mismo HTML se usa en el visor de la tienda y en el PDF (dompdf), por eso no lleva flex ni grid.
 * Las imágenes se guardan ya preparadas en storage/app/brochures/img y en el HTML van como «brochure-img:archivo»;
 * Brochure cambia esa marca por la ruta pública (visor) o la del disco (PDF).
 */
final class Canvas
{
    public const TOKEN = 'brochure-img:';

    public static function dir(string $sub = ''): string
    {
        $dir = storage_path('app/brochures' . ($sub ? '/' . $sub : ''));
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    public static function box(float $x, float $y, float $w, float $h, string $css, string $in = ''): string
    {
        return "<div style=\"position:absolute;left:{$x}pt;top:{$y}pt;width:{$w}pt;" . ($h ? "height:{$h}pt;" : '') . "$css\">$in</div>";
    }

    public static function text(float $x, float $y, float $w, float $size, string $txt, string $css = ''): string
    {
        return self::box($x, $y, $w, 0, "font-size:{$size}pt;line-height:1.12;$css", $txt);
    }

    public static function money(float $n): string
    {
        return '$' . number_format($n, floor($n) == $n ? 0 : 2);
    }

    /** Imagen dentro de una caja, sin deformarla. $al: l|c|r · $va: t|m|b */
    public static function fit(?string $file, float $x, float $y, float $bw, float $bh, string $al = 'c', string $va = 'm'): string
    {
        $size = $file ? @getimagesize(self::dir('img') . '/' . $file) : false;
        if (!$size) {
            return '';
        }
        $f = min($bw / $size[0], $bh / $size[1]);
        [$w, $h] = [round($size[0] * $f, 2), round($size[1] * $f, 2)];
        $x += $al === 'c' ? ($bw - $w) / 2 : ($al === 'r' ? $bw - $w : 0);
        $y += $va === 'm' ? ($bh - $h) / 2 : ($va === 'b' ? $bh - $h : 0);

        return self::stretch($file, round($x, 2), round($y, 2), $w, $h);
    }

    public static function stretch(?string $file, float $x, float $y, float $w, float $h): string
    {
        return $file ? '<img alt="" src="' . self::TOKEN . $file . "\" style=\"position:absolute;left:{$x}pt;top:{$y}pt;width:{$w}pt;height:{$h}pt\">" : '';
    }

    /** Ruta en disco de una imagen subida (columna o URL /media/…) o de public/. Null si no está aquí. */
    public static function path(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        if (is_file($url)) {
            return $url;
        }
        $rel = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $rel = preg_replace('~^.*?media/~', '', $rel);
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }
        $file = UploadPath::full(rawurldecode($rel));

        return is_file($file) ? $file : (is_file(public_path($rel)) ? public_path($rel) : null);
    }

    /**
     * Prepara una foto: la aplana sobre blanco, le quita barras negras y márgenes blancos y la baja de tamaño.
     * $crop: [x0, y0, x1, y1] en proporción. $gray: la tiñe para que su fondo blanco se funda con el panel gris.
     * $strict: devuelve null si la foto trae fondo negro (así el folleto puede usar otra).
     */
    public static function photo(?string $src, int $max = 620, ?array $crop = null, bool $trim = true, bool $gray = false, bool $strict = false): ?string
    {
        if (!$src || !is_file($src)) {
            return null;
        }
        $name = md5($src . filemtime($src) . filesize($src) . json_encode([$max, $crop, $trim, $gray, 1])) . '.jpg';
        $out = self::dir('img') . '/' . $name;
        if (is_file($out) && !$strict) {
            return $name;
        }
        $c = self::flat($src);
        if (!$c) {
            return null;
        }
        [$w, $h] = [imagesx($c), imagesy($c)];
        $b = $crop ? [(int) ($crop[0] * $w), (int) ($crop[1] * $h), (int) ($crop[2] * $w), (int) ($crop[3] * $h)] : [0, 0, $w, $h];
        if ($trim) {
            $b = self::trimBlack($c, $b);
            if ($strict && self::darkCorners($c, $b)) {
                return null;
            }
            $b = self::trimWhite($c, $b);
        }
        if (is_file($out)) {
            return $name;
        }
        [$cw, $ch] = [max(1, $b[2] - $b[0]), max(1, $b[3] - $b[1])];
        $f = min(1, $max / max($cw, $ch));
        [$nw, $nh] = [max(1, (int) ($cw * $f)), max(1, (int) ($ch * $f))];
        $o = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($o, $c, 0, 0, $b[0], $b[1], $nw, $nh, $cw, $ch);
        if ($gray) {
            for ($y = 0; $y < $nh; $y++) {
                for ($x = 0; $x < $nw; $x++) {
                    $v = imagecolorat($o, $x, $y);
                    imagesetpixel($o, $x, $y, ((int) ((($v >> 16) & 255) * .953) << 16) | ((int) ((($v >> 8) & 255) * .953) << 8) | (int) (($v & 255) * .953));
                }
            }
        }
        self::save(fn ($f2) => imagejpeg($o, $f2, 88), $out);

        return $name;
    }

    /** Foto que llena una caja de $w × $h, recortada al centro ($fy: qué tan abajo queda el recorte). */
    public static function cover(?string $src, float $w, float $h, float $fy = .5): ?string
    {
        if (!$src || !is_file($src)) {
            return null;
        }
        $name = md5('cover' . $src . filemtime($src) . filesize($src) . json_encode([$w, $h, $fy])) . '.jpg';
        $out = self::dir('img') . '/' . $name;
        if (is_file($out)) {
            return $name;
        }
        $s = self::flat($src);
        if (!$s) {
            return null;
        }
        [$iw, $ih] = [imagesx($s), imagesy($s)];
        $f = max($w / $iw, $h / $ih);
        [$cw, $ch] = [max(1, (int) ($w / $f)), max(1, (int) ($h / $f))];
        $z = min(1100 / $w, 1 / $f);
        [$nw, $nh] = [max(1, (int) ($w * $z)), max(1, (int) ($h * $z))];
        $o = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($o, $s, 0, 0, (int) (($iw - $cw) / 2), (int) (($ih - $ch) * $fy), $nw, $nh, $cw, $ch);
        self::save(fn ($f2) => imagejpeg($o, $f2, 86), $out);

        return $name;
    }

    /** PNG con transparencia (logo), solo reducido. */
    public static function logoPng(string $src, int $w): ?string
    {
        if (!is_file($src)) {
            return null;
        }
        $name = md5($src . filemtime($src) . $w) . '.png';
        $out = self::dir('img') . '/' . $name;
        if (!is_file($out)) {
            $s = @imagecreatefromstring((string) file_get_contents($src));
            if (!$s) {
                return null;
            }
            $h = (int) (imagesy($s) * $w / imagesx($s));
            $o = imagecreatetruecolor($w, $h);
            imagealphablending($o, false);
            imagesavealpha($o, true);
            imagecopyresampled($o, $s, 0, 0, 0, 0, $w, $h, imagesx($s), imagesy($s));
            self::save(fn ($f) => imagepng($o, $f), $out);
        }

        return $name;
    }

    /** Recorta el fondo blanco de un producto oscuro para montarlo sobre color. Null si el fondo no es blanco. */
    public static function cutout(?string $src): ?string
    {
        if (!$src || !is_file($src)) {
            return null;
        }
        $name = md5('cut2' . $src . filemtime($src)) . '.png';
        $out = self::dir('img') . '/' . $name;
        if (is_file($out)) {
            return $name;
        }
        $s = self::flat($src);
        if (!$s) {
            return null;
        }
        $f = min(1, 800 / max(imagesx($s), imagesy($s)));
        [$w, $h] = [(int) (imagesx($s) * $f), (int) (imagesy($s) * $f)];
        if ($f < 1) {
            $s = imagescale($s, $w, $h);
        }
        $lum = function ($x, $y) use ($s) {
            $v = imagecolorat($s, $x, $y);

            return (($v >> 16) & 255) * .3 + (($v >> 8) & 255) * .59 + ($v & 255) * .11;
        };
        foreach ([[2, 2], [$w - 3, 2], [2, $h - 3], [$w - 3, $h - 3]] as [$x, $y]) {
            if ($lum($x, $y) < 235) {
                return null;
            }
        }
        $queue = $bg = [];
        for ($i = 0; $i < $w; $i++) {
            array_push($queue, [$i, 0], [$i, $h - 1]);
        }
        for ($i = 0; $i < $h; $i++) {
            array_push($queue, [0, $i], [$w - 1, $i]);
        }
        while ($queue) {
            [$x, $y] = array_pop($queue);
            $k = $y * $w + $x;
            if ($x < 0 || $y < 0 || $x >= $w || $y >= $h || isset($bg[$k]) || $lum($x, $y) < 225) {
                continue;
            }
            $bg[$k] = 1;
            array_push($queue, [$x + 1, $y], [$x - 1, $y], [$x, $y + 1], [$x, $y - 1]);
        }
        // Si casi todo o casi nada era fondo, el recorte no sirve.
        $ratio = count($bg) / ($w * $h);
        if ($ratio < .1 || $ratio > .85) {
            return null;
        }
        $o = imagecreatetruecolor($w, $h);
        imagealphablending($o, false);
        imagesavealpha($o, true);
        [$l, $r, $t, $b] = [$w, 0, $h, 0];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (isset($bg[$y * $w + $x])) {
                    imagesetpixel($o, $x, $y, 127 << 24 | 0xffffff);
                    continue;
                }
                $near = $far = 0;
                for ($j = -2; $j <= 2; $j++) {
                    for ($i = -2; $i <= 2; $i++) {
                        if (isset($bg[($y + $j) * $w + $x + $i])) {
                            $far++;
                            $near += abs($i) < 2 && abs($j) < 2 ? 1 : 0;
                        }
                    }
                }
                $c = imagecolorat($s, $x, $y) & 0xffffff;
                if ($far && $lum($x, $y) > 120) {
                    $c = imagecolorat($s, min($w - 1, max(0, $x + ($x < $w / 2 ? 4 : -4))), min($h - 1, max(0, $y + ($y < $h / 2 ? 4 : -4)))) & 0xffffff;
                }
                imagesetpixel($o, $x, $y, ($near ? min(110, 35 + $near * 11) : ($far ? 12 : 0)) << 24 | $c);
                [$l, $r, $t, $b] = [min($l, $x), max($r, $x), min($t, $y), max($b, $y)];
            }
        }
        $o = imagecrop($o, ['x' => $l, 'y' => $t, 'width' => $r - $l + 1, 'height' => $b - $t + 1]);
        imagesavealpha($o, true);
        self::save(fn ($f2) => imagepng($o, $f2), $out);

        return $name;
    }

    /** @return \GdImage|null */
    private static function flat(string $src)
    {
        $s = @imagecreatefromstring((string) file_get_contents($src));
        if (!$s) {
            return null;
        }
        [$w, $h] = [imagesx($s), imagesy($s)];
        $c = imagecreatetruecolor($w, $h);
        imagefill($c, 0, 0, 0xffffff);
        imagecopy($c, $s, 0, 0, 0, 0, $w, $h);

        return $c;
    }

    private static function dark($im, int $x, int $y): bool
    {
        $v = imagecolorat($im, $x, $y);

        return max(($v >> 16) & 255, ($v >> 8) & 255, $v & 255) < 32;
    }

    private static function trimBlack($im, array $b): array
    {
        $line = function (bool $col, int $at) use ($im, &$b): bool {
            [$from, $to] = $col ? [$b[1], $b[3]] : [$b[0], $b[2]];
            $n = $k = 0;
            for ($i = $from; $i < $to; $i += 3) {
                $n++;
                $k += self::dark($im, $col ? $at : $i, $col ? $i : $at) ? 1 : 0;
            }

            return $n && $k / $n > .97;
        };
        // Solo si el borde de verdad es negro; máximo 45 % por lado.
        [$w, $h] = [$b[2] - $b[0], $b[3] - $b[1]];
        for ($i = 0; $i < $w * .45 && $line(true, $b[0]); $i++) {
            $b[0]++;
        }
        for ($i = 0; $i < $w * .45 && $line(true, $b[2] - 1); $i++) {
            $b[2]--;
        }
        for ($i = 0; $i < $h * .45 && $line(false, $b[1]); $i++) {
            $b[1]++;
        }
        for ($i = 0; $i < $h * .45 && $line(false, $b[3] - 1); $i++) {
            $b[3]--;
        }

        return $b;
    }

    private static function darkCorners($im, array $b): bool
    {
        $n = 0;
        foreach ([[$b[0] + 3, $b[1] + 3], [$b[2] - 4, $b[1] + 3], [$b[0] + 3, $b[3] - 4], [$b[2] - 4, $b[3] - 4]] as [$x, $y]) {
            $n += self::dark($im, max(0, $x), max(0, $y)) ? 1 : 0;
        }

        return $n >= 2;
    }

    private static function trimWhite($im, array $b): array
    {
        [$x0, $y0, $x1, $y1] = $b;
        [$l, $r, $t, $d] = [$x1, $x0, $y1, $y0];
        for ($y = $y0 + 3; $y < $y1 - 3; $y += 2) {
            for ($x = $x0 + 4; $x < $x1 - 4; $x += 2) {
                $v = imagecolorat($im, $x, $y);
                if ((($v >> 16) & 255) < 244 || (($v >> 8) & 255) < 244 || ($v & 255) < 244) {
                    [$l, $r, $t, $d] = [min($l, $x), max($r, $x), min($t, $y), max($d, $y)];
                }
            }
        }

        return $r > $l ? [max($x0, $l - 6), max($y0, $t - 6), min($x1, $r + 8), min($y1, $d + 8)] : $b;
    }

    /** Escribe a un temporal y renombra, para que dos visitas a la vez no lean un archivo a medias. */
    public static function save(callable $write, string $out): void
    {
        $tmp = $out . '.' . uniqid('', true) . '.tmp';
        $write($tmp);
        if (!@rename($tmp, $out)) {
            @unlink($tmp);
        }
    }
}

<?php

namespace App\Services;

use App\Models\ImageHash;
use App\Support\UploadPath;
use Intervention\Image\ImageManager;
use Jenssegers\ImageHash\ImageHash as Hasher;
use Jenssegers\ImageHash\Implementations\DifferenceHash;

/**
 * dHash (difference hash) de 64 bits por archivo, con caché en la tabla
 * image_hashes (clave = image_url) para no re-hashear un archivo sin
 * cambios en cada escaneo. Distancia de Hamming vía tabla de popcount de
 * 16 entradas, no GMP/enteros de 64 bits, para portabilidad.
 */
class ImagePerceptualHashService
{
    protected const POPCOUNT = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];

    public function hash(string $diskPath): ?string
    {
        if (!file_exists($diskPath)) {
            return null;
        }

        try {
            $driver = new ImageManager(['driver' => 'gd']);
            $hasher = new Hasher(new DifferenceHash(), $driver);

            // toHex() usa GMP cuando está disponible y recorta bytes cero a
            // la izquierda, dando strings de largo variable — normalizamos
            // siempre a 16 caracteres para que la columna phash y las
            // comparaciones de Hamming sean consistentes.
            return str_pad($hasher->hash($diskPath)->toHex(), 16, '0', STR_PAD_LEFT);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function hammingDistance(string $hash1, string $hash2): int
    {
        $hash1 = str_pad($hash1, 16, '0', STR_PAD_LEFT);
        $hash2 = str_pad($hash2, 16, '0', STR_PAD_LEFT);

        $distance = 0;

        for ($i = 0; $i < 16; $i++) {
            $xor = hexdec($hash1[$i]) ^ hexdec($hash2[$i]);
            $distance += self::POPCOUNT[$xor];
        }

        return $distance;
    }

    public function isMatch(string $hash1, string $hash2): bool
    {
        return $this->hammingDistance($hash1, $hash2) <= (int) config('gallery.duplicate_hamming_threshold', 10);
    }

    /**
     * Devuelve el hash cacheado si el archivo no cambió (mismo tamaño y
     * mtime), o lo recalcula y actualiza la caché en caso contrario.
     */
    public function getOrRefresh(string $imageUrl, string $diskPath): ?string
    {
        if (!file_exists($diskPath)) {
            return null;
        }

        $size = filesize($diskPath);
        $mtime = filemtime($diskPath);

        $cached = ImageHash::where('image_url', $imageUrl)->first();

        if ($cached && $cached->file_size === $size && $cached->file_mtime === $mtime) {
            return $cached->phash;
        }

        $phash = $this->hash($diskPath);

        if (!$phash) {
            return null;
        }

        ImageHash::updateOrCreate(
            ['image_url' => $imageUrl],
            ['phash' => $phash, 'file_size' => $size, 'file_mtime' => $mtime]
        );

        return $phash;
    }

    /**
     * Hashea un archivo recién guardado en disco y busca en image_hashes una
     * entrada existente dentro de un umbral (deliberadamente más estricto que
     * el del escaneo manual — aquí se fusiona sin revisión humana) cuyo
     * archivo físico todavía exista. Devuelve la image_url existente
     * reutilizable, o null si no hay coincidencia aceptable.
     *
     * El hash solo ve formas en gris: dos logos con el mismo dibujo en otro
     * color, o cualquier PNG transparente contra una imagen lisa, «coinciden».
     * Por eso cada candidata se confirma con looksSame() antes de reutilizarla.
     */
    public function findNearDuplicateUrl(string $diskPath, ?int $threshold = null): ?string
    {
        $phash = $this->hash($diskPath);
        if (!$phash) {
            return null;
        }

        $threshold ??= (int) config('gallery.ingestion_hamming_threshold', 3);

        $checks = 0;

        foreach (ImageHash::select(['image_url', 'phash'])->cursor() as $row) {
            if ($this->hammingDistance($phash, $row->phash) <= $threshold) {
                $candidatePath = UploadPath::full($row->image_url);
                if (!file_exists($candidatePath)) {
                    continue;
                }
                if ($this->looksSame($diskPath, $candidatePath)) {
                    return $row->image_url;
                }
                // Una imagen casi lisa se parece a muchas: se guarda aparte en vez de abrirlas todas.
                if (++$checks >= 25) {
                    return null;
                }
            }
        }

        return null;
    }

    /** ¿Se ven iguales? Compara proporción y color, con la transparencia sobre gris. Ante la duda, no. */
    public function looksSame(string $pathA, string $pathB): bool
    {
        $a = $this->thumbnail($pathA);
        $b = $this->thumbnail($pathB);
        if (!$a || !$b || abs($a['ratio'] - $b['ratio']) > 0.03 * max($a['ratio'], $b['ratio'])) {
            return false;
        }

        $sum = 0;
        foreach ($a['px'] as $i => $v) {
            $d = abs($v - $b['px'][$i]);
            if ($d > 48) {
                return false;
            }
            $sum += $d;
        }

        return $sum / count($a['px']) <= 5;
    }

    /** @return array{ratio: float, px: int[]}|null */
    private function thumbnail(string $path): ?array
    {
        $src = @imagecreatefromstring((string) @file_get_contents($path));
        if (!$src) {
            return null;
        }
        if (!imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }

        $n = 32;
        $dst = imagecreatetruecolor($n, $n);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 128, 128, 128));
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $n, $n, imagesx($src), imagesy($src));

        $px = [];
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $c = imagecolorat($dst, $x, $y);
                array_push($px, ($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF);
            }
        }

        return ['ratio' => imagesx($src) / imagesy($src), 'px' => $px];
    }
}

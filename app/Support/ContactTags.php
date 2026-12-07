<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Tag;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Etiquetas de contacto (leads y clientes) sobre el catálogo compartido `tags` (el mismo de Negocios).
 * Una etiqueta se reutiliza si ya existe otra con el mismo nombre sin importar mayúsculas ni acentos.
 */
class ContactTags
{
    public const MAX_LENGTH = 40;

    /** Colores automáticos para etiquetas nuevas (el usuario puede cambiarlo desde el punto de color). */
    public const PALETTE = ['#2563eb', '#16a34a', '#dc2626', '#d97706', '#7c3aed', '#db2777', '#0891b2', '#65a30d', '#ea580c', '#475569'];

    /** Nombre limpio: sin espacios repetidos ni en los extremos, recortado al máximo permitido. */
    public static function clean(string $name): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, self::MAX_LENGTH);
    }

    /** Clave de comparación: minúsculas y sin acentos («Clínica» == «clinica»). */
    public static function key(string $name): string
    {
        return Str::lower(Str::ascii(self::clean($name)));
    }

    public static function autoColor(string $name): string
    {
        return self::PALETTE[crc32(self::key($name)) % count(self::PALETTE)];
    }

    public static function findByName(string $name): ?Tag
    {
        $key = self::key($name);

        return Tag::orderBy('id')->get(['id', 'name', 'color'])->first(fn (Tag $t) => self::key($t->name) === $key);
    }

    /**
     * Devuelve la etiqueta con ese nombre (ignorando mayúsculas/acentos) o la crea con un color automático.
     *
     * @return array{0: Tag, 1: bool} [etiqueta, se creó]
     */
    public static function findOrCreate(string $name, ?string $color = null): array
    {
        $name = self::clean($name);
        if ($existing = self::findByName($name)) {
            return [$existing, false];
        }

        try {
            return [Tag::create(['name' => $name, 'color' => $color ?: self::autoColor($name)]), true];
        } catch (QueryException $e) {
            // Dos altas simultáneas (o un nombre que la intercalación de la BD ya considera igual).
            if ($existing = self::findByName($name) ?? Tag::where('name', $name)->first()) {
                return [$existing, false];
            }
            throw $e;
        }
    }

    public static function payload(Tag $tag): array
    {
        return ['id' => $tag->id, 'name' => $tag->name, 'color' => $tag->color ?: self::autoColor($tag->name)];
    }

    /** Las etiquetas del lead pasan al cliente al convertirlo o vincularlo (sin quitar las que ya tenía). */
    public static function copyLeadToCustomer(Lead $lead, Customer $customer): void
    {
        $ids = $lead->tags()->pluck('tags.id')->all();
        if ($ids) {
            $customer->tags()->syncWithoutDetaching($ids);
        }
    }
}

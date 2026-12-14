<?php

namespace App\Support;

/**
 * Encabezados de la plantilla de productos (diseño ProductosImportar.dc.html, dic 2026):
 * el orden empieza con «SKU interno» y «SKU de proveedor»; el nombre del producto se llama
 * «Descripción», «Descripción corta» se queda y la descripción completa es «Descripción larga».
 *
 * Los archivos con los encabezados viejos («Nombre», «SKU», «SKU Proveedor», «Descripción» = larga)
 * se siguen importando: normalize() lleva cualquier fila (llaves con Str::slug, como WithHeadingRow)
 * a las llaves de siempre: nombre, sku, sku_proveedor, descripcion_corta, descripcion (larga).
 */
class ProductImportHeaders
{
    /** Llaves (slug) que solo existen en los archivos viejos y marcan «Descripción» como la larga. */
    public const LEGACY_NAME_KEYS = ['nombre', 'nombre_del_producto', 'name', 'producto'];

    /** ¿El archivo trae el nombre en su propia columna (formato viejo)? */
    public static function isLegacy(array $keys): bool
    {
        return (bool) array_intersect(self::LEGACY_NAME_KEYS, $keys);
    }

    /**
     * Fila con llaves slug → llaves de siempre. Idempotente: ya normalizada trae «nombre» y no cambia.
     *
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>
     */
    public static function normalize(array $row): array
    {
        $keys = array_map('strval', array_keys($row));
        if (!self::isLegacy($keys)) {
            if (array_key_exists('descripcion', $row)) {
                $row['nombre'] = $row['descripcion'];
                unset($row['descripcion']);
            }
            if (array_key_exists('descripcion_larga', $row)) {
                $row['descripcion'] = $row['descripcion_larga'];
                unset($row['descripcion_larga']);
            }
            // Con «nombre» presente, otra pasada ya no vuelve a mover las descripciones.
            $row['nombre'] ??= null;
        }
        foreach (['sku_interno' => 'sku', 'sku_de_proveedor' => 'sku_proveedor'] as $from => $to) {
            if (array_key_exists($from, $row)) {
                if (!array_key_exists($to, $row) || $row[$to] === null || $row[$to] === '') {
                    $row[$to] = $row[$from];
                }
                unset($row[$from]);
            }
        }
        return $row;
    }
}

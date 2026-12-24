<?php

namespace App\Imports\Concerns;

use App\Models\MaterialType;
use App\Models\Products;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reglas de validación por fila de la importación de productos, compartidas
 * por la importación clásica (ProductsImport / ProductsUpdateImport, vía
 * Maatwebsite) y por el asistente de 4 pasos de la vista SAP
 * (App\Services\Products\ProductImportWizard). Así las dos validan igual.
 *
 * Quien use el trait debe tener las propiedades $categoriesByParentId y
 * $brandsByName cargadas, y los traits NormalizesProductFields
 * (sanitizePrice, present, resolveCategoryChain).
 */
trait ProductImportRules
{
    /** @var list<string>|null */
    private ?array $stockUnitCodes = null;

    /** Claves del catálogo de unidades (se lee una sola vez por importación). */
    protected function importStockUnits(): array
    {
        return $this->stockUnitCodes ??= \App\Support\SapCatalog::stockUnitCodes();
    }

    protected static function importCurrencies(): array
    {
        return ['MXN', 'USD'];
    }

    /** @var array<string,array{id:int,active:bool,label:string}>|null código/nombre (minúsculas, sin acentos) => tipo */
    private ?array $materialTypeMap = null;

    private ?bool $materialTypesReady = null;

    /** Reglas de una fila que CREA un producto (todas las columnas obligatorias de la plantilla). */
    protected function createRowRules(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'categoria_principal' => ['required', function ($attribute, $value, $fail) {
                if (!isset($this->categoriesByParentId[0][strtolower(trim($value ?? ''))])) {
                    $fail("La categoría principal \"{$value}\" no existe en el sistema (o no es una categoría de nivel 1).");
                }
            }],
            'subcategoria' => 'nullable|string|max:120',
            'categoria_hija' => 'nullable|string|max:120',
            'marca' => ['required', function ($attribute, $value, $fail) {
                if (!isset($this->brandsByName[strtolower(trim($value ?? ''))])) {
                    $fail("La marca \"{$value}\" no existe en el sistema.");
                }
            }],
            'precio' => ['required', function ($attribute, $value, $fail) {
                $clean = $this->sanitizePrice($value);
                if ($clean === null || $clean < 0) {
                    $fail('El precio no es un número válido.');
                }
            }],
            'costo' => ['nullable', function ($attribute, $value, $fail) {
                $clean = $this->sanitizePrice($value);
                if ($value !== null && trim((string) $value) !== '' && ($clean === null || $clean < 0)) {
                    $fail('El costo no es un número válido.');
                }
            }],
            'precio_comparativo' => ['nullable', function ($attribute, $value, $fail) {
                $clean = $this->sanitizePrice($value);
                if ($value !== null && trim((string) $value) !== '' && ($clean === null || $clean < 0)) {
                    $fail('El precio comparativo no es un número válido.');
                }
            }],
            'stock' => 'nullable|integer|min:0',
            'imagen_url' => 'nullable|url|max:2048',
            'costo_envio' => ['nullable', function ($attribute, $value, $fail) {
                $clean = $this->sanitizePrice($value);
                if ($this->present($value) && ($clean === null || $clean < 0)) {
                    $fail('El costo de envío no es un número válido.');
                }
            }],
            'envio_gratis_desde' => ['nullable', function ($attribute, $value, $fail) {
                $clean = $this->sanitizePrice($value);
                if ($this->present($value) && ($clean === null || $clean < 0)) {
                    $fail('"Envío Gratis Desde" no es un número válido.');
                }
            }],
            'punto_reorden' => 'nullable|integer|min:0',
            'tipo_material' => ['nullable', $this->materialTypeRule()],
            'tipo_de_material' => ['nullable', $this->materialTypeRule()],
        ];
    }

    protected function createRowMessages(): array
    {
        return [
            'nombre.required' => 'Falta la Descripción (nombre del producto).',
            'sku.required' => 'Falta el SKU interno del producto.',
            'precio.required' => 'Falta el precio del producto.',
            'precio.numeric' => 'El precio no es un número válido.',
            'categoria_principal.required' => 'Falta la categoría principal.',
            'marca.required' => 'Falta la marca.',
            'stock.integer' => 'La existencia debe ser un número entero (0 o más).',
            'stock.min' => 'La existencia debe ser un número entero (0 o más).',
            'punto_reorden.integer' => 'El punto de reorden debe ser un número entero.',
            'imagen_url.url' => 'La Imagen URL no es una dirección válida.',
        ];
    }

    /** Reglas de una fila que ACTUALIZA un producto existente (celda vacía = no cambiar). */
    protected function updateRowRules(): array
    {
        return [
            'sku' => 'required|string|max:100',
            'categoria_principal' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && !isset($this->categoriesByParentId[0][strtolower(trim($value))])) {
                    $fail("La categoría principal \"{$value}\" no existe en el sistema (o no es una categoría de nivel 1).");
                }
            }],
            'subcategoria' => 'nullable|string|max:120',
            'categoria_hija' => 'nullable|string|max:120',
            'marca' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && !isset($this->brandsByName[strtolower(trim($value))])) {
                    $fail("La marca \"{$value}\" no existe en el sistema.");
                }
            }],
            'precio' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && $this->sanitizePrice($value) === null) {
                    $fail('El precio no es un número válido.');
                }
            }],
            'costo' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && $this->sanitizePrice($value) === null) {
                    $fail('El costo no es un número válido.');
                }
            }],
            'precio_comparativo' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && $this->sanitizePrice($value) === null) {
                    $fail('El precio comparativo no es un número válido.');
                }
            }],
            'stock' => 'nullable|integer|min:0',
            'unidad_stock' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && !in_array(strtolower(trim($value)), array_map('strtolower', $this->importStockUnits()), true)) {
                    $fail("La unidad de stock \"{$value}\" no es válida.");
                }
            }],
            'moneda' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && !in_array(strtoupper(trim($value)), self::importCurrencies(), true)) {
                    $fail("La moneda \"{$value}\" no es válida.");
                }
            }],
            'imagen_url' => 'nullable|url|max:2048',
            'costo_envio' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && $this->sanitizePrice($value) === null) {
                    $fail('El costo de envío no es un número válido.');
                }
            }],
            'envio_gratis_desde' => ['nullable', function ($attribute, $value, $fail) {
                if ($this->present($value) && $this->sanitizePrice($value) === null) {
                    $fail('"Envío Gratis Desde" no es un número válido.');
                }
            }],
            'punto_reorden' => 'nullable|integer|min:0',
            'tipo_material' => ['nullable', $this->materialTypeRule()],
            'tipo_de_material' => ['nullable', $this->materialTypeRule()],
        ];
    }

    protected function updateRowMessages(): array
    {
        return [
            'sku.required' => 'Falta el SKU interno del producto a actualizar.',
            'stock.integer' => 'La existencia debe ser un número entero (0 o más).',
            'stock.min' => 'La existencia debe ser un número entero (0 o más).',
            'punto_reorden.integer' => 'El punto de reorden debe ser un número entero.',
            'imagen_url.url' => 'La Imagen URL no es una dirección válida.',
        ];
    }

    /**
     * Errores de la cadena Categoría Principal > Subcategoría > Categoría Hija
     * de una fila. Con $onlyIfAnyPresent (actualizar), los 3 vacíos = "no
     * cambiar" y no generan error.
     *
     * @return array<string,string> campo => mensaje
     */
    protected function categoryChainRowErrors(array $row, bool $onlyIfAnyPresent): array
    {
        $principal = $row['categoria_principal'] ?? null;
        $sub = $row['subcategoria'] ?? null;
        $child = $row['categoria_hija'] ?? null;

        if ($onlyIfAnyPresent && !$this->present($principal) && !$this->present($sub) && !$this->present($child)) {
            return [];
        }

        [, $errors] = $this->resolveCategoryChain($principal, $sub, $child, $this->categoriesByParentId);

        return $errors;
    }

    /** Regla «Tipo de material»: código (FERT) o nombre (Producto terminado) de un tipo activo del catálogo. */
    protected function materialTypeRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (!$this->present(is_scalar($value) ? (string) $value : null) || !$this->materialTypesReady()) {
                return;
            }
            $type = $this->findMaterialType((string) $value);
            if (!$type) {
                $fail("El tipo de material \"{$value}\" no existe en el catálogo (usa el código, por ejemplo FERT, o el nombre).");
            } elseif (!$type['active']) {
                $fail("El tipo de material \"{$value}\" está inactivo.");
            }
        };
    }

    /** ¿Ya existen la tabla material_types y la columna products.material_type_id? */
    protected function materialTypesReady(): bool
    {
        if ($this->materialTypesReady === null) {
            $this->materialTypesReady = class_exists(MaterialType::class)
                && Schema::hasTable('material_types')
                && Schema::hasColumn('products', 'material_type_id');
        }

        return $this->materialTypesReady;
    }

    /** @return array{id:int,active:bool,label:string}|null */
    protected function findMaterialType(string $value): ?array
    {
        if ($this->materialTypeMap === null) {
            $this->materialTypeMap = [];
            if ($this->materialTypesReady()) {
                foreach (MaterialType::query()->get(['id', 'code', 'name', 'is_active']) as $type) {
                    $entry = ['id' => (int) $type->id, 'active' => (bool) $type->is_active, 'label' => $type->code . ' · ' . $type->name];
                    $this->materialTypeMap[self::materialTypeKey($type->code)] = $entry;
                    $this->materialTypeMap[self::materialTypeKey($type->name)] = $entry;
                }
            }
        }

        // Acepta también "FERT · Producto terminado" (como lo muestra la exportación).
        $value = trim($value);
        $candidates = [$value];
        if (str_contains($value, '·')) {
            $candidates = array_merge($candidates, array_map('trim', explode('·', $value)));
        }
        foreach ($candidates as $candidate) {
            $hit = $this->materialTypeMap[self::materialTypeKey($candidate)] ?? null;
            if ($hit) {
                return $hit;
            }
        }

        return null;
    }

    private static function materialTypeKey(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    /** Valor de la columna «Tipo de material» de la fila (acepta los dos encabezados). */
    protected function materialTypeCell(array $row): ?string
    {
        foreach (['tipo_material', 'tipo_de_material'] as $key) {
            if (array_key_exists($key, $row) && is_scalar($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return null;
    }

    /**
     * Asigna material_type_id desde la fila. Al crear, sin columna o con la
     * celda vacía, usa el tipo predeterminado (FERT); al actualizar, una celda
     * vacía no cambia nada.
     */
    protected function applyMaterialType(Products $product, array $row, bool $isCreate): void
    {
        if (!$this->materialTypesReady()) {
            return;
        }
        $cell = $this->materialTypeCell($row);
        if ($cell !== null) {
            $type = $this->findMaterialType($cell);
            if ($type && $type['active']) {
                $product->material_type_id = $type['id'];
            }

            return;
        }
        if ($isCreate && $product->material_type_id === null) {
            $product->material_type_id = MaterialType::defaultId();
        }
    }
}

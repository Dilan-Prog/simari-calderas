<?php

namespace App\Exports\ProductsV2;

use App\Models\Products;
use App\Services\Products\ProductExportColumns;
use App\Services\Products\ProductFilters;
use App\Support\CategoryPaths;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Exportación con columnas elegidas del panel «Exportar productos» (vista SAP).
 * La hoja se llama «Productos» para que el archivo re-subible lo lea
 * «Importar › Actualizar».
 */
class ProductsColumnsExport implements FromQuery, WithMapping, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithCustomCsvSettings
{
    private ?CategoryPaths $paths = null;

    /**
     * @param  string[]  $columns  ids ya limpios (ProductExportColumns::sanitize)
     * @param  int[]|null  $ids  null = todo el catálogo
     */
    public function __construct(
        private array $columns,
        private ?array $ids = null,
        private bool $withHeadings = true,
        private string $lang = 'es',
        private bool $splitAdditional = false,
        private int $additionalSlots = 3,
        private string $sort = ''
    ) {
    }

    public function title(): string
    {
        return 'Productos';
    }

    public function query()
    {
        $with = ['category.parent.parent', 'brand', 'images', 'suppliers', 'additionalCategories:product_categories.id,product_categories.name'];
        if (Schema::hasColumn('products', 'material_type_id') && method_exists(Products::class, 'materialType')) {
            $with[] = 'materialType';
        }
        $query = Products::with($with)
            ->when($this->ids !== null, fn ($q) => $q->whereIn('products.id', $this->ids));

        return ProductFilters::applySort($query, $this->sort);
    }

    /** Ids finales de columnas (con «Categorías adicionales» partida si se pidió). */
    public function headings(): array
    {
        if (!$this->withHeadings) {
            return [];
        }
        $out = [];
        foreach ($this->columns as $id) {
            if ($id === 'categorias_adicionales' && $this->splitAdditional) {
                for ($i = 1; $i <= $this->additionalSlots; $i++) {
                    $out[] = ($this->lang === 'en' ? 'Additional ' : 'Adicional ') . $i;
                }
                continue;
            }
            $out[] = ProductExportColumns::heading($id, $this->lang);
        }

        return $out;
    }

    /** @param Products $product */
    public function map($product): array
    {
        $this->paths ??= new CategoryPaths();
        $row = [];
        foreach ($this->columns as $id) {
            if ($id === 'categorias_adicionales' && $this->splitAdditional) {
                $list = ProductExportColumns::additionalList($product, $this->paths);
                for ($i = 0; $i < $this->additionalSlots; $i++) {
                    $row[] = $list[$i] ?? '';
                }
                continue;
            }
            $row[] = ProductExportColumns::value($id, $product, $this->paths);
        }

        return $row;
    }

    public function styles(Worksheet $sheet)
    {
        return $this->withHeadings ? [1 => ['font' => ['bold' => true]]] : [];
    }

    public function getCsvSettings(): array
    {
        // UTF-8 con BOM para que Excel abra bien los acentos.
        return ['use_bom' => true, 'delimiter' => ','];
    }
}

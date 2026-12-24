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
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use App\Support\CategoryCascadeDropdownBuilder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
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
class ProductsColumnsExport implements FromQuery, WithMapping, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithCustomCsvSettings, WithEvents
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
        private string $sort = '',
        private bool $dropdowns = false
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
        if (!$this->withHeadings) {
            return [];
        }
        // Columnas obligatorias para CREAR un producto: encabezado naranja con nota (18 dic 2026).
        $out = [1 => ['font' => ['bold' => true]]];
        if ($this->lang === 'es' && !$this->splitAdditional) {
            foreach ($this->columns as $i => $id) {
                if (in_array($id, ProductExportColumns::REQUIRED_CREATE, true)) {
                    $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1) . '1';
                    $out[$cell] = ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F97316']]];
                    $sheet->getComment($cell)->getText()->createTextRun('Obligatorio para crear un producto nuevo. Al actualizar, vacío = no cambia.');
                }
            }
        }

        return $out;
    }

    /** Listas desplegables en el Excel re-subible (18 dic 2026): marcas, proveedores, tipo de material, categorías en cascada y Sí/No. */
    public function registerEvents(): array
    {
        if (!$this->dropdowns || $this->splitAdditional) {
            return [];
        }

        return [AfterSheet::class => function (AfterSheet $event) {
            $this->applyDropdowns($event->sheet->getDelegate());
        }];
    }

    /** Opciones fijas por columna (deben ser las que acepta la importación). */
    public const FIXED_LISTS = [
        'moneda' => ['MXN', 'USD'],
        'disponibilidad' => ['Disponible', 'Agotado', 'Sobre Pedido', 'Descontinuado'],
    ];

    public const YES_NO = ['activo', 'destacado', 'nuevo', 'recomendado', 'publicar_web', 'mostrar_merchant_center', 'precio_incluye_iva', 'acepta_msi'];

    public function applyDropdowns(Worksheet $sheet): void
    {
        $letter = [];
        foreach ($this->columns as $i => $id) {
            $letter[$id] = Coordinate::stringFromColumnIndex($i + 1);
        }
        $count = $this->ids !== null ? count($this->ids) : Products::count();
        $last = max(500, $count + 500);
        $book = $sheet->getParent();

        // Hoja oculta «Listas» para catálogos largos (Excel limita a 255 caracteres las listas escritas en la regla).
        $catalogs = [
            'marca' => \App\Models\Brand::query()->orderBy('name')->pluck('name')->filter()->unique()->values()->all(),
            'proveedor' => \App\Models\Supplier::query()->orderBy('company_name')->pluck('company_name')->filter()->unique()->values()->all(),
            'tipo_material' => Schema::hasTable('material_types')
                ? \App\Models\MaterialType::query()->where('is_active', true)->orderBy('id')->pluck('name')->filter()->values()->all() : [],
        ];
        $lists = null;
        $col = 0;
        $catalogs['unidad_stock'] = \App\Support\SapCatalog::stockUnitCodes(true);
        foreach ($catalogs as $id => $values) {
            if (!isset($letter[$id]) || !$values) {
                continue;
            }
            if ($lists === null) {
                $lists = $book->createSheet();
                $lists->setTitle('Listas');
                $lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            }
            $c = Coordinate::stringFromColumnIndex(++$col);
            $lists->setCellValue($c . '1', ProductExportColumns::heading($id, 'es'));
            foreach ($values as $k => $v) {
                $lists->setCellValueExplicit($c . ($k + 2), (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $this->listRule($sheet, $letter[$id], $last, 'Listas!$' . $c . '$2:$' . $c . '$' . (count($values) + 1), ProductExportColumns::heading($id, 'es'), true);
        }
        foreach (self::FIXED_LISTS as $id => $values) {
            if (isset($letter[$id])) {
                $this->listRule($sheet, $letter[$id], $last, '"' . implode(',', $values) . '"', ProductExportColumns::heading($id, 'es'), false);
            }
        }
        foreach (self::YES_NO as $id) {
            if (isset($letter[$id])) {
                $this->listRule($sheet, $letter[$id], $last, '"Si,No"', ProductExportColumns::heading($id, 'es'), false);
            }
        }
        // Categorías: principal → subcategoría → hija en cascada (la misma regla que la plantilla para crear).
        if (isset($letter['categoria_principal'], $letter['subcategoria'], $letter['categoria_hija'])) {
            CategoryCascadeDropdownBuilder::apply($sheet, $letter['categoria_principal'], $letter['subcategoria'], $letter['categoria_hija'], 2, $last);
        }
        $book->setActiveSheetIndex($book->getIndex($sheet));
        $sheet->freezePane('C2');
        $sheet->setAutoFilter('A1:' . Coordinate::stringFromColumnIndex(count($this->columns)) . '1');
    }

    /** Una sola regla para todo el rango de la columna (no una por celda). */
    private function listRule(Worksheet $sheet, string $c, int $last, string $formula, string $title, bool $catalog): void
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_LIST);
        // Catálogos: aviso (se puede escribir otro y la importación lo revisa); listas fijas: no deja otro valor.
        $dv->setErrorStyle($catalog ? DataValidation::STYLE_WARNING : DataValidation::STYLE_STOP);
        $dv->setAllowBlank(true);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setShowDropDown(false); // PhpSpreadsheet lo invierte al escribir: false = se ve la flechita (ver ExcelDropdown).
        $dv->setPromptTitle($title);
        $dv->setPrompt('Elige de la lista. Vacío = no cambia.');
        $dv->setErrorTitle('Valor no está en la lista');
        $dv->setError($catalog ? 'No está en el catálogo. ¿Seguro? La importación lo revisa.' : 'Elige un valor de la lista.');
        $dv->setFormula1($formula);
        $sheet->setDataValidation("{$c}2:{$c}{$last}", $dv);
        if ($sheet->getStyle("{$c}1")->getFill()->getFillType() !== 'solid') { // las obligatorias ya van en naranja
            $sheet->getStyle("{$c}1")->getFont()->getColor()->setRGB(\App\Support\ExcelDropdown::ACCENT_COLOR);
        }
    }

    public function getCsvSettings(): array
    {
        // UTF-8 con BOM para que Excel abra bien los acentos.
        return ['use_bom' => true, 'delimiter' => ','];
    }
}

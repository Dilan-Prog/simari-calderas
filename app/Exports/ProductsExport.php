<?php

namespace App\Exports;

use App\Models\Products;
use App\Services\Products\ProductFilters;
use App\Support\CategoryCascadeDropdownBuilder;
use App\Support\CategoryPaths;
use App\Support\ExcelDropdown;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * La hoja se llama "Productos" -- el mismo nombre que busca
     * ProductsUpdateImport::sheets(). Antes quedaba "Worksheet" y un archivo
     * exportado (selección / filtrado / todo) no se podía volver a subir por
     * "Actualizar productos" ("Undefined array key Productos").
     */
    public function title(): string
    {
        return 'Productos';
    }

    /**
     * @param  int[]|null  $ids  Solo estos productos; null = todo el catálogo.
     * @param  string  $sort  "Ordenar por" del listado (ProductFilters::SORTS); '' = por id.
     */
    public function __construct(private ?array $ids = null, private string $sort = '')
    {
    }

    /** Rutas completas de categorías (una sola consulta, perezosa). */
    private ?CategoryPaths $categoryPaths = null;

    /**
     * Celda "Categorías Adicionales": rutas completas "Padre > Hijo" unidas
     * con " | " — el mismo formato que leen ProductsImport/ProductsUpdateImport
     * (también aceptan solo el nombre o el slug).
     */
    public static function additionalCategoriesCell(Products $product, CategoryPaths $paths): string
    {
        return $product->additionalCategories
            ->map(fn ($c) => $paths->path((int) $c->id, ' > ') ?: $c->name)
            ->sort(fn ($a, $b) => strnatcasecmp($a, $b))
            ->implode(' | ');
    }

    public function query()
    {
        // Sin filtrar por is_primary: se necesitan TODOS los proveedores del
        // producto para la columna "Proveedor(es)" — el SKU del proveedor
        // principal (columna "SKU Proveedor") se calcula en PHP en map(),
        // filtrando esta misma colección ya cargada, en vez de una segunda
        // consulta con la condición a nivel de query. category.parent.parent
        // se precarga para poder descomponer la categoría real del producto
        // en Principal/Subcategoría/Categoría Hija sin N+1 (Category::levelNames()).
        $query = Products::with(['category.parent.parent', 'brand', 'images', 'suppliers', 'additionalCategories:product_categories.id,product_categories.name'])
            ->when($this->ids !== null, fn ($q) => $q->whereIn('products.id', $this->ids));

        // Mismo orden que el listado (?sort=…); sin orden, por id como siempre.
        return ProductFilters::applySort($query, $this->sort);
    }

    public function headings(): array
    {
        return [
            'SKU interno', 'SKU de proveedor', 'Descripción', 'Modelo', 'Proveedor(es)',
            'Categoría Principal', 'Subcategoría', 'Categoría Hija', 'Marca',
            'Descripción corta', 'Descripción larga', 'Precio', 'Precio Comparativo',
            'Costo', 'Stock', 'Unidad Stock', 'Moneda', 'Disponibilidad',
            'Activo', 'Destacado', 'Nuevo', 'Recomendado', 'Publicar Web', 'Imagen URL',
            'Costo Envío', 'Envío Gratis Desde', 'Punto Reorden', 'Mostrar Merchant Center',
            'Categorías Adicionales',
        ];
    }

    /**
     * @param  Products  $product
     */
    public function map($product): array
    {
        [$categoriaPrincipal, $subcategoria, $categoriaHija] = $product->category?->levelNames() ?? ['', '', ''];

        return [
            $product->sku,
            $product->suppliers->first(fn ($s) => $s->pivot->is_primary)?->pivot->sku,
            $product->name,
            $product->model,
            $product->suppliers->map(fn ($s) => $s->company_name . ($s->pivot->sku ? " (SKU: {$s->pivot->sku})" : ''))->implode(', '),
            $categoriaPrincipal,
            $subcategoria,
            $categoriaHija,
            $product->brand->name ?? '',
            $product->short_description,
            $product->description,
            $product->price,
            $product->compare_price,
            $product->cost,
            $product->stock,
            $product->stock_unit,
            $product->currency,
            match ($product->availability) {
                'out_of_stock' => 'Agotado',
                'on_order' => 'Sobre Pedido',
                'draft' => 'Borrador',
                'discontinued' => 'Descontinuado',
                default => 'Disponible',
            },
            $product->is_active ? 'Si' : 'No',
            $product->is_featured ? 'Si' : 'No',
            $product->is_new ? 'Si' : 'No',
            $product->is_recommended ? 'Si' : 'No',
            $product->publish_on_website ? 'Si' : 'No',
            $product->images->first()?->url ?? '',
            $product->shipping_cost,
            $product->free_shipping_threshold,
            $product->reorder_point,
            $product->show_in_merchant_center ? 'Si' : 'No',
            self::additionalCategoriesCell($product, $this->categoryPaths ??= new CategoryPaths()),
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Precio (L), Precio Comparativo (M) y Costo (N) son montos en
        // pesos — sin este formato se ven como números planos en vez de
        // dinero al abrir el archivo.
        $lastRow = max(2, $sheet->getHighestRow());
        $sheet->getStyle("L2:N{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('"$"#,##0');
        // Costo Envío (Y) / Envío Gratis Desde (Z) — mismos montos en pesos.
        $sheet->getStyle("Y2:Z{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('"$"#,##0');

        // Rango extendido más allá de los datos actuales, para que el
        // archivo siga siendo útil si el admin agrega filas nuevas antes de
        // reimportarlo (flujo de "actualizar en lote" reutilizando este
        // mismo export como plantilla de partida).
        $dropdownLastRow = $lastRow + 500;

        CategoryCascadeDropdownBuilder::apply($sheet, 'F', 'G', 'H', 2, $dropdownLastRow);

        ExcelDropdown::applyListDropdown($sheet, 'P', 2, $dropdownLastRow, \App\Support\SapCatalog::stockUnitCodes(true), 'Unidad de Stock');
        ExcelDropdown::applyListDropdown($sheet, 'Q', 2, $dropdownLastRow, ['MXN', 'USD'], 'Moneda');
        ExcelDropdown::applyListDropdown($sheet, 'R', 2, $dropdownLastRow, ['Disponible', 'Agotado', 'Sobre Pedido', 'Descontinuado'], 'Disponibilidad');
        foreach (['S', 'T', 'U', 'V', 'W'] as $boolColumn) {
            ExcelDropdown::applyListDropdown($sheet, $boolColumn, 2, $dropdownLastRow, ['Si', 'No'], 'Sí / No');
        }
        ExcelDropdown::applyListDropdown($sheet, 'AB', 2, $dropdownLastRow, ['Si', 'No'], 'Sí / No');

        // Estilo base del encabezado aplicado directamente (no vía el array
        // de retorno) para poder pintar el acento naranja de las columnas
        // con dropdown DESPUÉS, sin que se sobreescriba — el array que
        // devuelve styles() lo aplica el framework al final del método, así
        // que cualquier estilo de fila 1 puesto ahí pisaría un acento
        // aplicado antes dentro del cuerpo del método.
        $sheet->getStyle('A1:AC1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ExcelDropdown::HEADER_FILL_COLOR],
            ],
        ]);

        ExcelDropdown::applyDropdownColumnHeaderAccent($sheet, ['F', 'G', 'H', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'AB']);

        return [];
    }
}

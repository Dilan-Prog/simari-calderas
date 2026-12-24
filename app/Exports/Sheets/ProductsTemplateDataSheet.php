<?php

namespace App\Exports\Sheets;

use App\Models\Brand;
use App\Models\Category;
use App\Services\ProductSkuGenerator;
use App\Support\CategoryCascadeDropdownBuilder;
use App\Support\ExcelDropdown;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductsTemplateDataSheet implements FromArray, WithHeadings, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string
    {
        return 'Productos';
    }

    public function headings(): array
    {
        return [
            // Orden del diseño ProductosImportar (dic 2026): SKU interno, SKU de proveedor, Descripción (nombre), Modelo…
            'SKU interno', 'SKU de proveedor', 'Descripción', 'Modelo',
            'Categoría Principal', 'Subcategoría', 'Categoría Hija', 'Marca',
            'Descripción corta', 'Descripción larga', 'Precio', 'Precio Comparativo',
            'Costo', 'Stock', 'Unidad Stock', 'Moneda', 'Disponibilidad',
            'Activo', 'Destacado', 'Nuevo', 'Recomendado', 'Publicar Web', 'Imagen URL',
            'Costo Envío', 'Envío Gratis Desde', 'Punto Reorden', 'Mostrar Merchant Center',
            'Categorías Adicionales',
        ];
    }

    public function array(): array
    {
        $skus = ProductSkuGenerator::nextBatch(3);

        // Categorías/marcas reales tomadas dinámicamente de la BD (nunca
        // hardcodeadas) para que la plantilla nunca referencie algo
        // inexistente. Se prioriza el dominio del negocio si hay coincidencia.
        $categories = $this->pickDomainNames(Category::class, ['caldera', 'solar', 'calentador'], 3);
        $brands = $this->pickDomainNames(Brand::class, ['simari'], 3);

        return [
            [
                $skus[0], 'PROV-CI500', 'Caldera Industrial 500L', 'CI-500',
                $categories[0], '', '', $brands[0],
                'Caldera industrial de alta eficiencia',
                'Caldera de vapor industrial de 500 litros, ideal para procesos productivos continuos.',
                45000, 52000, 32000, 8, 'pieza', 'MXN', 'Disponible',
                'Si', 'Si', 'No', 'Si', 'Si', '',
                1200, 100000, 3, 'Si',
                '',
            ],
            [
                $skus[1], 'PROV-CS200', 'Calentador Solar 200L', 'CS-200',
                $categories[1], '', '', $brands[1],
                'Sistema de calentamiento solar residencial',
                'Calentador solar de tubos evacuados, capacidad 200 litros, incluye kit de instalación.',
                12500, 14000, 8900, 15, 'pieza', 'MXN', 'Disponible',
                'Si', 'No', 'Si', 'No', 'Si', '',
                '', '', 5, 'Si',
                '',
            ],
            [
                $skus[2], '', 'Caldereta a Gas 100L', 'CG-100',
                $categories[2], '', '', $brands[2],
                'Caldereta compacta para uso comercial',
                'Caldereta a gas natural/LP de 100 litros, encendido electrónico, panel digital.',
                9800, '', 6500, 20, 'pieza', 'MXN', 'Sobre Pedido',
                'Si', 'No', 'No', 'No', 'No', '',
                '', '', '', 'Si',
                '',
            ],
        ];
    }

    /**
     * $count nombres de categoría/marca activos, priorizando coincidencias
     * de dominio (ej. "caldera", "solar") y rellenando con las primeras
     * activas si no hay suficientes coincidencias. Nunca devuelve un nombre
     * que no exista realmente en la BD.
     *
     * @param  class-string  $modelClass
     */
    private function pickDomainNames(string $modelClass, array $likeTerms, int $count): array
    {
        $names = [];
        foreach ($likeTerms as $term) {
            $match = $modelClass::where('is_active', true)
                ->where('name', 'like', "%{$term}%")
                ->value('name');
            if ($match && !in_array($match, $names, true)) {
                $names[] = $match;
            }
        }

        if (count($names) < $count) {
            $fallback = $modelClass::where('is_active', true)->pluck('name')->toArray();
            foreach ($fallback as $f) {
                if (count($names) >= $count) {
                    break;
                }
                if (!in_array($f, $names, true)) {
                    $names[] = $f;
                }
            }
        }

        // Si hay menos de $count registros activos en total, repite el
        // último para no dejar celdas vacías en la plantilla.
        while (count($names) < $count && count($names) > 0) {
            $names[] = end($names);
        }

        return $names;
    }

    public function styles(Worksheet $sheet)
    {
        // Precio (K), Precio Comparativo (L) y Costo (M) son montos en
        // pesos: sin este formato, Excel las trata como texto/número plano
        // y no se ven como dinero al llenarlas. Se aplica a un rango amplio
        // (hasta la fila 1000) para cubrir cuánto sea que el usuario
        // extienda la plantilla al capturar su catálogo.
        $sheet->getStyle('K2:M1000')
            ->getNumberFormat()
            ->setFormatCode('"$"#,##0');
        // Costo Envío (X) / Envío Gratis Desde (Y) — mismos montos en pesos.
        $sheet->getStyle('X2:Y1000')
            ->getNumberFormat()
            ->setFormatCode('"$"#,##0');

        // Dropdowns en cascada para Categoría Principal (E) / Subcategoría
        // (F) / Categoría Hija (G) — Subcategoría solo muestra las hijas de
        // la Categoría Principal de esa misma fila, y así sucesivamente.
        CategoryCascadeDropdownBuilder::apply($sheet, 'E', 'F', 'G', 2, 1000);

        // Dropdowns simples (lista fija) para el resto de campos de valor
        // constante, para que el usuario no cometa errores de tipeo.
        ExcelDropdown::applyListDropdown($sheet, 'O', 2, 1000, \App\Support\SapCatalog::stockUnitCodes(true), 'Unidad de Stock');
        ExcelDropdown::applyListDropdown($sheet, 'P', 2, 1000, ['MXN', 'USD'], 'Moneda');
        ExcelDropdown::applyListDropdown($sheet, 'Q', 2, 1000, ['Disponible', 'Agotado', 'Sobre Pedido', 'Descontinuado'], 'Disponibilidad');
        foreach (['R', 'S', 'T', 'U', 'V'] as $boolColumn) {
            ExcelDropdown::applyListDropdown($sheet, $boolColumn, 2, 1000, ['Si', 'No'], 'Sí / No');
        }
        ExcelDropdown::applyListDropdown($sheet, 'AA', 2, 1000, ['Si', 'No'], 'Sí / No');

        // Estilo base del encabezado aplicado directamente (no vía el array
        // de retorno) para poder pintar el acento naranja de las columnas
        // con dropdown DESPUÉS, sin que se sobreescriba — el array que
        // devuelve styles() lo aplica el framework al final del método.
        $sheet->getStyle('A1:AB1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ExcelDropdown::HEADER_FILL_COLOR],
            ],
        ]);

        ExcelDropdown::applyDropdownColumnHeaderAccent($sheet, ['E', 'F', 'G', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'AA']);

        return [];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 16, 'B' => 16, 'C' => 28, 'D' => 12, 'E' => 20, 'F' => 20, 'G' => 20, 'H' => 16,
            'I' => 30, 'J' => 45, 'K' => 12, 'L' => 14, 'M' => 12, 'N' => 10, 'O' => 14,
            'P' => 10, 'Q' => 16, 'R' => 10, 'S' => 12, 'T' => 10, 'U' => 14, 'V' => 14, 'W' => 40,
            'X' => 14, 'Y' => 16, 'Z' => 14, 'AA' => 20, 'AB' => 40,
        ];
    }
}

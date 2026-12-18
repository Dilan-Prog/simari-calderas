<?php

namespace App\Exports\ProductsV2;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Filas con error del asistente de importación: las columnas del archivo
 * original (con las correcciones en línea) más la columna «Error», para
 * corregirlas y volver a subir solo esas filas.
 */
class ImportErrorsExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(private array $headings, private array $rows)
    {
    }

    public function title(): string
    {
        return 'Productos';
    }

    public function headings(): array
    {
        return array_merge(['Fila'], $this->headings, ['Error']);
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}

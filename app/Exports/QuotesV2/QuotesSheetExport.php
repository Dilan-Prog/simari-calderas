<?php

namespace App\Exports\QuotesV2;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Cotizaciones v2 · Vista general → «Exportar» (Excel o CSV con BOM): columnas visibles y filas filtradas o seleccionadas. */
class QuotesSheetExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithCustomCsvSettings
{
    public function __construct(private array $headings, private array $rows)
    {
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return 'Cotizaciones';
    }

    public function getCsvSettings(): array
    {
        return ['use_bom' => true, 'delimiter' => ','];
    }
}

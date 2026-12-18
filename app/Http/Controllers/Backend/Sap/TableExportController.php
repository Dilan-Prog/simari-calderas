<?php

namespace App\Http\Controllers\Backend\Sap;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

/**
 * «Exportar a hoja de cálculo» de las tablas compactas (x-sap.mini-table): recibe las filas que el
 * usuario ya ve en pantalla (mismo orden) y las devuelve en .xlsx. No consulta datos: no amplía lo
 * que el usuario puede ver.
 */
class TableExportController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'payload' => ['required', 'string', 'max:2000000'],
        ]);
        $payload = json_decode($data['payload'], true);
        abort_unless(is_array($payload) && isset($payload['columns'], $payload['rows']) && is_array($payload['columns']) && is_array($payload['rows']), 422);

        $columns = array_map(fn ($c) => Str::limit((string) $c, 120, ''), array_slice($payload['columns'], 0, 60));
        $rows = array_map(fn ($r) => array_map(fn ($c) => Str::limit((string) $c, 2000, ''), array_slice((array) $r, 0, 60)), array_slice($payload['rows'], 0, 20000));
        $name = Str::slug($data['title'] ?? 'tabla') ?: 'tabla';

        $export = new class($columns, $rows) implements FromArray, WithHeadings {
            public function __construct(private array $h, private array $r) {}
            public function array(): array { return $this->r; }
            public function headings(): array { return $this->h; }
        };

        return Excel::download($export, $name . '_' . now()->format('Y-m-d') . '.xlsx');
    }
}

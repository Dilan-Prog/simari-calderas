<?php

namespace App\Http\Controllers\Backend\PaymentsV2;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Pagos v2 — panel «Exportar pagos» (diseño M.exportar): grupos Pago (Folio, Tipo, Contraparte, Fecha, Método,
 * Referencia, Estatus), Importes (Monto, Moneda, T. cambio, Aplicado) y Conciliación (Conciliado): las columnas del
 * CSV clásico. Formatos Excel (.xlsx) y CSV (el diseño pide CSV; Excel lo pidió el usuario). Alcance Todos /
 * Filtrados (filtros de la hoja) / Seleccionados. GET sin parámetros: todos los pagos, todas las columnas, CSV
 * (lo usa la acción «Exportar» de Directorios).
 */
class ExportController extends Controller
{
    public const GROUPS = ['pago' => 'Pago', 'importes' => 'Importes', 'conciliacion' => 'Conciliación'];

    public const COLUMNS = [
        'folio' => ['label' => 'Folio', 'group' => 'pago'],
        'tipo' => ['label' => 'Tipo', 'group' => 'pago'],
        'contraparte' => ['label' => 'Contraparte', 'group' => 'pago'],
        'fecha' => ['label' => 'Fecha', 'group' => 'pago'],
        'metodo' => ['label' => 'Método', 'group' => 'pago'],
        'referencia' => ['label' => 'Referencia', 'group' => 'pago'],
        'estatus' => ['label' => 'Estatus', 'group' => 'pago'],
        'monto' => ['label' => 'Monto', 'group' => 'importes'],
        'moneda' => ['label' => 'Moneda', 'group' => 'importes'],
        'tipo_cambio' => ['label' => 'T. cambio', 'group' => 'importes'],
        'aplicado' => ['label' => 'Aplicado', 'group' => 'importes'],
        'conciliado' => ['label' => 'Conciliado', 'group' => 'conciliacion'],
    ];

    private const SCOPES = ['todos' => 'all', 'filtrados' => 'filtered', 'seleccionados' => 'selected', 'all' => 'all', 'filtered' => 'filtered', 'selected' => 'selected'];

    public function columns(Request $request): JsonResponse
    {
        $f = ListController::filtersFrom($this->filters($request));

        return response()->json([
            'groups' => collect(self::GROUPS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
            'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label'], 'group' => $c['group'], 'design' => true, 'default' => true])->values(),
            'formats' => [
                ['id' => 'xlsx', 'label' => 'Excel', 'ext' => '.xlsx', 'help' => 'Libro de Excel'],
                ['id' => 'csv', 'label' => 'CSV', 'ext' => '.csv', 'help' => 'Texto separado por comas (UTF-8)'],
            ],
            'filename' => $this->defaultName(),
            'counts' => [
                'all' => Payment::count(),
                'filtered' => ListController::hasFilters($f) ? ListController::filtered($f, false)->count() : null,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'scope' => 'nullable|in:' . implode(',', array_keys(self::SCOPES)),
            'format' => 'nullable|in:csv,xlsx',
            'columns' => 'nullable|array',
            'columns.*' => 'string|max:60',
            'ids' => 'nullable',
            'filename' => 'nullable|string|max:120',
        ], ['format.in' => 'Formato no disponible: usa Excel o CSV.']);

        $wanted = $data['columns'] ?? array_keys(self::COLUMNS);
        $columns = array_values(array_filter(array_keys(self::COLUMNS), fn ($id) => in_array($id, $wanted, true)));
        if (! $columns) {
            return response()->json(['message' => 'Elige al menos una columna.', 'errors' => ['columns' => ['Elige al menos una columna.']]], 422);
        }

        $scope = self::SCOPES[$data['scope'] ?? 'todos'];
        if ($scope === 'selected') {
            $ids = $this->parseIds($data['ids'] ?? null);
            if (! $ids) {
                return response()->json(['message' => 'No hay pagos seleccionados.', 'errors' => ['ids' => ['No hay pagos seleccionados.']]], 422);
            }
            $query = ListController::filtered([])->whereIn('payments.id', $ids);
        } elseif ($scope === 'filtered') {
            $query = ListController::filtered(ListController::filtersFrom($this->filters($request)));
        } else {
            $query = ListController::filtered([]);
        }
        ListController::sort($query, '', 'asc');
        $rows = $query->limit(ListController::MAX_ROWS * 4)->get()
            ->map(fn (Payment $p) => $this->line($p, $columns))->all();

        $format = $data['format'] ?? 'csv';
        $headings = array_map(fn ($id) => self::COLUMNS[$id]['label'], $columns);
        $name = $this->filename($data['filename'] ?? '') . '.' . $format;

        $export = new class($headings, $rows) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithCustomCsvSettings {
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
                return 'Pagos';
            }

            public function getCsvSettings(): array
            {
                return ['use_bom' => true, 'delimiter' => ','];
            }
        };

        return Excel::download($export, $name, $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }

    private function line(Payment $p, array $columns): array
    {
        $values = [
            'folio' => $p->number,
            'tipo' => $p->directionLabel(),
            'contraparte' => $p->partyName(),
            'fecha' => $p->payment_date?->format('Y-m-d'),
            'metodo' => $p->paymentMethod?->name,
            'referencia' => $p->reference,
            'estatus' => Payment::statusLabel((string) $p->status),
            'monto' => number_format((float) $p->amount, 2, '.', ''),
            'moneda' => $p->currency,
            'tipo_cambio' => number_format((float) $p->exchange_rate, 4, '.', ''),
            'aplicado' => number_format((float) $p->applied_amount, 2, '.', ''),
            'conciliado' => $p->reconciled_at?->format('Y-m-d H:i'),
        ];

        return array_map(fn ($id) => $values[$id] ?? null, $columns);
    }

    /** Filtros de la hoja: filters[...] (objeto) o JSON en texto. */
    private function filters(Request $request): array
    {
        $f = $request->input('filters', []);
        if (is_string($f)) {
            $decoded = json_decode($f, true);
            if (is_array($decoded)) {
                $f = $decoded;
            } else {
                parse_str($f, $parsed);
                $f = $parsed;
            }
        }

        return is_array($f) ? $f : [];
    }

    /** @return int[] */
    private function parseIds($raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        return array_values(array_unique(array_filter(array_map('intval', (array) $raw), fn ($i) => $i > 0)));
    }

    private function defaultName(): string
    {
        return 'pagos_' . now()->format('Y-m-d');
    }

    private function filename(string $name): string
    {
        $name = Str::slug(preg_replace('/\.(xlsx|csv)$/i', '', trim($name)), '_');

        return $name !== '' ? $name : $this->defaultName();
    }
}

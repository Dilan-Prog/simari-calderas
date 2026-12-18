<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\Payable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cuentas por pagar v2 — «Exportar» (diseño M.exportar): solo CSV, grupos Documento (Folio, Proveedor,
 * Emisión, Vencimiento, Días crédito, Estatus) e Importes (Moneda, T. cambio, Total, Pagado, Saldo), las mismas
 * columnas que el CSV clásico. Alcance Todas / Filtradas (filtros de la hoja) / Seleccionadas.
 * GET (contrato de rutas de la fase 0): scope, columns[], ids, filters[...], filename. Sin parámetros
 * exporta todas las cuentas con todas las columnas (lo usa la acción «Exportar» del menú de Directorios).
 */
class ExportController extends Controller
{
    public const GROUPS = ['documento' => 'Documento', 'importes' => 'Importes'];

    public const COLUMNS = [
        'folio' => ['label' => 'Folio', 'group' => 'documento'],
        'proveedor' => ['label' => 'Proveedor', 'group' => 'documento'],
        'emision' => ['label' => 'Emisión', 'group' => 'documento'],
        'vencimiento' => ['label' => 'Vencimiento', 'group' => 'documento'],
        'dias_credito' => ['label' => 'Días crédito', 'group' => 'documento'],
        'estatus' => ['label' => 'Estatus', 'group' => 'documento'],
        'moneda' => ['label' => 'Moneda', 'group' => 'importes'],
        'tipo_cambio' => ['label' => 'T. cambio', 'group' => 'importes'],
        'total' => ['label' => 'Total', 'group' => 'importes'],
        'pagado' => ['label' => 'Pagado', 'group' => 'importes'],
        'saldo' => ['label' => 'Saldo', 'group' => 'importes'],
    ];

    private const SCOPES = ['todos' => 'all', 'filtrados' => 'filtered', 'seleccionados' => 'selected', 'all' => 'all', 'filtered' => 'filtered', 'selected' => 'selected'];

    public function columns(Request $request): JsonResponse
    {
        $f = ListController::filtersFrom($this->filters($request));

        return response()->json([
            'groups' => collect(self::GROUPS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
            'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label'], 'group' => $c['group'], 'design' => true, 'default' => true])->values(),
            'formats' => [['id' => 'csv', 'label' => 'CSV', 'ext' => '.csv', 'help' => 'Texto separado por comas (UTF-8)']],
            'filename' => $this->defaultName(),
            'counts' => [
                'all' => Payable::count(),
                'filtered' => ListController::hasFilters($f) ? ListController::filtered($f, false)->count() : null,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'scope' => 'nullable|in:' . implode(',', array_keys(self::SCOPES)),
            'format' => 'nullable|in:csv',
            'columns' => 'nullable|array',
            'columns.*' => 'string|max:60',
            'ids' => 'nullable',
            'filename' => 'nullable|string|max:120',
        ], ['format.in' => 'Formato no disponible: usa CSV.']);

        $wanted = $data['columns'] ?? array_keys(self::COLUMNS);
        $columns = array_values(array_filter(array_keys(self::COLUMNS), fn ($id) => in_array($id, $wanted, true)));
        if (! $columns) {
            return response()->json(['message' => 'Elige al menos una columna.', 'errors' => ['columns' => ['Elige al menos una columna.']]], 422);
        }

        $scope = self::SCOPES[$data['scope'] ?? 'todos'];
        if ($scope === 'selected') {
            $ids = $this->parseIds($data['ids'] ?? null);
            if (! $ids) {
                return response()->json(['message' => 'No hay cuentas por pagar seleccionadas.', 'errors' => ['ids' => ['No hay cuentas por pagar seleccionadas.']]], 422);
            }
            $query = ListController::filtered([])->whereIn('payables.id', $ids);
        } elseif ($scope === 'filtered') {
            $query = ListController::filtered(ListController::filtersFrom($this->filters($request)));
        } else {
            $query = ListController::filtered([]);
        }
        ListController::sort($query, '', 'asc');
        $docs = $query->limit(ListController::MAX_ROWS * 4)->get();

        $headings = array_map(fn ($id) => self::COLUMNS[$id]['label'], $columns);
        $name = $this->filename($data['filename'] ?? '') . '.csv';

        return new StreamedResponse(function () use ($docs, $columns, $headings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);
            foreach ($docs as $p) {
                fputcsv($out, $this->line(ListController::row($p), $columns));
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    private function line(array $r, array $columns): array
    {
        $values = [
            'folio' => $r['number'],
            'proveedor' => $r['supplier'],
            'emision' => $r['issue_date'],
            'vencimiento' => $r['due_date'],
            'dias_credito' => $r['credit_days'],
            'estatus' => $r['status_label'],
            'moneda' => $r['currency'],
            'tipo_cambio' => number_format($r['exchange_rate'], 4, '.', ''),
            'total' => number_format($r['total'], 2, '.', ''),
            'pagado' => number_format($r['paid_amount'], 2, '.', ''),
            'saldo' => number_format($r['balance'], 2, '.', ''),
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
        return 'cuentas_por_pagar_' . now()->format('Y-m-d');
    }

    private function filename(string $name): string
    {
        $name = Str::slug(preg_replace('/\.csv$/i', '', trim($name)), '_');

        return $name !== '' ? $name : $this->defaultName();
    }
}

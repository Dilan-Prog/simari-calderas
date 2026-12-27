<?php

namespace App\Http\Controllers\Backend\StoreOrdersV2;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Órdenes v2 — Exportar (M.exportar del diseño): CSV ordenes-AAAA-MM-DD.csv con alcance Todos / Filtrados /
 * Seleccionados y las mismas columnas que el listado clásico. No es re-subible.
 */
class ExportController extends Controller
{
    /** id => [encabezado, campo de la fila]. */
    public const COLUMNS = [
        'folio' => ['Folio', 'folio'],
        'cliente' => ['Cliente', 'client'],
        'email' => ['Email', 'email'],
        'tipo' => ['Tipo', 'acct_label'],
        'total' => ['Total', 'total'],
        'pago' => ['Método de pago', 'pay'],
        'estatus' => ['Estatus', 'status_label'],
        'fecha' => ['Fecha', 'date'],
    ];

    public static function catalog(): array
    {
        return [
            'note' => 'Exporta las órdenes con los filtros actuales (búsqueda, estatus, fechas y tipo de cliente).',
            'groups' => [['id' => 'orden', 'label' => 'Orden', 'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => ['id' => $id, 'label' => $c[0]])->values()->all()]],
        ];
    }

    public function export(Request $request): StreamedResponse
    {
        $scope = (string) $request->input('scope', 'todos');
        $cols = array_values(array_filter((array) $request->input('columns', []), fn ($c) => is_string($c) && isset(self::COLUMNS[$c]))) ?: array_keys(self::COLUMNS);
        $rows = OrderCatalog::filteredRows($scope === 'filtrados' ? $request : new Request());
        if ($scope === 'seleccionados') {
            $rows = $rows->whereIn('id', array_map('intval', explode(',', (string) $request->input('ids', ''))))->values();
        }

        return response()->streamDownload(function () use ($rows, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => self::COLUMNS[$c][0], $cols));
            foreach ($rows as $r) {
                fputcsv($out, array_map(fn ($c) => $c === 'total' ? number_format($r['total'], 2, '.', '') : self::safe($r[self::COLUMNS[$c][1]] ?? ''), $cols));
            }
            fclose($out);
        }, 'ordenes-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Nombre y correo los escribe el comprador: que Excel no los lea como fórmula. */
    private static function safe($v): string
    {
        $v = $v === '—' ? '' : (string) $v;

        return $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v;
    }
}

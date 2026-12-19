<?php

namespace App\Http\Controllers\Backend\ShipmentsV2;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Envíos v2 — Exportar (M.exportar del diseño): CSV con alcance Todos / Filtrados (búsqueda, estatus, paquetería y
 * tipo) / Seleccionados y columnas por grupo («Envío»: Orden, Cliente, Transportista, Guía, Estatus · «Paquete y
 * fechas»: Bultos, Costo, Fecha de envío, ETA). No es re-subible (no hay importación).
 */
class ExportController extends Controller
{
    /** id => [encabezado, grupo, campo de la fila]. */
    public const COLUMNS = [
        'orden' => ['Orden', 'envio', 'number'],
        'tipo' => ['Tipo', 'envio', 'kind_label'],
        'cliente' => ['Cliente', 'envio', 'dest'],
        'correo' => ['Correo', 'envio', 'email'],
        'transportista' => ['Transportista', 'envio', 'carrier_label'],
        'guia' => ['Guía', 'envio', 'guia'],
        'estatus' => ['Estatus', 'envio', 'status_label'],
        'bultos' => ['Bultos', 'paquete', 'bultos'],
        'peso' => ['Peso (kg)', 'paquete', 'peso'],
        'costo' => ['Costo', 'paquete', 'costo'],
        'fecha_envio' => ['Fecha de envío', 'paquete', 'sent'],
        'eta' => ['ETA', 'paquete', 'eta'],
    ];

    public static function catalog(): array
    {
        $groups = ['envio' => 'Envío', 'paquete' => 'Paquete y fechas'];
        $out = [];
        foreach ($groups as $g => $label) {
            $cols = [];
            foreach (self::COLUMNS as $id => [$h, $grp]) {
                if ($grp === $g) {
                    $cols[] = ['id' => $id, 'label' => $h];
                }
            }
            $out[] = ['id' => $g, 'label' => $label, 'columns' => $cols];
        }

        return [
            'note' => 'Exporta el listado con los filtros activos (búsqueda, paquetería, tipo tienda/B2B y estatus).',
            'groups' => $out,
        ];
    }

    public function export(Request $request): StreamedResponse
    {
        $scope = (string) $request->input('scope', 'todos');
        $cols = array_values(array_filter((array) $request->input('columns', []), fn ($c) => isset(self::COLUMNS[$c])));
        if (! $cols) {
            $cols = array_keys(self::COLUMNS);
        }

        $rows = $scope === 'todos'
            ? ListController::filteredRows(new Request())
            : ListController::filteredRows($request);
        if ($scope === 'seleccionados') {
            $ids = array_map('intval', array_filter(explode(',', (string) $request->input('ids', ''))));
            $rows = $rows->whereIn('id', $ids)->values();
        }

        $file = 'envios-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => self::COLUMNS[$c][0], $cols));
            foreach ($rows as $r) {
                fputcsv($out, array_map(function ($c) use ($r) {
                    $v = $r[self::COLUMNS[$c][2]] ?? '';
                    if ($c === 'costo') {
                        return number_format((float) $v, 2, '.', '');
                    }

                    return $v === '—' ? '' : $v;
                }, $cols));
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

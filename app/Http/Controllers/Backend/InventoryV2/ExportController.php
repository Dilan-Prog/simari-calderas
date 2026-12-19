<?php

namespace App\Http\Controllers\Backend\InventoryV2;

use App\Http\Controllers\Controller;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Inventario v2 — panel «Exportar» (diseño M.exportar): exporta MOVIMIENTOS con los grupos del diseño
 * Movimiento (Fecha, Inventario, Tipo, Cantidad, Notas), Producto (SKU, Producto) y Referencia (Tipo de referencia,
 * Folio del documento, Registró). Formatos Excel (.xlsx) y CSV. Alcance Todos / Filtrados (filtros de la hoja:
 * Producto, Inventario, Tipo, Tipo de referencia, Fecha) / Seleccionados (movimientos de las filas marcadas).
 * Mismo patrón que Pagos v2 (PaymentsV2\ExportController).
 */
class ExportController extends Controller
{
    public const GROUPS = ['movimiento' => 'Movimiento', 'producto' => 'Producto', 'referencia' => 'Referencia'];

    public const COLUMNS = [
        'fecha' => ['label' => 'Fecha', 'group' => 'movimiento'],
        'inventario' => ['label' => 'Inventario', 'group' => 'movimiento'],
        'tipo' => ['label' => 'Tipo', 'group' => 'movimiento'],
        'cantidad' => ['label' => 'Cantidad', 'group' => 'movimiento'],
        'notas' => ['label' => 'Notas', 'group' => 'movimiento'],
        'sku' => ['label' => 'SKU', 'group' => 'producto'],
        'producto' => ['label' => 'Producto', 'group' => 'producto'],
        'tipo_referencia' => ['label' => 'Tipo de referencia', 'group' => 'referencia'],
        'folio' => ['label' => 'Folio del documento', 'group' => 'referencia'],
        'registro' => ['label' => 'Registró', 'group' => 'referencia'],
    ];

    public const MAX_ROWS = 20000;

    private const SCOPES = ['todos' => 'all', 'filtrados' => 'filtered', 'seleccionados' => 'selected', 'all' => 'all', 'filtered' => 'filtered', 'selected' => 'selected'];

    public function columns(Request $request): JsonResponse
    {
        $f = $this->filters($request);

        return response()->json([
            'groups' => collect(self::GROUPS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
            'columns' => collect(self::COLUMNS)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label'], 'group' => $c['group'], 'design' => true, 'default' => true])->values(),
            'formats' => [
                ['id' => 'xlsx', 'label' => 'Excel', 'ext' => '.xlsx', 'help' => 'Libro de Excel'],
                ['id' => 'csv', 'label' => 'CSV', 'ext' => '.csv', 'help' => 'Texto separado por comas (UTF-8)'],
            ],
            'filename' => $this->defaultName(),
            'counts' => [
                'all' => DB::table('inventory_movements')->count(),
                'filtered' => $this->hasFilters($f) ? $this->query($f)->count() : null,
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
                return response()->json(['message' => 'No hay filas seleccionadas.', 'errors' => ['ids' => ['No hay filas seleccionadas.']]], 422);
            }
            $query = $this->query(['ids' => $ids]);
        } elseif ($scope === 'filtered') {
            $query = $this->query($this->filters($request));
        } else {
            $query = $this->query([]);
        }

        $rows = $query->orderByDesc('m.created_at')->orderByDesc('m.id')->limit(self::MAX_ROWS)->get()
            ->unique('id')->map(fn ($m) => $this->line($m, $columns))->values()->all();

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
                return 'Movimientos';
            }

            public function getCsvSettings(): array
            {
                return ['use_bom' => true, 'delimiter' => ','];
            }
        };

        return Excel::download($export, $name, $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }

    /** Movimientos con producto, almacén y quién registró. Filtros q, wh, type, ref, per; ids = filas de stock. */
    private function query(array $f)
    {
        $q = DB::table('inventory_movements as m')
            ->join('products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('inventory_logs as l', 'l.inventory_movement_id', '=', 'm.id')
            ->leftJoin('users as u', 'u.id', '=', 'l.performed_by_user_id')
            ->select('m.*', 'p.name as product', 'p.sku', 'w.name as warehouse', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as user_name"));

        if (! empty($f['ids'])) {
            $pairs = DB::table('warehouse_product_stock')->whereIn('id', $f['ids'])->get(['warehouse_id', 'product_id']);
            $q->where(function ($w) use ($pairs) {
                foreach ($pairs as $p) {
                    $w->orWhere(fn ($x) => $x->where('m.warehouse_id', $p->warehouse_id)->where('m.product_id', $p->product_id));
                }
                if ($pairs->isEmpty()) {
                    $w->whereRaw('1 = 0');
                }
            });
        }
        if (($t = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like));
        }
        if (! empty($f['wh'])) {
            $q->where('m.warehouse_id', (int) $f['wh']);
        }
        $type = isset(InventoryCatalog::TYPES[$f['type'] ?? '']) ? $f['type'] : null;
        $ref = isset(InventoryCatalog::REFS[$f['ref'] ?? '']) ? $f['ref'] : null;
        InventoryCatalog::applyMovementFilters($q, 'm', $type, $ref, InventoryCatalog::periodStart($f['per'] ?? null));

        return $q;
    }

    private function line(object $m, array $columns): array
    {
        $signed = InventoryCatalog::signed((string) $m->movement_type, (int) $m->quantity);
        $ref = in_array('folio', $columns, true) ? InventoryCatalog::reference($m->reference_type, $m->reference_id) : ['folio' => ''];
        $values = [
            'fecha' => $m->created_at ? SapDate::dt($m->created_at) : '',
            'inventario' => InventoryCatalog::code((int) $m->warehouse_id) . ($m->warehouse ? ' · ' . $m->warehouse : ''),
            'tipo' => InventoryCatalog::TYPES[$m->movement_type][0] ?? (string) $m->movement_type,
            'cantidad' => $signed,
            'notas' => (string) ($m->notes ?? ''),
            'sku' => (string) ($m->sku ?? ''),
            'producto' => (string) $m->product,
            'tipo_referencia' => InventoryCatalog::refLabel($m->reference_type),
            'folio' => $ref['folio'],
            'registro' => (string) ($m->user_name ?? ''),
        ];

        return array_map(fn ($id) => $values[$id] ?? null, $columns);
    }

    private function hasFilters(array $f): bool
    {
        foreach (ListController::QKEYS as $k) {
            if (isset($f[$k]) && $f[$k] !== '' && $f[$k] !== null) {
                return true;
            }
        }

        return false;
    }

    /** Filtros de la hoja: filters[...] (objeto) o JSON / query string en texto. */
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

        return is_array($f) ? array_intersect_key($f, array_flip(ListController::QKEYS)) : [];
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
        return 'movimientos_inventario_' . now()->format('Y-m-d');
    }

    private function filename(string $name): string
    {
        $name = Str::slug(preg_replace('/\.(xlsx|csv)$/i', '', trim($name)), '_');

        return $name !== '' ? $name : $this->defaultName();
    }
}

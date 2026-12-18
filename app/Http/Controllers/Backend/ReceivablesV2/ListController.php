<?php

namespace App\Http\Controllers\Backend\ReceivablesV2;

use App\Http\Controllers\Controller;
use App\Services\Finance\ReceivableV2Data;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Cuentas por Cobrar — vista SAP (v2): hoja ALV de solo lectura (sin edición en celda), con indicadores,
 * filtros (chips), variantes, Σ de Total / Pagado / Saldo y filas vencidas en rojo claro.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'receivables-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    public const PER_PAGE_MAX = 5000;

    public function __construct(private ReceivableV2Data $data)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();

        return view('admin.receivables-v2.index', [
            'kpis' => $this->data->kpis(),
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->data->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => false,
                'canCreate' => $u->hasPermission('receivables', 'create'),
                'canPay' => $u->hasPermission('receivables', 'edit'),
                'canDelete' => $u->hasPermission('receivables', 'delete'),
                'filters' => $this->data->filterDefs(),
                'variants' => $this->data->variants(),
                'urls' => [
                    'data' => route('admin.receivables-v2.data'),
                    'export' => route('admin.receivables-v2.export'),
                    'layouts' => route('admin.receivables-v2.layouts.index'),
                    'show' => ReceivableV2Data::fichaUrl('__ID__'),
                    'create' => route('admin.receivables-v2.create'),
                    'deps' => route('admin.receivables-v2.delete.dependencies'),
                    'destroy' => route('admin.receivables-v2.destroy', '__ID__'),
                    'statement' => route('admin.receivables.statement', '__ID__'),
                    'aging' => route('admin.receivables.aging'),
                    'classic' => route('admin.receivables.index'),
                ],
                'initialQuery' => array_filter($request->only(['q', 'customer', 'st', 'open', 'cur', 'due', 'age']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = $this->data->query($request);
        $totals = $this->data->totals($q);
        $total = $totals['count'];
        $this->data->applySort($q, $request);
        $per = $this->perPage($request);
        $last = max(1, (int) ceil($total / max(1, $per)));
        $page = min(max(1, (int) $request->input('page', 1)), $last);

        return response()->json([
            'rows' => $q->skip(($page - 1) * $per)->take($per)->get()->map(fn ($r) => $this->data->row($r))->all(),
            'total' => $total, 'page' => $page, 'per_page' => $per, 'last_page' => $last, 'totals' => $totals,
        ]);
    }

    public function export(Request $request)
    {
        $defs = collect($this->data->columns())->keyBy('key');
        $cols = array_values(array_filter((array) $request->input('cols', []), fn ($k) => is_string($k) && $defs->has($k)));
        $cols = $cols ?: $defs->filter(fn ($c) => $c['visible'])->keys()->all();
        $q = $this->data->query($request);
        if ($ids = array_filter(array_map('intval', (array) $request->input('ids', [])))) {
            $q->whereIn('id', $ids);
        }
        $this->data->applySort($q, $request);
        $rows = $q->limit(20000)->get()->map(function ($r) use ($cols) {
            $x = $this->data->row($r);

            return array_map(fn ($k) => $k === 'status' ? $x['status_label'] : $x[$k], $cols);
        })->all();
        $head = array_map(fn ($k) => $defs[$k]['title'], $cols);
        $export = new class($head, $rows) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize {
            public function __construct(private array $h, private array $r)
            {
            }

            public function array(): array
            {
                return $this->r;
            }

            public function headings(): array
            {
                return $this->h;
            }

            public function title(): string
            {
                return 'Cuentas por cobrar';
            }
        };

        return Excel::download($export, 'cuentas_por_cobrar_' . now()->format('Y-m-d') . '.xlsx');
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return self::PER_PAGE_MAX;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, self::PER_PAGE_MAX) : self::PER_PAGE_DEFAULT;
    }
}

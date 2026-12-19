<?php

namespace App\Http\Controllers\Backend\StockCountsV2;

use App\Http\Controllers\Backend\WarehouseTransfersV2\ListController as TransfersList;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Products;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockCountService;
use App\Support\SapDate;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Conteos físicos v2 · Ficha (Crear / Ver). Diseño Logistica-stock-counts.dc.html: no hay Editar del encabezado (el
 * conteo se «edita» capturando cantidades). Crear, captura por línea, cerrar y generar ajustes pasan por
 * StockCountService (create, saveLine, close, applyAdjustments, report): la misma lógica de stock que la pantalla
 * clásica. Propuesta del diseño implementada: «Motivo del ajuste» obligatorio si hay diferencias; se copia a las notas
 * de los movimientos de ajuste y del conteo.
 */
class FichaController extends Controller
{
    public function __construct(private StockCountService $service)
    {
    }

    public function create()
    {
        $c = new StockCount(['status' => 'abierto']);

        return view('admin.stock-counts-v2.ficha', [
            'c' => $c, 'mode' => 'crear', 'lines' => collect(), 'report' => null, 'movements' => collect(), 'history' => [],
            'warehouses' => TransfersList::warehouseOptions(true),
            'categories' => Category::orderBy('name')->get(['id', 'name'])->map(fn ($x) => ['value' => (string) $x->id, 'label' => $x->name])->all(),
            'row' => null,
        ]);
    }

    public function show(int $count)
    {
        $c = StockCount::with(['warehouse', 'createdBy'])->findOrFail($count);
        $lines = $c->lines()->with('product:id,name,sku,cost')->get()->sortBy(fn ($l) => mb_strtolower($l->product->name ?? ''))->values();
        $movements = InventoryMovement::with('product:id,sku,name')->where('reference_type', StockCount::class)->where('reference_id', $c->id)->orderBy('id')->get();
        $row = ListController::row(ListController::filtered([])->whereKey($c->id)->firstOrFail());

        return view('admin.stock-counts-v2.ficha', [
            'c' => $c, 'mode' => 'ver', 'lines' => $lines, 'report' => $this->service->report($c), 'movements' => $movements,
            'history' => $this->history($c), 'warehouses' => [], 'categories' => [], 'row' => $row,
        ]);
    }

    /** Crear (M.validate): almacén, alcance (todo / categoría / productos) y notas. */
    public function store(Request $request): JsonResponse
    {
        $e = [];
        $wh = (int) $request->input('warehouse_id');
        if (! $wh || ! Warehouse::whereKey($wh)->exists()) {
            $e['warehouse_id'] = 'Selecciona el almacén a contar.';
        }
        $mode = (string) $request->input('mode', 'all');
        if (! in_array($mode, ['all', 'category', 'products'], true)) {
            $e['mode'] = 'Elige qué productos contar.';
        }
        $cat = (int) $request->input('category_id');
        if ($mode === 'category' && (! $cat || ! Category::whereKey($cat)->exists())) {
            $e['category_id'] = 'Elegiste contar una categoría: selecciona cuál.';
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('product_ids', [])))));
        if ($mode === 'products' && (! $ids || Products::whereIn('id', $ids)->count() !== count($ids))) {
            $e['product_ids'] = 'Agrega al menos un producto a contar.';
        }
        $notes = trim((string) $request->input('notes', ''));
        if (mb_strlen($notes) > 1000) {
            $e['notes'] = 'Las notas admiten hasta 1000 caracteres.';
        }
        if ($e) {
            return $this->errors($e);
        }

        try {
            $count = $this->service->create($wh, $mode, $ids, $mode === 'category' ? $cat : null, $notes !== '' ? $notes : null, auth()->id());
        } catch (DomainException $ex) {
            return $this->errors(['mode' => $ex->getMessage()]);
        }
        $n = $count->lines()->count();
        session()->flash('success', "Conteo {$count->number} creado con {$n} " . ($n === 1 ? 'producto' : 'productos') . ' a contar.');

        return response()->json(['ok' => true, 'id' => $count->id, 'message' => "Conteo {$count->number} creado.", 'redirect' => ListController::fichaUrl($count->id) . '?tab=captura']);
    }

    /** Captura de una línea (PATCH JSON): contado vacío = pendiente. */
    public function saveLine(Request $request, int $count, int $line): JsonResponse
    {
        $c = StockCount::findOrFail($count);
        $l = StockCountLine::where('count_id', $c->id)->whereKey($line)->firstOrFail();
        $raw = trim((string) $request->input('counted_quantity', ''));
        if ($raw !== '' && ! ctype_digit($raw)) {
            return response()->json(['message' => 'La cantidad contada debe ser un entero mayor o igual a cero.'], 422);
        }
        try {
            $l = $this->service->saveLine($c, $l->id, $raw === '' ? null : (int) $raw);
        } catch (DomainException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        }
        $cost = (float) (Products::whereKey($l->product_id)->value('cost') ?? 0);
        $agg = StockCountLine::where('count_id', $c->id)->selectRaw('COUNT(*) AS total, SUM(counted_quantity IS NOT NULL) AS done, SUM(counted_quantity IS NOT NULL AND difference <> 0) AS diffs')->first();

        return response()->json([
            'ok' => true,
            'difference' => $l->difference,
            'value' => $l->difference === null ? 0 : round($l->difference * $cost, 2),
            'counted' => (int) $agg->done,
            'total' => (int) $agg->total,
            'diffs' => (int) $agg->diffs,
            'status' => $c->fresh()->status,
        ]);
    }

    public function close(int $count): JsonResponse
    {
        $c = StockCount::findOrFail($count);
        try {
            $this->service->close($c, auth()->id());
        } catch (DomainException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        }

        return $this->done("Conteo {$c->number} cerrado: revisa las diferencias y genera los ajustes.");
    }

    /** Generar ajustes: motivo obligatorio si hay diferencias (propuesta del diseño); el stock lo mueve el servicio. */
    public function adjust(Request $request, int $count): JsonResponse
    {
        $c = StockCount::findOrFail($count);
        $diffs = $c->lines()->whereNotNull('counted_quantity')->where('difference', '!=', 0)->count();
        $note = trim((string) $request->input('adj_note', ''));
        if ($c->status === 'cerrado' && $diffs > 0 && $note === '') {
            return $this->errors(['adj_note' => 'Hay ' . $diffs . ' ' . ($diffs === 1 ? 'diferencia' : 'diferencias') . ': escribe el motivo antes de generar los ajustes.']);
        }
        if (mb_strlen($note) > 500) {
            return $this->errors(['adj_note' => 'El motivo admite hasta 500 caracteres.']);
        }
        try {
            DB::transaction(function () use ($c, $note) {
                $wasClosed = $c->fresh()->status === 'cerrado';
                $this->service->applyAdjustments($c);
                if ($wasClosed && $note !== '') {
                    InventoryMovement::where('reference_type', StockCount::class)->where('reference_id', $c->id)->get()
                        ->each(fn ($m) => $m->update(['notes' => mb_substr(trim(($m->notes ?? '') . ' · Motivo: ' . $note), 0, 1000)]));
                    $c->refresh()->update(['notes' => trim(($c->notes ? $c->notes . "\n" : '') . 'Motivo del ajuste: ' . $note)]);
                }
            });
        } catch (DomainException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        }

        return $this->done("Ajustes del conteo {$c->number} generados: " . $diffs . ' ' . ($diffs === 1 ? 'movimiento' : 'movimientos') . ' de ajuste en el inventario.');
    }

    /** Exportar diferencias (CSV) de uno o varios conteos: ?ids=1,2. Mismas columnas que la exportación clásica. */
    public function export(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('ids', '')))));
        $counts = StockCount::with('warehouse')->whereIn('id', $ids)->orderBy('id')->get();
        abort_if($counts->isEmpty(), 404);
        $name = $counts->count() === 1 ? $counts->first()->number . '-diferencias.csv' : 'conteos-diferencias-' . now()->format('Ymd-Hi') . '.csv';

        return response()->streamDownload(function () use ($counts) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($counts as $i => $c) {
                $report = $this->service->report($c);
                if ($i) {
                    fputcsv($out, []);
                }
                fputcsv($out, ['Conteo', $c->number, 'Almacén', $c->warehouse?->name, 'Estatus', ListController::STATUSES[$c->status][0] ?? $c->status]);
                fputcsv($out, ['SKU', 'Producto', 'Sistema', 'Contado', 'Diferencia', 'Costo unitario', 'Valor diferencia']);
                foreach ($report['rows'] as $r) {
                    $l = $r['line'];
                    fputcsv($out, [$l->product->sku, $l->product->name, $l->system_quantity, $l->counted_quantity, $l->difference,
                        number_format($r['cost'], 2, '.', ''), number_format($r['value'], 2, '.', '')]);
                }
                fputcsv($out, ['', 'Total faltantes', '', '', '', '', number_format($report['total_negative'], 2, '.', '')]);
                fputcsv($out, ['', 'Total sobrantes', '', '', '', '', number_format($report['total_positive'], 2, '.', '')]);
                fputcsv($out, ['', 'Neto', '', '', '', '', number_format($report['total_net'], 2, '.', '')]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Lupa F4 de productos (Crear, alcance «Productos seleccionados»): búsqueda en el servidor. */
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
        $wh = (int) $request->input('warehouse_id');
        $products = Products::where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('sku', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('sku')->limit(200)->get(['id', 'sku', 'name']);
        $bal = $wh ? \App\Models\WarehouseProductStock::where('warehouse_id', $wh)->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id') : collect();

        return response()->json([
            'columns' => [['key' => 'sku', 'label' => 'SKU'], ['key' => 'name', 'label' => 'Producto'], ['key' => 'balance', 'label' => 'Saldo en el almacén', 'right' => true]],
            'rows' => $products->map(fn ($p) => ['id' => (string) $p->id, 'label' => trim($p->sku . ' · ' . $p->name, ' ·'), 'sku' => (string) $p->sku, 'name' => (string) $p->name, 'balance' => (int) ($bal[$p->id] ?? 0)])->values(),
            'serverSearch' => true,
        ]);
    }

    private function done(string $msg): JsonResponse
    {
        session()->flash('success', $msg);

        return response()->json(['ok' => true, 'message' => $msg]);
    }

    private function errors(array $e): JsonResponse
    {
        return response()->json([
            'message' => 'Revisa el conteo: ' . count($e) . ' ' . (count($e) === 1 ? 'campo con error' : 'campos con error'),
            'errors' => array_map(fn ($m) => [$m], $e),
        ], 422);
    }

    /** Historial «Desde Auditoría»: creación, cierre y ajustes. Más reciente primero. */
    private function history(StockCount $c): array
    {
        $name = fn ($u) => TransfersList::userName($u);
        $adjLog = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', 'stock_count')->where('entity_id', $c->id)
            ->where('action', 'updated')->orderByDesc('id')->get()->first(fn ($l) => is_array($l->new_value) && ($l->new_value['status'] ?? null) === 'ajustado');
        $items = [];
        if ($c->adjusted_at) {
            $items[] = [$c->adjusted_at, $adjLog ? $name($adjLog->performedBy) : '—', 'Generó los ajustes de inventario'];
        }
        if ($c->closed_at) {
            $items[] = [$c->closed_at, $name($c->closed_by_user_id ? User::find($c->closed_by_user_id) : null), 'Cerró el conteo'];
        }
        $items[] = [$c->started_at ?? $c->created_at, $name($c->createdBy), 'Creó el conteo'];

        return array_map(fn ($i) => ['when' => SapDate::dt($i[0]), 'who' => $i[1], 'what' => $i[2]], array_values(array_filter($items, fn ($i) => $i[0])));
    }
}

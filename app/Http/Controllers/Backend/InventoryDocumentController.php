<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\InventoryMovement;
use App\Models\Products;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Models\WarehouseTransfer;
use App\Services\InventoryService;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documento de inventario — Logística › Gestión de materiales › Inventarios.
 * Porte del diseño aprobado (16 dic 2026): Logistica-inventory.dc.html, pantallas
 * Vista general, Crear, Editar y Eliminar.
 *   General              acceso estilo SAP MI01 (fechas, centro, almacén y especificaciones).
 *   Agregar Inventario   hoja de posiciones (SKU con lupa o escrito, lote, cantidad; SKU nuevo = alta de producto).
 *   Kárdex               buscador de SKU: entradas, salidas, traspasos, ajustes, reservas y asignados con saldo por almacén.
 *   Conciliar inventario los mal contados (contado ≠ teórico) en hoja de reconteo; «Contabilizar diferencias» genera ajustes.
 */
class InventoryDocumentController extends Controller
{
    public function __construct(private InventoryService $inventory)
    {
    }

    // ------------------------------------------------------------
    // Vista general
    // ------------------------------------------------------------

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $st = (string) $request->query('estado', '');

        $docs = InventoryDocument::with('warehouse')->withCount('items')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%{$q}%")->orWhere('inv_reference', 'like', "%{$q}%")))
            ->when(isset(InventoryDocument::STATUSES[$st]), fn ($w) => $w->where('status', $st))
            ->orderByDesc('doc_date')->orderByDesc('id')
            ->limit(500)->get();

        // Posiciones con diferencia por documento (contado o reconteo ≠ teórico).
        $diffs = InventoryDocumentItem::whereIn('document_id', $docs->pluck('id'))
            ->whereRaw('COALESCE(recount_qty, counted_qty) IS NOT NULL AND COALESCE(recount_qty, counted_qty) <> book_qty')
            ->selectRaw('document_id, COUNT(*) AS n')->groupBy('document_id')->pluck('n', 'document_id');

        return view('admin.inventory.documents.index', compact('docs', 'diffs', 'q', 'st'));
    }

    // ------------------------------------------------------------
    // Crear / Editar
    // ------------------------------------------------------------

    public function create(Request $request)
    {
        $doc = new InventoryDocument([
            'doc_date' => now(), 'plan_date' => now(), 'center' => '1000', 'batches' => true,
            'warehouse_id' => Warehouse::orderBy('id')->value('id'), 'status' => 'por_contar',
        ]);

        return $this->form($request, $doc, 'crear');
    }

    public function edit(Request $request, InventoryDocument $document)
    {
        return $this->form($request, $document->load('items'), 'editar');
    }

    private function form(Request $request, InventoryDocument $doc, string $mode)
    {
        // Kárdex: ?kx=SKU (por omisión, el SKU de la primera posición).
        $kxSku = trim((string) $request->query('kx', $doc->exists ? (string) optional($doc->items->firstWhere('product_id', '!=', null))->sku : ''));
        $kardex = $this->kardexData($kxSku);

        $warehouses = Warehouse::orderBy('id')->get();
        $products = Products::query()->select('id', 'sku', 'name')->whereNotNull('sku')->where('sku', '<>', '')->orderBy('sku')->get();

        // Stock por producto × almacén: teórico de Conciliar inventario (en cliente, sin ir al servidor por fila).
        $stocks = WarehouseProductStock::query()->selectRaw('product_id, warehouse_id, SUM(quantity) AS q')
            ->groupBy('product_id', 'warehouse_id')->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [(string) $r->warehouse_id => (int) $r->q]));

        $items = $doc->exists ? $doc->items->map(fn (InventoryDocumentItem $i) => [
            'product_id' => $i->product_id, 'sku' => $i->sku, 'description' => $i->description, 'lot' => $i->lot,
            'counted_qty' => $i->counted_qty, 'recount_qty' => $i->recount_qty, 'book_qty' => $i->book_qty, 'is_new' => $i->is_new_product,
        ])->values() : collect();

        $old = json_decode((string) old('items_json', ''), true);
        if (is_array($old)) $items = collect($old);

        return view('admin.inventory.documents.document', [
            'doc' => $doc,
            'mode' => $mode,
            'warehouses' => $warehouses,
            'kardex' => $kardex,
            'config' => [
                'mode' => $mode,
                'id' => $doc->id,
                'posted' => $doc->isPosted(),
                'blockPosting' => (bool) $doc->block_posting,
                'items' => $items,
                'products' => $products->map(fn ($p) => ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name])->values(),
                'stocks' => $stocks,
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
                'urls' => [
                    'index' => route('admin.inventory.docs.index'),
                    'kardex' => route('admin.inventory.docs.kardex'),
                    'whStore' => route('admin.inventory.warehouses.store'),
                    'whUpdate' => route('admin.inventory.warehouses.update', '__ID__'),
                    'post' => $doc->exists ? route('admin.inventory.docs.post', $doc) : null,
                    'destroy' => $doc->exists ? route('admin.inventory.docs.destroy', $doc) : null,
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $doc = new InventoryDocument();
        $doc->number = InventoryDocument::nextNumber();
        $doc->created_by_user_id = auth()->id();

        $this->save($request, $doc);

        return redirect()->route('admin.inventory.docs.edit', $doc)
            ->with('success', 'Documento de inventario ' . $doc->number . ' creado');
    }

    public function update(Request $request, InventoryDocument $document)
    {
        if ($document->isPosted()) {
            return back()->with('error', 'El documento ' . $document->number . ' ya está contabilizado: no se puede modificar.');
        }

        $this->save($request, $document);

        return redirect()->route('admin.inventory.docs.edit', $document)
            ->with('success', 'Documento de inventario ' . $document->number . ' guardado');
    }

    private function save(Request $request, InventoryDocument $doc): void
    {
        // Fechas: el campo SAP manda aaaa-mm-dd; también se acepta DD/MM/AAAA.
        $request->merge([
            'doc_date' => SapDate::parse($request->input('doc_date')) ?? $request->input('doc_date'),
            'plan_date' => SapDate::parse($request->input('plan_date')) ?? $request->input('plan_date'),
        ]);

        $v = $request->validate([
            'doc_date' => 'required|date_format:Y-m-d',
            'plan_date' => 'required|date_format:Y-m-d',
            'center' => 'required|in:' . implode(',', array_keys(InventoryDocument::CENTERS)),
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'special_stock' => 'nullable|in:' . implode(',', array_keys(InventoryDocument::SPECIAL_STOCK)),
            'inv_reference' => 'nullable|string|max:60',
            'group_code' => 'nullable|in:' . implode(',', array_keys(InventoryDocument::GROUPS)),
            'notes' => 'nullable|string|max:1000',
            'items_json' => 'nullable|string',
        ], [
            'doc_date.required' => 'Fecha documento: usa el formato DD/MM/AAAA.',
            'doc_date.date_format' => 'Fecha documento: usa el formato DD/MM/AAAA.',
            'plan_date.required' => 'Fecha planificada de recuento: usa el formato DD/MM/AAAA.',
            'plan_date.date_format' => 'Fecha planificada de recuento: usa el formato DD/MM/AAAA.',
            'center.*' => 'Elige el centro.',
            'warehouse_id.*' => 'Elige el almacén.',
        ]);

        $rows = $this->cleanItems((string) $request->input('items_json', ''));

        DB::transaction(function () use ($request, $doc, $v, $rows) {
            $doc->fill([
                'doc_date' => $v['doc_date'],
                'plan_date' => $v['plan_date'],
                'center' => $v['center'],
                'warehouse_id' => (int) $v['warehouse_id'],
                'special_stock' => $v['special_stock'] ?? null,
                'block_posting' => $request->boolean('block_posting'),
                'freeze_book' => $request->boolean('freeze_book'),
                'batches' => $request->boolean('batches'),
                'inv_reference' => $v['inv_reference'] ?? null,
                'group_code' => $v['group_code'] ?? null,
                'notes' => $v['notes'] ?? null,
            ]);
            $doc->status = collect($rows)->contains(fn ($r) => $r['counted_qty'] !== null) ? 'contado' : 'por_contar';
            $doc->save();

            // Teórico: stock del sistema en el almacén del documento al guardar (con «Fijar valores» se conserva el primero).
            $prev = $doc->items()->get()->keyBy(fn ($i) => $i->product_id . '|' . $i->lot);
            $book = WarehouseProductStock::where('warehouse_id', $doc->warehouse_id)
                ->whereIn('product_id', collect($rows)->pluck('product_id')->filter())
                ->selectRaw('product_id, SUM(quantity) AS q')->groupBy('product_id')->pluck('q', 'product_id');

            $doc->items()->delete();
            foreach ($rows as $i => $r) {
                $kept = $doc->freeze_book ? $prev->get($r['product_id'] . '|' . $r['lot']) : null;
                $doc->items()->create($r + [
                    'position' => $i + 1,
                    'book_qty' => $kept ? $kept->book_qty : ($r['product_id'] ? (int) ($book[$r['product_id']] ?? 0) : 0),
                ]);
            }
        });
    }

    /** Posiciones del JSON de la hoja: solo filas con SKU; el SKU del catálogo manda sobre el texto escrito. */
    private function cleanItems(string $json): array
    {
        $in = json_decode($json, true);
        if (! is_array($in)) return [];

        $bySku = Products::whereIn('sku', collect($in)->pluck('sku')->filter()->map(fn ($s) => trim((string) $s)))
            ->get(['id', 'sku', 'name'])->keyBy(fn ($p) => mb_strtoupper($p->sku));

        $out = [];
        foreach ($in as $r) {
            $sku = mb_strtoupper(trim((string) ($r['sku'] ?? '')));
            if ($sku === '') continue;
            $p = $bySku->get($sku);
            $int = fn ($x) => ($x === null || $x === '' || ! is_numeric($x)) ? null : max(0, (int) $x);
            $out[] = [
                'product_id' => $p?->id,
                'sku' => $p ? $p->sku : mb_substr($sku, 0, 120),
                'description' => $p ? $p->name : mb_substr(trim((string) ($r['description'] ?? '')), 0, 255),
                'lot' => mb_substr(trim((string) ($r['lot'] ?? '')), 0, 60) ?: null,
                'counted_qty' => $int($r['counted_qty'] ?? null),
                'recount_qty' => $int($r['recount_qty'] ?? null),
                'is_new_product' => ! $p,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------
    // Eliminar y Contabilizar
    // ------------------------------------------------------------

    public function destroy(Request $request, InventoryDocument $document)
    {
        if ($document->isPosted()) {
            $msg = 'El documento ' . $document->number . ' ya está contabilizado: no se elimina, se anula con un ajuste contrario.';

            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $msg], 422) : back()->with('error', $msg);
        }

        $num = $document->number;
        $document->delete();
        $msg = 'Documento de inventario ' . $num . ' eliminado';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg, 'redirect' => route('admin.inventory.docs.index')])
            : redirect()->route('admin.inventory.docs.index')->with('success', $msg);
    }

    /** Contabilizar diferencias: un ajuste por posición del catálogo con diferencia; los SKU nuevos quedan pendientes. */
    public function post(InventoryDocument $document)
    {
        if ($document->isPosted()) {
            return back()->with('error', 'El documento ' . $document->number . ' ya estaba contabilizado.');
        }
        if ($document->block_posting) {
            return back()->with('error', 'El documento tiene «Bloqueo de contabilización»: quítalo en General para contabilizar.');
        }

        $items = $document->items()->get();
        $n = 0;
        DB::transaction(function () use ($document, $items, &$n) {
            foreach ($items as $it) {
                $d = $it->difference();
                if (! $it->product_id || ! $d) continue;
                $this->inventory->applyMovement(
                    (int) $document->warehouse_id, (int) $it->product_id, 'ajuste', $d,
                    InventoryDocument::class, (int) $document->id,
                    'Documento de inventario ' . $document->number . ' · conciliación' . ($it->lot ? ' · lote ' . $it->lot : '')
                );
                $n++;
            }
            $document->status = 'contabilizado';
            $document->posted_at = now();
            $document->posted_by_user_id = auth()->id();
            $document->save();
        });

        $nuevos = $items->where('is_new_product', true)->count();
        $msg = 'Documento ' . $document->number . ' contabilizado: ' . $n . ' ajuste' . ($n === 1 ? '' : 's') . ' de inventario'
            . ($nuevos ? ' · ' . $nuevos . ' SKU nuevo' . ($nuevos === 1 ? '' : 's') . ' pendiente' . ($nuevos === 1 ? '' : 's') . ' de alta en Productos' : '');

        return redirect()->route('admin.inventory.docs.edit', $document)->with('success', $msg);
    }

    // ------------------------------------------------------------
    // Kárdex por SKU
    // ------------------------------------------------------------

    public function kardex(Request $request): JsonResponse
    {
        return response()->json($this->kardexData((string) $request->query('sku', '')));
    }

    /** Movimientos del SKU para el Kárdex (pantalla y JSON). */
    private function kardexData(string $sku): array
    {
        $sku = trim($sku);
        $p = $sku === '' ? null : Products::where('sku', $sku)->first(['id', 'sku', 'name']);
        if (! $p) {
            return ['found' => false, 'sku' => $sku, 'name' => null, 'rows' => []];
        }

        $whs = Warehouse::orderBy('id')->get()->keyBy('id');
        $label = fn ($wid) => optional($whs->get((int) $wid))->code ?? '—';

        // Movimientos (últimos 300, en orden cronológico) con el tipo del diseño.
        $moves = InventoryMovement::where('product_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->limit(300)->get()->reverse();
        $events = [];
        foreach ($moves as $m) {
            $q = (int) $m->quantity;
            $delta = match ($m->movement_type) { 'entrada' => abs($q), 'salida' => -abs($q), default => $q };
            $isTr = $m->reference_type === WarehouseTransfer::class;
            $type = $isTr ? ($delta >= 0 ? 'trasE' : 'trasS') : $m->movement_type;
            $ref = $m->reference_type ? class_basename($m->reference_type) . ($m->reference_id ? ' #' . $m->reference_id : '') : '—';
            if ($m->reference_type === InventoryDocument::class && $m->reference_id) {
                $ref = InventoryDocument::whereKey($m->reference_id)->value('number') ?? $ref;
            }
            $events[] = ['t' => optional($m->created_at)->timestamp ?? 0, 'date' => SapDate::dt($m->created_at), 'wh' => (int) $m->warehouse_id, 'type' => $type, 'delta' => $delta, 'qty' => $q, 'ref' => $ref];
        }

        // Reservas (activas) y asignados (consumidas): no mueven el saldo físico.
        if (Schema::hasTable('stock_reservations')) {
            $res = DB::table('stock_reservations')->where('product_id', $p->id)->whereIn('status', ['activa', 'consumida'])
                ->orderByDesc('created_at')->limit(100)->get();
            foreach ($res as $r) {
                $events[] = ['t' => strtotime((string) $r->created_at) ?: 0, 'date' => SapDate::dt($r->created_at), 'wh' => (int) ($r->warehouse_id ?? 0),
                    'type' => $r->status === 'consumida' ? 'asignado' : 'reserva', 'delta' => 0, 'qty' => (int) round((float) $r->quantity),
                    'ref' => ($r->source_type ? class_basename($r->source_type) : 'Reserva') . ($r->source_id ? ' #' . $r->source_id : '')];
            }
        }
        usort($events, fn ($a, $b) => $a['t'] <=> $b['t']);

        // Saldo corrido por almacén: arranca en (stock actual − lo que movieron los eventos listados).
        $now = WarehouseProductStock::where('product_id', $p->id)->selectRaw('warehouse_id, SUM(quantity) AS q')->groupBy('warehouse_id')->pluck('q', 'warehouse_id');
        $bal = [];
        foreach ($now as $wid => $q) $bal[(int) $wid] = (int) $q;
        foreach ($events as $e) $bal[$e['wh']] = ($bal[$e['wh']] ?? 0) - $e['delta'];

        $rows = [];
        foreach ($events as $e) {
            $bal[$e['wh']] = ($bal[$e['wh']] ?? 0) + $e['delta'];
            $rows[] = ['date' => $e['date'], 'center' => '1000', 'wh' => $e['wh'] ? $label($e['wh']) : '—', 'type' => $e['type'],
                'qty' => $e['delta'] !== 0 ? $e['delta'] : $e['qty'], 'signed' => $e['delta'] !== 0, 'balance' => $bal[$e['wh']], 'ref' => $e['ref']];
        }

        return ['found' => true, 'sku' => $p->sku, 'name' => $p->name, 'rows' => $rows];
    }
}

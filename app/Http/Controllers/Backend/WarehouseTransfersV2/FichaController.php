<?php

namespace App\Http\Controllers\Backend\WarehouseTransfersV2;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Products;
use App\Models\SystemLog;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Models\WarehouseTransfer;
use App\Services\WarehouseTransferService;
use App\Support\SapDate;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Traspasos de almacén v2 · Ficha (Crear / Ver / Editar). Diseño Logistica-warehouse-transfers.dc.html (M.head,
 * M.tabs, M.validate). Todo el movimiento de stock pasa por WarehouseTransferService (create, updateDraft, ship,
 * receive, cancel), el mismo que usa la pantalla clásica: no se recalcula nada aquí.
 */
class FichaController extends Controller
{
    public function __construct(private WarehouseTransferService $service)
    {
    }

    public function create(Request $request)
    {
        $wh = Warehouse::where('is_active', true)->orderBy('id')->pluck('id');
        $t = new WarehouseTransfer(['status' => 'borrador', 'from_warehouse_id' => $wh[0] ?? null, 'to_warehouse_id' => $wh[1] ?? null]);

        // Copiar: ?copiar={id} trae origen, destino, notas y partidas de otro traspaso.
        $lines = [];
        if (ctype_digit((string) $request->query('copiar')) && ($src = WarehouseTransfer::with('lines.product')->find((int) $request->query('copiar')))) {
            $t->fill(['from_warehouse_id' => $src->from_warehouse_id, 'to_warehouse_id' => $src->to_warehouse_id, 'notes' => $src->notes]);
            $lines = $src->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (int) $l->quantity])->all();
        }

        return $this->page($t, 'crear', $lines);
    }

    public function show(int $transfer)
    {
        return $this->page($this->find($transfer), 'ver');
    }

    public function edit(int $transfer)
    {
        $t = $this->find($transfer);
        if ($t->status !== 'borrador') {
            return redirect()->route('admin.warehouse-transfers-v2.show', $t->id)
                ->with('error', 'Un traspaso enviado ya no se edita: se cancela o se recibe.');
        }

        return $this->page($t, 'editar');
    }

    private function find(int $id): WarehouseTransfer
    {
        return WarehouseTransfer::with(['fromWarehouse', 'toWarehouse', 'lines.product', 'requestedBy', 'shippedBy', 'receivedBy'])->findOrFail($id);
    }

    private function page(WarehouseTransfer $t, string $mode, array $copyLines = [])
    {
        $balances = $this->balances((int) $t->from_warehouse_id, $t->exists ? $t->lines->pluck('product_id')->all() : array_column($copyLines, 'product_id'));
        if ($t->exists) {
            $lines = $t->lines->map(fn ($l) => [
                'id' => $l->id, 'product_id' => $l->product_id, 'sku' => (string) $l->product?->sku, 'name' => (string) $l->product?->name,
                'available' => (int) ($balances[$l->product_id] ?? 0), 'quantity' => (int) $l->quantity,
                'received' => $l->received_quantity === null ? null : (int) $l->received_quantity,
            ])->values()->all();
        } else {
            $prods = Products::whereIn('id', array_column($copyLines, 'product_id'))->get(['id', 'sku', 'name'])->keyBy('id');
            $lines = array_values(array_filter(array_map(fn ($l) => ($p = $prods->get($l['product_id'])) ? [
                'id' => null, 'product_id' => $p->id, 'sku' => (string) $p->sku, 'name' => (string) $p->name,
                'available' => (int) ($balances[$p->id] ?? 0), 'quantity' => $l['quantity'], 'received' => null,
            ] : null, $copyLines)));
        }
        $diffs = collect($lines)->filter(fn ($l) => $l['received'] !== null && $l['received'] !== $l['quantity'])->values();

        $movements = $t->exists ? InventoryMovement::with(['warehouse:id,name', 'product:id,sku,name'])
            ->where('reference_type', WarehouseTransfer::class)->where('reference_id', $t->id)->orderBy('id')->get() : collect();

        return view('admin.warehouse-transfers-v2.ficha', [
            't' => $t,
            'mode' => $mode,
            'lines' => $lines,
            'diffs' => $diffs,
            'movements' => $movements,
            'history' => $t->exists ? $this->history($t) : [],
            'warehouses' => ListController::warehouseOptions(true),
            'allWarehouses' => ListController::warehouseOptions(),
            'row' => $t->exists ? ListController::row($t->loadCount(['lines', 'lines as diff_lines_count' => fn ($l) => $l->whereNotNull('received_quantity')->whereColumn('received_quantity', '!=', 'quantity')])) : null,
        ]);
    }

    /** @return array<int,int> product_id => saldo en el almacén */
    private function balances(int $warehouseId, array $productIds): array
    {
        if (! $warehouseId || ! $productIds) {
            return [];
        }

        return WarehouseProductStock::where('warehouse_id', $warehouseId)->whereIn('product_id', $productIds)
            ->pluck('quantity', 'product_id')->map(fn ($q) => (int) $q)->all();
    }

    /** Saldos en un almacén para recalcular «Disponible en origen» al cambiar el origen. GET ?warehouse_id&ids[] */
    public function balancesJson(Request $request): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));

        return response()->json(['balances' => (object) $this->balances((int) $request->input('warehouse_id'), $ids)]);
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $errors] = $this->validateForm($request);
        if ($errors) {
            return $this->errors($errors);
        }
        try {
            $t = $this->service->create($data['from'], $data['to'], $data['lines'], $data['notes'], auth()->id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        session()->flash('success', "Traspaso {$t->number} creado en borrador.");

        return response()->json(['ok' => true, 'id' => $t->id, 'message' => "Traspaso {$t->number} creado.", 'redirect' => ListController::fichaUrl($t->id)]);
    }

    public function update(Request $request, int $transfer): JsonResponse
    {
        $t = WarehouseTransfer::findOrFail($transfer);
        if ($t->status !== 'borrador') {
            return response()->json(['message' => 'Un traspaso enviado ya no se edita: se cancela o se recibe.'], 422);
        }
        [$data, $errors] = $this->validateForm($request);
        if ($errors) {
            return $this->errors($errors);
        }
        try {
            $this->service->updateDraft($t, $data['from'], $data['to'], $data['lines'], $data['notes']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        session()->flash('success', "Traspaso {$t->number} guardado.");

        return response()->json(['ok' => true, 'id' => $t->id, 'message' => "Traspaso {$t->number} guardado.", 'redirect' => ListController::fichaUrl($t->id)]);
    }

    public function ship(int $transfer): JsonResponse
    {
        $t = WarehouseTransfer::findOrFail($transfer);
        try {
            $this->service->ship($t, auth()->id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->done("Traspaso {$t->number} enviado: el stock salió del origen y quedó en tránsito.");
    }

    /** Confirmar recepción: received[line_id] (las omitidas se reciben completas) y nota obligatoria si hay diferencias. */
    public function receive(Request $request, int $transfer): JsonResponse
    {
        $t = WarehouseTransfer::with('lines')->findOrFail($transfer);
        $received = [];
        $errors = [];
        foreach ((array) $request->input('received', []) as $lineId => $v) {
            $v = trim((string) $v);
            if ($v === '') {
                continue;
            }
            $line = $t->lines->firstWhere('id', (int) $lineId);
            if (! $line) {
                continue;
            }
            if (! ctype_digit($v) || (int) $v > $line->quantity) {
                $errors['received'] = "La cantidad recibida debe ser un entero entre 0 y {$line->quantity}.";
                continue;
            }
            $received[$line->id] = (int) $v;
        }
        $note = trim((string) $request->input('receipt_notes', ''));
        $hasDiff = $t->lines->contains(fn ($l) => array_key_exists($l->id, $received) && $received[$l->id] !== (int) $l->quantity);
        if ($hasDiff && $note === '') {
            $errors['receipt_notes'] = 'Hay diferencias entre lo enviado y lo recibido: la nota de recepción es obligatoria.';
        }
        if (mb_strlen($note) > 1000) {
            $errors['receipt_notes'] = 'La nota de recepción admite hasta 1000 caracteres.';
        }
        if ($errors) {
            return $this->errors($errors);
        }
        try {
            $this->service->receive($t, $received, $note !== '' ? $note : null, auth()->id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->done("Traspaso {$t->number} recibido: el stock entró al almacén destino.");
    }

    public function cancel(int $transfer): JsonResponse
    {
        $t = WarehouseTransfer::findOrFail($transfer);
        $wasTransit = $t->status === 'en_transito';
        try {
            $this->service->cancel($t, auth()->id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->done("Traspaso {$t->number} cancelado" . ($wasTransit ? ': el stock regresó al almacén origen.' : '.'));
    }

    /** Respuesta de una acción de la ficha: el aviso queda en la sesión para la recarga. */
    private function done(string $msg): JsonResponse
    {
        session()->flash('success', $msg);

        return response()->json(['ok' => true, 'message' => $msg]);
    }

    /** Validación del diseño (M.validate) con los mensajes por campo. @return array{0: array, 1: array<string,string>} */
    private function validateForm(Request $request): array
    {
        $e = [];
        $from = (int) $request->input('from_warehouse_id');
        $to = (int) $request->input('to_warehouse_id');
        $ids = Warehouse::whereIn('id', array_filter([$from, $to]))->pluck('id')->all();
        if (! $from || ! in_array($from, $ids, true)) {
            $e['from_warehouse_id'] = 'Selecciona el almacén origen.';
        }
        if (! $to || ! in_array($to, $ids, true)) {
            $e['to_warehouse_id'] = 'Selecciona el almacén destino.';
        } elseif ($from === $to) {
            $e['to_warehouse_id'] = 'El almacén destino debe ser distinto al de origen.';
        }
        $notes = trim((string) $request->input('notes', ''));
        if (mb_strlen($notes) > 1000) {
            $e['notes'] = 'Las notas admiten hasta 1000 caracteres.';
        }

        $lines = [];
        $raw = array_values(array_filter((array) $request->input('lines', []), fn ($l) => is_array($l) && (($l['product_id'] ?? '') !== '' || ($l['quantity'] ?? '') !== '')));
        foreach ($raw as $i => $l) {
            $pid = (int) ($l['product_id'] ?? 0);
            $qty = trim((string) ($l['quantity'] ?? ''));
            if ($pid <= 0) {
                $e['lines'] = 'Partida ' . ($i + 1) . ': elige el producto (lupa F4).';
                break;
            }
            if (! ctype_digit($qty) || (int) $qty < 1) {
                $e['lines'] = 'Partida ' . ($i + 1) . ': la cantidad debe ser un entero mayor a cero.';
                break;
            }
            $lines[] = ['product_id' => $pid, 'quantity' => (int) $qty];
        }
        if (! isset($e['lines'])) {
            if (! $lines) {
                $e['lines'] = 'Agrega al menos una partida.';
            } elseif (Products::whereIn('id', array_unique(array_column($lines, 'product_id')))->count() !== count(array_unique(array_column($lines, 'product_id')))) {
                $e['lines'] = 'Algún producto de las partidas ya no existe.';
            }
        }

        return [['from' => $from, 'to' => $to, 'notes' => $notes !== '' ? $notes : null, 'lines' => $lines], $e];
    }

    private function errors(array $e): JsonResponse
    {
        return response()->json([
            'message' => 'Revisa el traspaso: ' . count($e) . ' ' . (count($e) === 1 ? 'campo con error' : 'campos con error'),
            'errors' => array_map(fn ($m) => [$m], $e),
        ], 422);
    }

    /** Historial «Desde Auditoría»: hitos del traspaso + ediciones registradas en system_logs. Más reciente primero. */
    private function history(WarehouseTransfer $t): array
    {
        $name = fn ($u) => ListController::userName($u);
        $items = [];
        $push = function ($at, string $who, string $what, int $order) use (&$items) {
            if ($at) {
                $items[] = ['ts' => $at->getTimestamp(), 'o' => $order, 'when' => SapDate::dt($at), 'who' => $who, 'what' => $what];
            }
        };
        $push($t->requested_at ?? $t->created_at, $name($t->requestedBy), 'Creó el traspaso en borrador', 0);
        $push($t->shipped_at, $name($t->shippedBy), 'Envió el traspaso (salida del almacén origen)', 2);
        $push($t->received_at, $name($t->receivedBy), 'Confirmó la recepción' . ($t->receipt_notes ? ' · ' . $t->receipt_notes : ''), 3);
        if ($t->cancelled_at) {
            $push($t->cancelled_at, $name(\App\Models\User::find($t->cancelled_by_user_id)), 'Canceló el traspaso', 3);
        }
        $logs = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', 'warehouse_transfer')
            ->where('entity_id', $t->id)->where('action', 'updated')->orderByDesc('id')->limit(100)->get();
        foreach ($logs as $log) {
            $new = is_array($log->new_value) ? $log->new_value : [];
            if (array_key_exists('status', $new)) {
                continue; // los cambios de estado ya salen de los hitos
            }
            $f = array_values(array_intersect_key(['from_warehouse_id' => 'almacén origen', 'to_warehouse_id' => 'almacén destino', 'notes' => 'notas'], $new));
            $push($log->performed_at ?? $log->created_at, $name($log->performedBy), 'Editó el borrador' . ($f ? ': ' . implode(', ', $f) : ' (partidas)'), 1);
        }
        usort($items, fn ($a, $b) => [$b['ts'], $b['o']] <=> [$a['ts'], $a['o']]);

        return array_map(fn ($i) => ['when' => $i['when'], 'who' => $i['who'], 'what' => $i['what']], $items);
    }
}

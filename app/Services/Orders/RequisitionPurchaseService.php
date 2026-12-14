<?php

namespace App\Services\Orders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * «Crear orden de compra» desde una requisición Aprobada (OrdenCompra-crear.dc.html, 14 dic 2026).
 *
 * pendingToOrder(): por posición de la requisición, lo requerido, lo ya pedido al proveedor (OC no rechazadas)
 * y lo pendiente. create(): valida y guarda purchase_orders + purchase_order_items ligadas a la requisición,
 * que pasa a «En orden de compra». Las líneas de servicio (sin product_id) no se compran.
 */
class RequisitionPurchaseService
{
    /** Condiciones de pago (catálogo del diseño OC_PAY): clave → [condición, tipo]. Se guarda «NT30 · 30 días netos». */
    public const PAYMENT_TERMS = [
        'NT30' => ['30 días netos', 'Crédito'],
        'NT15' => ['15 días netos', 'Crédito'],
        'NT60' => ['60 días netos', 'Crédito'],
        'A50' => ['50 % anticipo y 50 % contra entrega', 'Anticipo'],
        'CON' => ['Contado contra entrega', 'Contado'],
    ];

    public const TAX_RATE = 16.0;

    public static function paymentTermsText(string $key): ?string
    {
        return isset(self::PAYMENT_TERMS[$key]) ? $key . ' · ' . self::PAYMENT_TERMS[$key][0] : null;
    }

    /**
     * Posiciones de la requisición con lo pendiente de pedir al proveedor.
     * @return array<int, array{id:int, pos:string, product_id:?int, sku:?string, name:string, unit:?string, is_service:bool,
     *                          required:int, ordered:int, pending:int, unit_price:?float, product_cost:?float}>
     */
    public function pendingToOrder(SalesOrder $o): array
    {
        $items = $o->items()->with('product')->get();
        $ordered = $this->orderedByItem($items->pluck('id')->all());
        $legacy = OrderPresenter::legacyPrices(collect([$o->setRelation('items', $items)]));

        $out = [];
        foreach ($items->values() as $k => $it) {
            $required = (int) $it->quantity_ordered;
            $done = (int) ($ordered[$it->id] ?? 0);
            [$price] = OrderPresenter::price($it, $legacy);
            $cost = $it->product && $it->product->cost !== null ? (float) $it->product->cost : null;
            $out[] = [
                'id' => (int) $it->id,
                'pos' => (string) (($k + 1) * 10),
                'product_id' => $it->product_id ? (int) $it->product_id : null,
                'sku' => $it->product_sku ?: ($it->product->sku ?? null),
                'name' => (string) ($it->product_name ?: ($it->product->name ?? '')),
                'unit' => $it->unit ?: ($it->product->stock_unit ?? null),
                'is_service' => $it->product_id === null,
                'required' => $required,
                'ordered' => $done,
                'pending' => max(0, $required - $done),
                'unit_price' => $price,
                'product_cost' => $cost,
            ];
        }

        return $out;
    }

    /** ¿Se puede crear una OC? Aprobada, o En orden de compra con algo pendiente. */
    public function canCreate(SalesOrder $o, ?array $pending = null): bool
    {
        if ($o->isApproved() && ! ($o->is_draft ?? false)) {
            return true;
        }
        if ($o->status === SalesOrder::ST_PURCHASE) {
            $pending ??= $this->pendingToOrder($o);

            return collect($pending)->contains(fn ($r) => ! $r['is_service'] && $r['pending'] > 0);
        }

        return false;
    }

    /**
     * Crea la orden de compra. $data: supplier_id, expected_delivery_date (d/m/Y o Y-m-d), warehouse_id,
     * payment_terms (clave del catálogo), notes, items[] {sales_order_item_id, quantity, unit_price}.
     * @throws ValidationException
     */
    public function create(SalesOrder $o, array $data, ?User $user): PurchaseOrder
    {
        if (! $user) {
            throw ValidationException::withMessages(['user' => 'Inicia sesión para crear la orden de compra.']);
        }

        return DB::transaction(function () use ($o, $data, $user) {
            $o = SalesOrder::whereKey($o->id)->lockForUpdate()->firstOrFail();
            $pending = $this->pendingToOrder($o);
            if (! $this->canCreate($o, $pending)) {
                throw ValidationException::withMessages(['status' => 'Solo se crea la orden de compra de una requisición Aprobada.']);
            }

            [$head, $lines] = $this->validate($data, $pending);

            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
            $tax = round($subtotal * self::TAX_RATE / 100, 2);

            $attrs = [
                'po_number' => PurchaseOrder::generatePoNumber(),
                'supplier_id' => $head['supplier_id'],
                'created_by_user_id' => $user->id,
                'status' => 'pending',
                'order_date' => today()->toDateString(),
                'expected_delivery_date' => $head['expected_delivery_date'],
                'internal_reference' => $o->order_number,
                'notes' => $head['notes'],
                'currency' => $o->currency ?: 'MXN',
                'subtotal' => $subtotal,
                'discount_total' => 0,
                'tax_rate' => self::TAX_RATE,
                'tax_total' => $tax,
                'total' => round($subtotal + $tax, 2),
            ];
            if (Schema::hasColumn('purchase_orders', 'exchange_rate')) {
                $attrs['exchange_rate'] = 1;
            }
            foreach (['sales_order_id' => $o->id, 'warehouse_id' => $head['warehouse_id'], 'payment_terms' => $head['payment_terms']] as $col => $v) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $attrs[$col] = $v;
                }
            }
            $po = new PurchaseOrder();
            $po->forceFill($attrs)->save();

            $withItemLink = Schema::hasColumn('purchase_order_items', 'sales_order_item_id');
            foreach (array_values($lines) as $i => $l) {
                $row = [
                    'purchase_order_id' => $po->id,
                    'product_id' => $l['product_id'],
                    'product_name' => mb_substr($l['name'], 0, 180),
                    'product_sku' => $l['sku'] !== null ? mb_substr($l['sku'], 0, 80) : null,
                    'quantity' => $l['quantity'],
                    'unit_price' => $l['unit_price'],
                    'discount_percent' => 0,
                    'line_total' => $l['line_total'],
                    'sort_order' => $i,
                ];
                if ($withItemLink) {
                    $row['sales_order_item_id'] = $l['sales_order_item_id'];
                }
                (new PurchaseOrderItem())->forceFill($row)->save();
            }

            if ($o->isApproved()) {
                $o->update(['status' => SalesOrder::ST_PURCHASE]);
            }

            try {
                \App\Services\Erp\DocumentFlow::link($o, $po);
            } catch (\Throwable $e) {
                report($e);
            }

            return $po->fresh(['items', 'supplier']);
        });
    }

    /** Lo ya pedido por posición (OC no rechazadas): [sales_order_item_id => cantidad]. */
    private function orderedByItem(array $itemIds): array
    {
        if (! $itemIds || ! Schema::hasColumn('purchase_order_items', 'sales_order_item_id')) {
            return [];
        }

        return DB::table('purchase_order_items as i')
            ->join('purchase_orders as p', 'p.id', '=', 'i.purchase_order_id')
            ->whereIn('i.sales_order_item_id', $itemIds)
            ->where('p.status', '!=', 'rejected')
            ->groupBy('i.sales_order_item_id')
            ->selectRaw('i.sales_order_item_id as id, SUM(i.quantity) as qty')
            ->pluck('qty', 'id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** @return array{0: array, 1: array<int, array>} cabecera y líneas con cantidad > 0 */
    private function validate(array $data, array $pending): array
    {
        $errors = [];
        $err = function (string $key, string $msg) use (&$errors) { $errors[$key][] = $msg; };

        $supplierId = $data['supplier_id'] ?? null;
        if (! is_numeric($supplierId) || ! DB::table('suppliers')->where('id', (int) $supplierId)->exists()) {
            $err('supplier_id', 'Proveedor: elígelo con la ayuda de búsqueda (F4).');
        }

        $date = $this->parseDate($data['expected_delivery_date'] ?? null);
        $rawDate = trim((string) ($data['expected_delivery_date'] ?? ''));
        if ($rawDate === '') {
            $err('expected_delivery_date', 'Fecha requerida: escribe DD/MM/AAAA o elígela en el calendario (F4).');
        } elseif (! $date) {
            $err('expected_delivery_date', 'Fecha requerida: «' . $rawDate . '» no es una fecha válida (DD/MM/AAAA).');
        } elseif ($date->lt(today())) {
            $err('expected_delivery_date', 'Fecha requerida: no puede ser anterior a hoy (' . today()->format('d/m/Y') . ').');
        }

        $whId = $data['warehouse_id'] ?? null;
        if (! is_numeric($whId) || ! Schema::hasTable('warehouses') || ! DB::table('warehouses')->where('id', (int) $whId)->exists()) {
            $err('warehouse_id', 'Almacén de recepción: elígelo (F4).');
        }

        $pay = strtoupper(trim((string) ($data['payment_terms'] ?? '')));
        if (! isset(self::PAYMENT_TERMS[$pay])) {
            $err('payment_terms', 'Condiciones de pago: elígelas (F4).');
        }

        $byId = collect($pending)->keyBy('id');
        $lines = [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        foreach ($items as $n => $row) {
            $row = is_array($row) ? $row : [];
            $p = $byId->get((int) ($row['sales_order_item_id'] ?? 0));
            if (! $p || $p['is_service']) {
                continue; // posición ajena o de servicio: no se compra
            }
            $pos = $p['pos'];
            $qRaw = $row['quantity'] ?? 0;
            $qOk = is_numeric($qRaw) && (float) $qRaw >= 0 && floor((float) $qRaw) == (float) $qRaw;
            $q = $qOk ? (int) $qRaw : 0;
            if (! $qOk) {
                $err("items.$n.quantity", "Pos. $pos: la cantidad debe ser un entero de 0 en adelante.");
            } elseif ($q > $p['pending']) {
                $err("items.$n.quantity", "Pos. $pos: la cantidad ($q) no puede ser mayor a la pendiente ({$p['pending']}).");
            }
            $prRaw = $row['unit_price'] ?? null;
            $prOk = is_numeric($prRaw) && (float) $prRaw >= 0;
            if ($q > 0 && ! $prOk) {
                $err("items.$n.unit_price", "Pos. $pos: el precio unitario debe ser un número de 0 en adelante.");
            }
            if ($qOk && $q > 0 && $q <= $p['pending'] && $prOk) {
                $price = round((float) $prRaw, 2);
                $lines[] = [
                    'sales_order_item_id' => $p['id'], 'product_id' => $p['product_id'], 'name' => $p['name'], 'sku' => $p['sku'],
                    'quantity' => $q, 'unit_price' => $price, 'line_total' => round($q * $price, 2),
                ];
            }
        }
        if (! $lines && ! collect(array_keys($errors))->contains(fn ($k) => str_starts_with($k, 'items.'))) {
            $err('items', 'Posiciones: indica la cantidad de al menos una posición.');
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [[
            'supplier_id' => (int) $supplierId,
            'expected_delivery_date' => $date->toDateString(),
            'warehouse_id' => (int) $whId,
            'payment_terms' => self::paymentTermsText($pay),
            'notes' => ($t = trim((string) ($data['notes'] ?? ''))) !== '' ? $t : null,
        ], $lines];
    }

    /** d/m/Y o Y-m-d, fecha real; null si no. */
    public function parseDate($v): ?Carbon
    {
        $s = trim((string) $v);
        foreach (['d/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/', 'Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/'] as $fmt => $re) {
            if (preg_match($re, $s)) {
                $d = \DateTime::createFromFormat('!' . $fmt, $s);
                if ($d && $d->format($fmt) === $s) {
                    return Carbon::instance($d)->startOfDay();
                }
            }
        }

        return null;
    }
}

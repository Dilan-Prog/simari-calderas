<?php

namespace App\Services\Products;

use App\Models\Products;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * «Dónde se usa» un producto, para el diálogo Eliminar de la vista SAP (v2).
 *
 * Bloqueos (blockers): registros que impiden borrar el producto en duro, sea por una llave foránea
 * `restrict` (un DELETE daría error SQL) o porque el borrado arrastraría información que no se
 * debe perder (listas de materiales propias, que caen en cascada). La alternativa es desactivarlo.
 * Avisos (warnings): lo que cambia si se borra, pero no lo impide (cotizaciones abiertas,
 * colecciones, carritos de la tienda).
 *
 * Cubre lo mismo que ProductController::productDeleteBlockers() más lo que la app móvil revisa en
 * ProductAdapter::extraDeleteBlockers() (BOM, producción, traspasos, conteos, existencias por
 * almacén, pedidos de la tienda). Cada consulta se protege con Schema::hasTable para no romper en
 * instalaciones donde falte un módulo.
 */
class ProductDependencies
{
    /** Máximo de documentos enlazados por renglón (el resto se resume como «y N más»). */
    private const MAX_LINKS = 5;

    /**
     * @param  int[]  $ids
     * @return array<int, array> una entrada por producto encontrado, en el orden de $ids
     */
    public function forIds(array $ids, bool $withTrashed = false): array
    {
        $products = Products::query()
            ->when($withTrashed, fn ($q) => $q->withTrashed())
            ->withCount(['images', 'documents'])
            ->with('category:id,name')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            if ($products->has($id)) {
                $out[] = $this->forProduct($products->get($id));
            }
        }

        return $out;
    }

    public function forProduct(Products $p): array
    {
        $blockers = array_values(array_filter([
            $this->salesOrders($p),
            $this->storeOrders($p),
            $this->legacyOrders($p),
            $this->purchaseOrders($p),
            $this->serviceMaterials($p),
            $this->warehouseStock($p),
            $this->inventoryMovements($p),
            $this->ownBoms($p),
            $this->bomComponent($p),
            $this->productionOrders($p),
            $this->transfers($p),
            $this->stockCounts($p),
        ]));

        $warnings = array_values(array_filter([
            $this->openQuotes($p),
            $this->collections($p),
            $this->carts($p),
        ]));

        return [
            'id'        => $p->id,
            'sku'       => $p->sku,
            'name'      => $p->name,
            'is_active' => (bool) $p->is_active,
            'status'    => $p->is_active ? 'Activo' : 'Inactivo',
            'price'     => (float) $p->price,
            'stock'     => (int) $p->stock,
            'category'  => optional($p->category)->name,
            'created'   => $p->created_at ? $p->created_at->format('Y') : null,
            'files'     => [
                'images'    => (int) ($p->images_count ?? $p->images()->count()),
                'documents' => (int) ($p->documents_count ?? $p->documents()->count()),
            ],
            'blockers'  => $blockers,
            'warnings'  => $warnings,
            'deletable' => empty($blockers),
        ];
    }

    // ── Bloqueos ────────────────────────────────────────────────────────────

    private function salesOrders(Products $p): ?array
    {
        if (! $this->has('sales_order_items', 'sales_orders')) {
            return null;
        }
        $rows = DB::table('sales_order_items as i')
            ->join('sales_orders as o', 'o.id', '=', 'i.sales_order_id')
            ->where('i.product_id', $p->id)
            ->whereNotIn('o.status', ['entregado', 'cancelado'])
            ->select('o.id', 'o.order_number as text')
            ->distinct()->get();

        return $this->item('sales_order', 'Pedidos abiertos', $rows, 'admin.sales-orders.show',
            'Entrega o cancela el pedido antes de eliminar el producto.');
    }

    private function storeOrders(Products $p): ?array
    {
        if (! $this->has('store_order_items', 'store_orders')) {
            return null;
        }
        $rows = DB::table('store_order_items as i')
            ->join('store_orders as o', 'o.id', '=', 'i.store_order_id')
            ->where('i.product_id', $p->id)
            ->select('o.id', 'o.order_number as text')
            ->distinct()->get();

        return $this->item('store_order', 'Pedidos de la tienda', $rows, 'admin.orders.show',
            'Los pedidos de la tienda guardan el producto: desactívalo en su lugar.');
    }

    private function legacyOrders(Products $p): ?array
    {
        if (! $this->has('order_items')) {
            return null;
        }
        $count = DB::table('order_items')->where('product_id', $p->id)->count();

        return $count ? [
            'type'   => 'legacy_order',
            'label'  => 'Órdenes de venta (sistema anterior)',
            'count'  => $count,
            'links'  => [],
            'detail' => $count . ' ' . ($count === 1 ? 'partida' : 'partidas'),
            'effect' => 'Están ligadas al producto: desactívalo en su lugar.',
        ] : null;
    }

    private function purchaseOrders(Products $p): ?array
    {
        if (! $this->has('purchase_order_items', 'purchase_orders')) {
            return null;
        }
        // Una OC rechazada ya no está abierta: su partida conserva nombre y SKU (nullOnDelete).
        $rows = DB::table('purchase_order_items as i')
            ->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('i.product_id', $p->id)
            ->where('o.status', '!=', 'rejected')
            ->select('o.id', 'o.po_number as text')
            ->distinct()->get();

        return $this->item('purchase_order', 'Órdenes de compra', $rows, 'admin.purchase-orders.show',
            'Recibe o cancela la orden de compra antes de eliminar el producto.');
    }

    private function serviceMaterials(Products $p): ?array
    {
        $rows = collect();
        foreach (['service_materials_planned', 'service_materials_used', 'service_materials_returned'] as $table) {
            if (! $this->has($table, 'services')) {
                continue;
            }
            $rows = $rows->merge(DB::table($table . ' as m')
                ->join('services as s', 's.id', '=', 'm.service_id')
                ->where('m.product_id', $p->id)
                ->select('s.id', 's.service_code as text')
                ->distinct()->get());
        }
        $rows = $rows->unique('id')->values();

        return $this->item('service', 'Servicios técnicos', $rows, 'admin.technical-services.show',
            'El servicio registra este material: desactiva el producto en su lugar.');
    }

    private function warehouseStock(Products $p): ?array
    {
        if (! $this->has('warehouse_product_stock')) {
            return null;
        }
        $hasWarehouses = Schema::hasTable('warehouses');
        $q = DB::table('warehouse_product_stock as s')
            ->where('s.product_id', $p->id)
            ->where('s.quantity', '!=', 0);
        if ($hasWarehouses) {
            $q->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')->select('s.quantity', 'w.name');
        } else {
            $q->select('s.quantity', 's.warehouse_id as name');
        }
        $rows = $q->get();
        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'type'   => 'stock',
            'label'  => 'Existencia en almacén',
            'count'  => $rows->count(),
            'links'  => Route::has('admin.inventory.index')
                ? [['text' => 'Inventario', 'url' => route('admin.inventory.index')]]
                : [],
            'detail' => $rows->map(fn ($r) => ($r->name ?: 'Almacén') . ': ' . $r->quantity)->implode(' · '),
            'effect' => 'Da salida o traspasa la existencia antes de eliminar el producto.',
        ];
    }

    private function inventoryMovements(Products $p): ?array
    {
        if (! $this->has('inventory_movements')) {
            return null;
        }
        $count = DB::table('inventory_movements')->where('product_id', $p->id)->count();

        return $count ? [
            'type'   => 'inventory_movement',
            'label'  => 'Movimientos de inventario',
            'count'  => $count,
            'links'  => Route::has('admin.inventory.index')
                ? [['text' => 'Inventario', 'url' => route('admin.inventory.index')]]
                : [],
            'detail' => $count . ' ' . ($count === 1 ? 'movimiento registrado' : 'movimientos registrados'),
            'effect' => 'El historial de inventario no se borra: desactiva el producto en su lugar.',
        ] : null;
    }

    private function ownBoms(Products $p): ?array
    {
        if (! $this->has('boms')) {
            return null;
        }
        $rows = DB::table('boms')->where('product_id', $p->id)
            ->select('id', DB::raw("CONCAT('Versión ', version) as text"))->get();

        return $this->item('own_bom', 'Listas de materiales del producto', $rows, 'admin.boms.show',
            'Se borrarían junto con el producto: elimínalas o desactiva el producto en su lugar.');
    }

    private function bomComponent(Products $p): ?array
    {
        if (! $this->has('bom_lines', 'boms')) {
            return null;
        }
        $rows = DB::table('bom_lines as l')
            ->join('boms as b', 'b.id', '=', 'l.bom_id')
            ->leftJoin('products as pp', 'pp.id', '=', 'b.product_id')
            ->where('l.component_product_id', $p->id)
            ->select('b.id', DB::raw("CONCAT(COALESCE(pp.sku, 'LM'), ' v', b.version) as text"))
            ->distinct()->get();

        return $this->item('bom_component', 'Componente de listas de materiales', $rows, 'admin.boms.show',
            'Quítalo de esas listas de materiales antes de eliminarlo.');
    }

    private function productionOrders(Products $p): ?array
    {
        if (! $this->has('production_orders')) {
            return null;
        }
        $rows = DB::table('production_orders')->where('product_id', $p->id)->select('id', 'number as text')->get();
        if ($this->has('production_order_components')) {
            $rows = $rows->merge(DB::table('production_order_components as c')
                ->join('production_orders as o', 'o.id', '=', 'c.production_order_id')
                ->where('c.component_product_id', $p->id)
                ->select('o.id', 'o.number as text')->get());
        }
        $rows = $rows->unique('id')->values();

        return $this->item('production_order', 'Órdenes de producción', $rows, 'admin.production-orders.show',
            'Las órdenes de producción guardan el producto: desactívalo en su lugar.');
    }

    private function transfers(Products $p): ?array
    {
        if (! $this->has('warehouse_transfer_lines', 'warehouse_transfers')) {
            return null;
        }
        $rows = DB::table('warehouse_transfer_lines as l')
            ->join('warehouse_transfers as t', 't.id', '=', 'l.transfer_id')
            ->where('l.product_id', $p->id)
            ->select('t.id', 't.number as text')
            ->distinct()->get();

        return $this->item('transfer', 'Traspasos de almacén', $rows, 'admin.warehouse-transfers.show',
            'Los traspasos guardan el producto: desactívalo en su lugar.');
    }

    private function stockCounts(Products $p): ?array
    {
        if (! $this->has('stock_count_lines', 'stock_counts')) {
            return null;
        }
        $rows = DB::table('stock_count_lines as l')
            ->join('stock_counts as c', 'c.id', '=', 'l.count_id')
            ->where('l.product_id', $p->id)
            ->select('c.id', 'c.number as text')
            ->distinct()->get();

        return $this->item('stock_count', 'Conteos físicos', $rows, 'admin.stock-counts.show',
            'Los conteos físicos guardan el producto: desactívalo en su lugar.');
    }

    // ── Avisos ──────────────────────────────────────────────────────────────

    private function openQuotes(Products $p): ?array
    {
        if (! $this->has('quote_items', 'quotes') || ! Schema::hasColumn('quote_items', 'product_id')) {
            return null;
        }
        $rows = DB::table('quote_items as i')
            ->join('quotes as q', 'q.id', '=', 'i.quote_id')
            ->where('i.product_id', $p->id)
            ->whereIn('q.status', ['draft', 'sent'])
            ->select('q.id', 'q.quote_number as text')
            ->distinct()->get();

        return $this->item('quote', 'Cotizaciones abiertas', $rows, 'admin.quotes.show',
            'La partida conserva el nombre y el SKU, pero queda sin producto ligado.');
    }

    private function collections(Products $p): ?array
    {
        if (! $this->has('collection_products', 'collections')) {
            return null;
        }
        $rows = DB::table('collection_products as cp')
            ->join('collections as c', 'c.id', '=', 'cp.collection_id')
            ->where('cp.product_id', $p->id)
            ->select('c.id', 'c.name as text')
            ->distinct()->get();

        return $this->item('collection', 'Colecciones', $rows, 'admin.collections.show',
            'Se quita de esas colecciones.');
    }

    private function carts(Products $p): ?array
    {
        if (! $this->has('cart_items')) {
            return null;
        }
        $count = DB::table('cart_items')->where('product_id', $p->id)->distinct()->count('cart_id');

        return $count ? [
            'type'   => 'cart',
            'label'  => 'Carritos de la tienda',
            'count'  => $count,
            'links'  => [],
            'detail' => 'Está en ' . $count . ' ' . ($count === 1 ? 'carrito' : 'carritos') . ' sin comprar',
            'effect' => 'Se quita de esos carritos.',
        ] : null;
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function has(string ...$tables): bool
    {
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /** Renglón con enlaces a los documentos (hasta MAX_LINKS) o null si no hay filas. */
    private function item(string $type, string $label, $rows, string $routeName, string $effect): ?array
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return null;
        }

        $routeOk = Route::has($routeName);
        $links = $rows->take(self::MAX_LINKS)->map(fn ($r) => [
            'text' => (string) ($r->text ?? ('#' . $r->id)),
            'url'  => $routeOk ? route($routeName, $r->id) : null,
        ])->values()->all();

        $count = $rows->count();
        $detail = $rows->take(self::MAX_LINKS)->map(fn ($r) => (string) ($r->text ?? ('#' . $r->id)))->implode(', ');
        if ($count > self::MAX_LINKS) {
            $detail .= ' y ' . ($count - self::MAX_LINKS) . ' más';
        }

        return [
            'type'   => $type,
            'label'  => $label,
            'count'  => $count,
            'links'  => $links,
            'detail' => $detail,
            'effect' => $effect,
        ];
    }
}

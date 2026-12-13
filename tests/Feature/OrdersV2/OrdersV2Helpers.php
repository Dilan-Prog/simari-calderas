<?php

namespace Tests\Feature\OrdersV2;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use Tests\Feature\QuotesV2\QuotesV2Helpers;

/** Utilidades de las pruebas de Pedidos v2 (vista SAP). */
trait OrdersV2Helpers
{
    use QuotesV2Helpers;

    protected function enableOrdersV2(bool $default = false): void
    {
        Setting::set('ui.sap_orders', '1');
        Setting::set('ui.sap_orders_default', $default ? '1' : '0');
    }

    protected function makeWarehouse(string $name = 'Almacén Querétaro', ?string $code = 'QRO'): Warehouse
    {
        $w = Warehouse::create(['name' => $name, 'is_active' => true]);
        if ($code !== null && \Illuminate\Support\Facades\Schema::hasColumn('warehouses', 'code')) {
            \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $w->id)->update(['code' => $code]);
        }

        return $w;
    }

    protected function makeProduct(array $attrs = []): Products
    {
        $category = Category::create(['name' => 'Calderas ' . uniqid(), 'slug' => 'calderas-' . uniqid(), 'is_active' => true]);

        return Products::create(array_merge([
            'category_id' => $category->id, 'name' => 'Caldera vertical 15 HP', 'slug' => 'caldera-' . uniqid(),
            'sku' => 'CAL-' . strtoupper(substr(uniqid(), -6)), 'price' => 20000, 'stock' => 50, 'is_active' => true,
            'stock_unit' => 'pieza',
        ], $attrs));
    }

    /**
     * Cotización aceptada (sin pasar por processAcceptance) con 2 partidas de producto y 1 de servicio.
     * @return array{0: Quote, 1: Products, 2: Products, 3: Warehouse, 4: Warehouse}
     */
    protected function acceptedQuote(?User $by = null, ?Customer $c = null): array
    {
        $c = $c ?: $this->makeCustomer();
        $by = $by ?: $this->makeAdmin();
        $whHeader = $this->makeWarehouse('Almacén Querétaro', 'QRO');
        $whLine = $this->makeWarehouse('Almacén Monterrey', 'MTY');
        $p1 = $this->makeProduct(['name' => 'Caldera vertical 15 HP']);
        $p2 = $this->makeProduct(['name' => 'Bomba dosificadora', 'stock_unit' => 'juego']);

        $quote = new Quote();
        $quote->forceFill([
            'quote_number' => 'COT-2026-' . random_int(1000, 9999), 'created_by_user_id' => $by->id, 'customer_id' => $c->id,
            'status' => 'accepted', 'accepted_at' => now(), 'guest_name' => 'Gabriela Ortiz', 'currency' => 'MXN',
            'subtotal' => 0, 'discount_total' => 0, 'tax_rate' => 16, 'tax_total' => 0, 'total' => 0,
            'warehouse_id' => $whHeader->id,
        ])->save();

        $mk = fn (array $a) => QuoteItem::create(array_merge(['quote_id' => $quote->id, 'tax_percent' => 16], $a));
        $mk(['product_id' => $p1->id, 'product_name' => $p1->name, 'product_sku' => $p1->sku, 'quantity' => 2, 'unit_price' => 18450,
            'discount_percent' => 5, 'line_total' => 35055, 'sort_order' => 0, 'delivery_date' => '2027-01-06', 'warehouse_id' => $whLine->id]);
        $mk(['product_id' => $p2->id, 'product_name' => $p2->name, 'product_sku' => $p2->sku, 'quantity' => 3, 'unit_price' => 1000,
            'discount_percent' => 0, 'line_total' => 3000, 'sort_order' => 1, 'delivery_date' => '2026-12-20']);
        $mk(['product_id' => null, 'product_name' => 'Arranque y puesta en marcha', 'quantity' => 1, 'unit_price' => 4500,
            'discount_percent' => 0, 'line_total' => 4500, 'sort_order' => 2]);

        return [$quote->fresh(), $p1, $p2, $whHeader, $whLine];
    }
}

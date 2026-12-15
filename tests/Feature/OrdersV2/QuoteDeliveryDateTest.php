<?php

namespace Tests\Feature\OrdersV2;

use App\Models\QuoteItem;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La requisición hereda la entrega general (fecha) de la cotización en las posiciones sin fecha propia. */
class QuoteDeliveryDateTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    public function test_posiciones_sin_fecha_toman_la_entrega_general_de_la_cotizacion(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2] = $this->acceptedQuote($admin);
        QuoteItem::where('quote_id', $quote->id)->where('product_id', $p2->id)->update(['delivery_date' => null]);
        $quote->forceFill(['delivery_date' => '2027-02-10'])->save();
        $this->actingAs($admin);

        $order = app(SalesOrderService::class)->createFromQuote($quote->fresh());
        $byProduct = $order->items()->get()->keyBy('product_id');
        $this->assertSame('2027-01-06', \Illuminate\Support\Carbon::parse($byProduct[$p1->id]->delivery_date)->toDateString()); // la suya
        $this->assertSame('2027-02-10', \Illuminate\Support\Carbon::parse($byProduct[$p2->id]->delivery_date)->toDateString()); // la general
        $this->assertSame('2027-02-10', $order->fresh()->delivery_date->toDateString());
    }
}

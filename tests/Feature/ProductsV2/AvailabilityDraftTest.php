<?php

namespace Tests\Feature\ProductsV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Disponibilidad «Borrador» (draft), como el diseño: en captura, no se muestra ni se vende. */
class AvailabilityDraftTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    public function test_borrador_siempre_queda_inactivo_y_no_se_vende(): void
    {
        $p = $this->makeProduct(['sku' => 'DR-1', 'stock' => 5, 'is_active' => true]);
        $p->availability = 'draft';
        $p->is_active = true;
        $p->save();

        $p->refresh();
        $this->assertFalse((bool) $p->is_active);
        $this->assertFalse($p->is_purchasable);
        $this->assertSame('Borrador', $p->availability_label);
        $this->assertSame('out_of_stock', $p->google_merchant_availability);
    }

    public function test_salir_de_borrador_no_activa_solo(): void
    {
        $p = $this->makeProduct(['sku' => 'DR-2', 'stock' => 5]);
        $p->availability = 'draft';
        $p->save();
        $p->availability = 'available';
        $p->save();

        $this->assertFalse((bool) $p->fresh()->is_active);
        $this->assertSame('available', $p->fresh()->availability);
    }
}

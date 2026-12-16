<?php

namespace Tests\Feature\Products;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ficha de producto: todos los productos (USD y MXN) avisan que el precio depende del tipo de cambio del día. */
class ProductExchangeRateNoteTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private const NOTE = 'El precio está sujeto al tipo de cambio del día, ya que es un producto en dólares.';

    public function test_producto_en_dolares_muestra_la_nota_del_tipo_de_cambio(): void
    {
        $p = $this->makeProduct(['currency' => 'USD']);

        $this->get(route('product.show', $p->slug))->assertOk()
            ->assertSeeInOrder(['Precio + IVA', self::NOTE]);
    }

    public function test_producto_en_pesos_tambien_muestra_la_nota(): void
    {
        $p = $this->makeProduct(['currency' => 'MXN']);

        $this->get(route('product.show', $p->slug))->assertOk()
            ->assertSeeInOrder(['Precio + IVA', self::NOTE]);
    }
}

<?php

namespace Tests\Feature\Quotes;

use App\Models\Customer;
use App\Models\Quote;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteDeliveryTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Cortez', 'email' => 'juan-' . uniqid() . '@example.com', 'phone' => '5511223344',
            'password_hash' => 'x', 'document_type' => 'RFC', 'document_numer' => 'X', 'birth_date' => '1990-01-01',
            'status' => 'active', 'source' => 'web', 'company' => 'Vallcuatro',
        ]);
    }

    private function payload(Customer $c, array $over = []): array
    {
        $items = [
            ['product_id' => null, 'product_name' => 'Control de nivel 150S-M', 'quantity' => 2, 'unit_price' => 1399, 'discount_percent' => 0,
                'tax_percent' => 16, 'line_total' => 2798, 'delivery_time' => '  Inmediato  '],
            ['product_id' => null, 'product_name' => 'Brida de 2 pulgadas', 'quantity' => 1, 'unit_price' => 500, 'discount_percent' => 0,
                'tax_percent' => 16, 'line_total' => 500, 'delivery_time' => ''],
        ];

        return $over + [
            'customer_id' => $c->id, 'guest_name' => 'Juan Cortez', 'tax_rate' => 16, 'currency' => 'MXN',
            'exchange_rate' => 18, 'items_json' => json_encode($items), 'delivery_time' => '2 a 3 semanas',
        ];
    }

    public function test_guarda_tiempo_de_entrega_general_y_por_partida(): void
    {
        $this->actingAs($this->admin)->post(route('admin.quotes.store'), $this->payload($this->customer()))->assertRedirect()->assertSessionHasNoErrors();

        $quote = Quote::with('items')->firstOrFail();
        $this->assertSame('2 a 3 semanas', $quote->delivery_time);
        $this->assertSame('Inmediato', $quote->items[0]->delivery_time);
        $this->assertNull($quote->items[1]->delivery_time);

        // El PDF y el detalle lo muestran.
        $this->actingAs($this->admin)->get(route('admin.quotes.show', $quote))->assertOk()->assertSee('2 a 3 semanas')->assertSee('Inmediato');
        $this->actingAs($this->admin)->get(route('admin.quotes.edit', $quote))->assertOk()
            ->assertSee('name="delivery_time"', false)->assertSee('value="2 a 3 semanas"', false)->assertSee('"delivery_time":"Inmediato"', false);
    }

    public function test_editar_actualiza_y_vacio_lo_quita(): void
    {
        $c = $this->customer();
        $this->actingAs($this->admin)->post(route('admin.quotes.store'), $this->payload($c));
        $quote = Quote::firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.quotes.update', $quote), $this->payload($c, ['delivery_time' => '']))->assertRedirect();

        $this->assertNull($quote->fresh()->delivery_time);
        $this->assertSame('Inmediato', $quote->fresh()->items()->orderBy('sort_order')->first()->delivery_time);
    }
}

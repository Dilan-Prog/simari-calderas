<?php

namespace Tests\Feature\QuotesV2;

use App\Support\QuoteCatalogs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Validación de dominio de «Notas para el cliente» y «Notas internas»: caracteres permitidos y largo máximo. */
class NotesValidationTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_acepta_letras_numeros_y_puntuacion_comun(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, [
            'notes' => "Entrega en planta #2 – pago 50 % (anticipo).\n¿Dudas? Llamar a Ñoño: ext. 101 • “urgente”…",
            'internal_notes' => 'Revisar margen con dirección; costo $1,250.00 + IVA = ok',
        ]))->assertSuccessful();
    }

    public function test_rechaza_html_simbolos_raros_y_emojis_con_mensaje_en_espanol(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        foreach (['notes' => 'Hola <b>cliente</b>', 'internal_notes' => 'nota {rara} | ^~ 😀'] as $field => $bad) {
            $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, [$field => $bad]))
                ->assertStatus(422)->assertJsonValidationErrors($field);
            $this->assertStringContainsString('caracteres no permitidos', $r->json("errors.$field.0"));
        }
    }

    public function test_largo_maximo_de_cada_nota(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['notes' => str_repeat('a', QuoteCatalogs::NOTES_MAX + 1)]))
            ->assertStatus(422)->assertJsonValidationErrors('notes');
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['internal_notes' => str_repeat('a', QuoteCatalogs::INTERNAL_NOTES_MAX + 1)]))
            ->assertStatus(422)->assertJsonValidationErrors('internal_notes');
    }
}

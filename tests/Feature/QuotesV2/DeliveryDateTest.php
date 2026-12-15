<?php

namespace Tests\Feature\QuotesV2;

use App\Support\SapDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Condiciones · «Entrega general» como fecha (quotes.delivery_date) y «Entrega rápida» con fechas desde hoy. */
class DeliveryDateTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_guardar_la_entrega_general_como_fecha_sin_tocar_el_texto_anterior(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['delivery_time' => '2 a 3 semanas'], $admin);
        $when = today()->addDays(21)->toDateString();

        $p = $this->payload($q->customer, ['delivery_date' => $when]);
        unset($p['delivery_time']); // la pantalla v2 ya no manda el texto
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $p)->assertOk();
        $q->refresh();
        $this->assertSame($when, $q->delivery_date->toDateString());
        $this->assertSame('2 a 3 semanas', $q->delivery_time);
        $this->assertSame(SapDate::d($when), $q->deliveryLabel());

        // Vacía la limpia; quien no la manda (app móvil / API) no la borra.
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), array_merge($p, ['delivery_date' => '']))->assertOk();
        $this->assertNull($q->fresh()->delivery_date);
        $q->refresh()->forceFill(['delivery_date' => $when])->save();
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer))->assertOk();
        $this->assertSame($when, $q->fresh()->delivery_date->toDateString());

        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), array_merge($p, ['delivery_date' => 'pronto']))->assertStatus(422);
    }

    public function test_condiciones_muestra_fecha_chips_de_fechas_y_el_texto_anterior_como_nota(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['delivery_time' => '4 a 6 semanas', 'delivery_date' => today()->addDays(14)->toDateString()], $admin);
        $html = $this->actingAs($admin)->get(route('admin.quotes-v2.edit', $q))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-sap-dp data-name="delivery_date"/', $html);
        $this->assertStringContainsString('value="' . SapDate::d(today()->addDays(14)) . '"', $html);
        $this->assertStringNotContainsString('name="delivery_time"', $html); // el texto ya no se edita
        $this->assertStringContainsString('Antes: «4 a 6 semanas»', $html);
        foreach (['Hoy' => 0, '+1 semana' => 7, '+2 semanas' => 14, '+3 semanas' => 21, '+4 semanas' => 28, '+6 semanas' => 42] as $label => $days) {
            $this->assertMatchesRegularExpression('/data-set-date="delivery_date" data-days="' . $days . '"[^>]*>' . preg_quote($label, '/') . '</', $html);
        }
        $this->assertStringNotContainsString('data-value="Inmediato"', $html);

        // En Ver (solo lectura) no aparece «Entrega rápida».
        $ver = $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-set-date=', $ver);
        $this->assertStringNotContainsString('Entrega rápida</span>', $ver);
    }

    public function test_pdf_y_vista_usan_la_fecha_y_las_anteriores_su_texto(): void
    {
        $admin = $this->makeAdmin();
        $con = $this->makeQuote(['delivery_date' => '2027-02-15'], $admin);
        $html = view('admin.quotes.pdf', ['quote' => $con->load('items', 'createdBy', 'customer', 'servicePage')])->render();
        $this->assertStringContainsString('Fecha de entrega', $html);
        $this->assertStringContainsString('15/02/2027', $html);

        $vieja = $this->makeQuote(['delivery_time' => '2 a 3 semanas'], $admin);
        $html = view('admin.quotes.pdf_v2', ['quote' => $vieja->load('items', 'createdBy', 'customer', 'servicePage')])->render();
        $this->assertStringContainsString('Tiempo de entrega', $html);
        $this->assertStringContainsString('2 a 3 semanas', $html);
    }

    public function test_crear_acepta_delivery_date_del_embudo(): void
    {
        $admin = $this->makeAdmin();
        $f = today()->addDays(10);
        foreach ([$f->format('d/m/Y'), $f->toDateString()] as $in) {
            $q = $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['delivery_date' => $in]))->assertOk()->viewData('doc')['quote'];
            $this->assertSame($f->toDateString(), $q['delivery_date']);
        }
        foreach ([today()->subDay()->format('d/m/Y'), '31/02/2027', '2 a 3 semanas'] as $bad) {
            $q = $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['delivery_date' => $bad]))->assertOk()->viewData('doc')['quote'];
            $this->assertArrayNotHasKey('delivery_date', $q);
        }
    }
}

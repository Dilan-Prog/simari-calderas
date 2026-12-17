<?php

namespace Tests\Feature\QuotesV2;

use App\Models\QuoteWarranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Catálogo de garantías desde la F4 «Garantía» de Cotizaciones v2: listar, crear, editar, activar/desactivar. */
class WarrantyCatalogTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_la_f4_lista_las_garantias_sembradas_en_orden(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'warranties'))->assertOk();

        $expected = array_values(\App\Support\QuoteCatalogs::WARRANTIES);
        $this->assertSame(['15 días', '1 mes', '2 meses'], array_slice($expected, 0, 3));
        $this->assertSame(['24 meses', 'Sin garantía'], array_slice($expected, -2));
        $this->assertSame($expected, array_column($r->json('rows'), 'id'));
        $this->assertSame(array_column($r->json('rows'), 'id'), array_column($r->json('rows'), 'label'));
        $this->assertNotNull($r->json('createUrl'));
        $this->assertNotNull($r->json('editUrl'));
        $this->assertNotNull($r->json('toggleUrl'));
        $this->assertNotEmpty($r->json('createFields'));
    }

    public function test_crear_editar_y_desactivar_una_garantia(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => '  36   meses '])->assertCreated();
        $this->assertSame('36 meses', $r->json('row.id'));
        $this->assertFalse($r->json('row.inactive'));

        // Duplicado sin importar mayúsculas.
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => 'SIN GARANTÍA'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => ''])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => str_repeat('x', 61)])->assertStatus(422);

        // Editar: la URL de la ayuda lleva el texto de la fila en lugar del 0.
        $editUrl = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'warranties'))->json('editUrl');
        $this->actingAs($admin)->putJson(preg_replace('#/0$#', '/' . rawurlencode('36 meses'), $editUrl), ['name' => '36 meses (extendida)'])
            ->assertOk()->assertJsonPath('row.id', '36 meses (extendida)');
        $this->assertTrue(QuoteWarranty::where('name', '36 meses (extendida)')->exists());
        // Mismo nombre con otra capitalización sobre sí misma: permitido.
        $this->actingAs($admin)->putJson(route('admin.quotes-v2.warranties.update', '36 meses (extendida)'), ['name' => '36 Meses (extendida)'])->assertOk();

        // Desactivar: sigue en la lista, en gris, al final.
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.toggle', '6 meses'))->assertOk()->assertJsonPath('row.inactive', true);
        $rows = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'warranties'))->json('rows'));
        $six = $rows->firstWhere('id', '6 meses');
        $this->assertTrue($six['inactive']);
        $this->assertSame('Inactivo', $six['status']);
        $this->assertSame('6 meses', $rows->last()['id']);
        $this->assertNotContains('6 meses', QuoteWarranty::activeNames());

        // Reactivar (también por id numérico).
        $id = QuoteWarranty::where('name', '6 meses')->value('id');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.toggle', $id))->assertOk()->assertJsonPath('row.inactive', false);
    }

    public function test_renombrar_o_desactivar_no_cambia_las_cotizaciones(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['warranty' => '18 meses'], $admin);

        $this->actingAs($admin)->putJson(route('admin.quotes-v2.warranties.update', '18 meses'), ['name' => '18 meses en sitio'])->assertOk();
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.toggle', '18 meses en sitio'))->assertOk();

        $this->assertSame('18 meses', $q->fresh()->warranty);
    }

    public function test_una_cotizacion_se_guarda_con_una_garantia_nueva(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => '5 años en cuerpo de presión'])->assertCreated();

        $c = $this->makeCustomer();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['warranty' => '5 años en cuerpo de presión']));
        $r->assertSuccessful();
        $this->assertSame('5 años en cuerpo de presión', \App\Models\Quote::latest('id')->first()->warranty);
    }

    public function test_sin_permiso_de_crear_o_editar_cotizaciones_no_se_administran(): void
    {
        $u = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view']]);
        $this->actingAs($u)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => '36 meses'])->assertForbidden();
        $this->actingAs($u)->putJson(route('admin.quotes-v2.warranties.update', '12 meses'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.quotes-v2.warranties.toggle', '12 meses'))->assertForbidden();

        $r = $this->actingAs($u)->getJson(route('admin.quotes-v2.f4', 'warranties'))->assertOk();
        $this->assertCount(count(\App\Support\QuoteCatalogs::WARRANTIES), $r->json('rows'));
        $this->assertNull($r->json('createUrl'));
        $this->assertNull($r->json('editUrl'));
        $this->assertNull($r->json('toggleUrl'));

        // Con permiso de editar cotizaciones sí puede.
        $editor = $this->userWith([['quotes', 'view'], ['quotes', 'edit'], ['quotes-v2', 'view']], 'Editor');
        $this->actingAs($editor)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => '36 meses'])->assertCreated();
    }

    public function test_solo_se_eliminan_las_garantias_creadas_y_las_cotizaciones_conservan_el_texto(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.warranties.store'), ['name' => '9 semanas'])->assertCreated();
        $q = $this->makeQuote(['warranty' => '9 semanas'], $admin);

        $rows = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'warranties'))->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame('Creada', $rows['9 semanas']['origin']);
        $this->assertArrayNotHasKey('inUse', $rows['9 semanas']);
        $this->assertSame('Estándar', $rows['12 meses']['origin']);
        $this->assertNotEmpty($rows['12 meses']['inUse']);

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.warranties.destroy', '12 meses'))->assertStatus(422);
        $this->assertTrue(QuoteWarranty::where('name', '12 meses')->exists());

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.warranties.destroy', '9 semanas'))->assertOk()->assertJson(['deleted' => true]);
        $this->assertFalse(QuoteWarranty::where('name', '9 semanas')->exists());
        $this->assertSame('9 semanas', $q->fresh()->warranty);
    }
}

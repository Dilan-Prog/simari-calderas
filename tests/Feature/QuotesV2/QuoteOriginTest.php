<?php

namespace Tests\Feature\QuotesV2;

use App\Models\QuoteOrigin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Origen de la cotización (pestaña Seguimiento): lupa con Crear / Editar / Activar / Eliminar y guardado en la cotización. */
class QuoteOriginTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_la_lupa_lista_los_origenes_sembrados_con_id_org(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'quote-origins'))->assertOk();
        $rows = collect($r->json('rows'));

        $this->assertSame('Tienda en línea', $rows->first()['name']);
        $this->assertSame('E-commerce', $rows->first()['group']);
        $this->assertMatchesRegularExpression('/^ORG-\d{3}$/', $rows->first()['code']);
        $this->assertSame($rows->first()['code'] . ' · Tienda en línea', $rows->first()['label']);
        // La inactiva (Expo / feria) va al final.
        $this->assertSame('Expo / feria', $rows->last()['name']);
        $this->assertTrue($rows->last()['inactive']);
        $this->assertSame(['code', 'name', 'group', 'description', 'quotes', 'status'], array_column($r->json('columns'), 'key'));
        foreach (['createUrl', 'editUrl', 'toggleUrl', 'deleteUrl', 'createFields', 'editFields'] as $k) {
            $this->assertNotEmpty($r->json($k), $k);
        }
    }

    public function test_crear_editar_desactivar_y_eliminar_un_origen(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.origins.store'), ['name' => '  TikTok   Ads ', 'group' => 'Pagado', 'description' => 'Campañas de TikTok'])->assertCreated();
        $id = $r->json('row.id');
        $this->assertSame('TikTok Ads', $r->json('row.name'));
        $this->assertSame(sprintf('ORG-%03d', $id), $r->json('row.code'));

        // Duplicado sin importar mayúsculas, grupo fuera de la lista, nombre vacío.
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.origins.store'), ['name' => 'tiktok ads', 'group' => 'Pagado'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.origins.store'), ['name' => 'Radio', 'group' => 'Otro'])->assertStatus(422)->assertJsonValidationErrors('group');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.origins.store'), ['name' => '', 'group' => 'Directo'])->assertStatus(422);

        $this->actingAs($admin)->putJson(route('admin.quotes-v2.origins.update', $id), ['name' => 'TikTok', 'group' => 'Pagado', 'description' => ''])
            ->assertOk()->assertJsonPath('row.name', 'TikTok');
        $this->assertNull(QuoteOrigin::find($id)->description);

        $this->actingAs($admin)->postJson(route('admin.quotes-v2.origins.toggle', $id))->assertOk()->assertJsonPath('row.inactive', true);
        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.origins.destroy', $id))->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(QuoteOrigin::find($id));
    }

    public function test_un_origen_con_cotizaciones_no_se_elimina(): void
    {
        $admin = $this->makeAdmin();
        $o = QuoteOrigin::where('name', 'WhatsApp orgánico')->firstOrFail();
        $this->makeQuote(['quote_origin_id' => $o->id], $admin);

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.origins.destroy', $o->id))->assertStatus(422)->assertJsonPath('deleted', false);
        $this->assertNotNull($o->fresh());
        $row = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'quote-origins'))->json('rows'))->firstWhere('id', $o->id);
        $this->assertSame(1, $row['quotes']);
        $this->assertStringContainsString('solo desactivar', $row['inUse']);
    }

    public function test_guardar_la_cotizacion_con_origen_registra_quien_y_cuando(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $o = QuoteOrigin::where('name', 'Google Ads')->firstOrFail();

        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['quote_origin_id' => $o->id]))->assertOk();
        $q->refresh();
        $this->assertSame($o->id, (int) $q->quote_origin_id);
        $this->assertSame($admin->id, (int) $q->quote_origin_set_by);
        $this->assertNotNull($q->quote_origin_set_at);

        // La pestaña Seguimiento muestra la tarjeta con su ID y grupo.
        $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertOk()
            ->assertSee('Origen de la cotización')->assertSee($o->code)->assertSee('Pagado');

        // Un id que no existe se rechaza; vacío lo limpia.
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['quote_origin_id' => 99999]))->assertStatus(422);
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['quote_origin_id' => '']))->assertOk();
        $this->assertNull($q->fresh()->quote_origin_id);
        $this->assertNull($q->fresh()->quote_origin_set_by);
    }

    public function test_sin_permiso_de_editar_cotizaciones_no_administra_origenes(): void
    {
        $viewer = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view']]);
        $r = $this->actingAs($viewer)->getJson(route('admin.quotes-v2.f4', 'quote-origins'))->assertOk();
        $this->assertNull($r->json('createUrl'));
        $this->actingAs($viewer)->postJson(route('admin.quotes-v2.origins.store'), ['name' => 'X', 'group' => 'Directo'])->assertForbidden();
    }

    public function test_la_cotizacion_toma_el_llego_por_del_cliente(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeQuote([], $admin)->customer;
        $new = fn (array $extra = []) => \App\Models\Quote::findOrFail($this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, $extra))->assertSuccessful()->json('id'));
        $ctx = fn () => $this->actingAs($admin)->getJson(route('admin.quotes-v2.customer-context', $c))->assertOk()->json('origin');

        $this->assertNull($ctx());
        $this->assertNull($new()->quote_origin_id);

        $c->forceFill(['channel' => 'google_organico'])->save();
        $this->assertSame('Google orgánico', $ctx()['name']);
        $q = $new(['quote_origin_id' => '']);
        $this->assertSame(['Google orgánico', $admin->id], [$q->origin->name, (int) $q->quote_origin_set_by]);
        $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['customer_id' => $c->id]))->assertOk()->assertSee($q->origin->label());

        // Lo elegido a mano manda, y corregir después al cliente no cambia lo ya cotizado.
        $ads = QuoteOrigin::where('channel', 'google_ads')->firstOrFail();
        $this->assertSame($ads->id, (int) $new(['quote_origin_id' => $ads->id])->quote_origin_id);

        // Opción agregada por el equipo: reusa el origen del mismo nombre; una nueva se agrega una sola vez.
        $key = \App\Support\TrafficChannel::saveOption(null, 'Cliente Existente');
        $c->forceFill(['channel' => $key])->save();
        $this->assertSame('Cliente Existente', $ctx()['name']);
        $this->assertSame(1, QuoteOrigin::whereRaw('LOWER(name) = ?', ['cliente existente'])->count());
        $c->forceFill(['channel' => 'google_maps'])->save();
        $this->assertSame($ctx()['id'], $ctx()['id']);
        $this->assertSame(['Google Maps', 'Orgánico'], [$ctx()['name'], $ctx()['group']]);
        $this->assertSame('Google orgánico', $q->fresh()->origin->name);
    }

    public function test_la_lista_muestra_filtra_y_ordena_por_llego_por(): void
    {
        $admin = $this->makeAdmin();
        $old = $this->makeQuote([], $admin); // de antes: sin origen guardado
        $old->customer->forceFill(['channel' => 'google_organico'])->save();
        $ads = $this->makeQuote(['quote_origin_id' => QuoteOrigin::where('channel', 'google_ads')->value('id')], $admin);
        $wa = $this->makeQuote(['quote_origin_id' => QuoteOrigin::where('channel', 'whatsapp')->value('id')], $admin);
        $rows = fn (array $p) => array_column($this->actingAs($admin)->getJson(route('admin.quotes-v2.data', $p))->assertOk()->json('rows'), 'origin', 'id');

        $this->assertSame([$ads->id => 'Google Ads', $old->id => 'Google orgánico', $wa->id => 'WhatsApp orgánico'], $rows(['sort_col' => 'origin', 'sort_dir' => 'asc']));
        $this->assertSame([$wa->id, $old->id, $ads->id], array_keys($rows(['sort_col' => 'origin', 'sort_dir' => 'desc'])));
        $this->assertEqualsCanonicalizing([$ads->id, $old->id], array_keys($rows(['cf' => ['origin' => 'google']])));
        $this->assertSame([$wa->id], array_keys($rows(['cf' => ['origin' => 'whats']])));
        $this->assertSame([], $rows(['cf' => ['origin' => 'no existe']]));
    }

    public function test_sin_la_migracion_se_puede_cotizar_igual(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeQuote([], $admin)->customer;
        $c->forceFill(['channel' => 'google_ads'])->save();
        // El DDL cierra la transacción de la prueba: la siguiente vuelve a migrar desde cero.
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        (require database_path('migrations/2026_12_18_100000_create_quote_origins_table.php'))->down();

        $this->actingAs($admin)->get(route('admin.quotes-v2.create', ['customer_id' => $c->id]))->assertOk()->assertDontSee('Origen de la cotización</span>', false);
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['quote_origin_id' => '']))->assertSuccessful();
        $this->assertSame('Google Ads', $this->getJson(route('admin.quotes-v2.data', ['sort_col' => 'origin', 'cf' => ['origin' => 'google']]))->assertOk()->json('rows.0.origin'));
    }
}

<?php

namespace Tests\Feature\DealsV2;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Negocios v2 — Papelera: lista, Restaurar y «Eliminar definitivamente» (escribiendo el folio). */
class TrashTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
    }

    public function test_pagina_y_datos_de_la_papelera(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $customer = $this->makeCustomer(['company' => 'Lácteos del Bajío']);
        $gone = $this->makeDeal($p, $s[1], ['name' => 'Reemplazo de caldera', 'customer_id' => $customer->id, 'amount' => 1486200]);
        $alive = $this->makeDeal($p, $s[0], ['name' => 'Sigue vivo']);
        $this->actingAs($admin);
        $gone->delete();

        $this->get(route('admin.deals-v2.trash'))->assertOk()->assertSee('Papelera de negocios')
            ->assertSee('js/admin/sap/deals-delete.js', false)->assertSee('js/admin/sap/deals-trash.js', false)->assertSee('dealsV2DeleteConfig', false);

        $res = $this->getJson(route('admin.deals-v2.trash.data'));
        $res->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'rows');
        $row = $res->json('rows.0');
        $this->assertSame($gone->folio, $row['folio']);
        $this->assertSame('Reemplazo de caldera', $row['name']);
        $this->assertSame('Lácteos del Bajío', $row['customer']);
        $this->assertEquals(1486200, $row['amount']);
        $this->assertSame('Mariana Reyes', $row['deleted_by']);
        $this->assertSame(30, $row['days_left']);
        $this->assertNotContains($alive->folio, collect($res->json('rows'))->pluck('folio'));
    }

    public function test_restaurar_regresa_el_negocio(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->actingAs($admin);
        $deal->delete();

        $this->postJson(route('admin.deals-v2.trash.restore'), ['ids' => [$deal->id]])->assertOk()->assertJsonPath('count', 1);

        $this->assertNotNull(Deal::find($deal->id));
    }

    public function test_eliminar_definitivamente_con_folio_equivocado_da_422(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->actingAs($admin);
        $deal->delete();

        $this->postJson(route('admin.deals-v2.trash.purge'), ['ids' => [$deal->id], 'confirm' => 'NEG-0000-9999'])->assertStatus(422);
        $this->postJson(route('admin.deals-v2.trash.purge'), ['ids' => [$deal->id]])->assertStatus(422);

        $this->assertNotNull(Deal::withTrashed()->find($deal->id));
    }

    public function test_eliminar_definitivamente_sin_permiso_da_403(): void
    {
        $user = $this->userWith([['deals', 'view'], ['deals', 'edit'], ['deals-v2', 'view']]);
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $deal->delete();

        $this->actingAs($user)->postJson(route('admin.deals-v2.trash.purge'), ['ids' => [$deal->id], 'confirm' => $deal->folio])->assertStatus(403);
        $this->assertNotNull(Deal::withTrashed()->find($deal->id));
    }

    public function test_eliminar_definitivamente_desliga_tareas_y_quita_enlaces_de_cotizaciones(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $quote = Quote::create([
            'quote_number' => 'COT-2026-0001', 'status' => 'sent', 'created_by_user_id' => $admin->id,
            'guest_name' => 'Carlos', 'total' => 10, 'currency' => 'MXN',
        ]);
        $deal->quotes()->attach($quote->id);
        $lead = Lead::create(['contact_name' => 'Gabriela', 'deal_id' => $deal->id]);
        $task = Task::create(['title' => 'Llamar', 'status' => 'open', 'taskable_type' => Deal::class, 'taskable_id' => $deal->id]);
        $this->actingAs($admin);
        $deal->delete();

        // Revisión previa: avisa que los enlaces con cotizaciones se quitan.
        $deps = $this->getJson(route('admin.deals-v2.dependencies', ['ids' => [$deal->id], 'papelera' => 1]));
        $deps->assertOk();
        $q = collect($deps->json('deals.0.warnings'))->firstWhere('type', 'quotes');
        $this->assertStringContainsString('se quitan', $q['label']);

        $this->postJson(route('admin.deals-v2.trash.purge'), ['ids' => [$deal->id], 'confirm' => strtolower($deal->folio)])
            ->assertOk()->assertJsonPath('count', 1);

        $this->assertNull(Deal::withTrashed()->find($deal->id));
        $this->assertNull($task->fresh()->taskable_id);
        $this->assertNotNull(Quote::find($quote->id), 'La cotización se conserva');
        $this->assertSame(0, DB::table('deal_quote')->where('quote_id', $quote->id)->count());
        $this->assertNull($lead->fresh()->deal_id);
    }

    public function test_purga_solo_borra_negocios_que_estan_en_la_papelera(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($admin)->postJson(route('admin.deals-v2.trash.purge'), ['ids' => [$deal->id], 'confirm' => $deal->folio])->assertStatus(422);
        $this->assertNotNull(Deal::find($deal->id));
    }

    public function test_papelera_da_404_con_el_interruptor_apagado(): void
    {
        Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();

        $this->actingAs($this->makeAdmin())->get(route('admin.deals-v2.trash'))->assertNotFound();
    }
}

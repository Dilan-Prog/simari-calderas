<?php

namespace Tests\Feature\DealsV2;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\Task;
use App\Models\User;
use App\Services\Deals\DealDependencies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negocios v2 — Eliminar: «Dónde se usa» (solo avisos, nada bloquea), mandar a la papelera
 * (borrado lógico con deleted_by y bitácora) y «Deshacer».
 */
class DeleteTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
    }

    private function quote(User $by, string $number): Quote
    {
        return Quote::create([
            'quote_number' => $number, 'status' => 'sent', 'created_by_user_id' => $by->id,
            'guest_name' => 'Carlos', 'guest_email' => 'carlos@example.com', 'total' => 1000, 'currency' => 'MXN',
        ]);
    }

    public function test_dependencias_lista_cotizaciones_lead_y_tareas_como_avisos(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1], ['name' => 'Reemplazo de caldera planta 2']);
        $other = $this->makeDeal($p, $s[0], ['name' => 'Otro']);
        $deal->quotes()->attach([$this->quote($admin, 'COT-2026-0418')->id, $this->quote($admin, 'COT-2026-0410')->id]);
        $lead = Lead::create(['contact_name' => 'Gabriela Ortiz Ramírez', 'deal_id' => $deal->id]);
        $deal->update(['lead_id' => $lead->id]);
        $other->update(['lead_id' => $lead->id]);
        Task::create(['title' => 'Llamar', 'status' => 'open', 'taskable_type' => Deal::class, 'taskable_id' => $deal->id]);
        Task::create(['title' => 'Hecha', 'status' => 'closed', 'taskable_type' => Deal::class, 'taskable_id' => $deal->id]);

        $res = $this->actingAs($admin)->getJson(route('admin.deals-v2.dependencies', ['ids' => [$deal->id, $other->id]]));

        $res->assertOk()->assertJsonPath('summary.total', 2)->assertJsonPath('summary.blocked', 0);
        $row = collect($res->json('deals'))->firstWhere('id', $deal->id);
        $this->assertSame($deal->folio, $row['folio']);
        $this->assertSame([], $row['blockers']);
        $types = collect($row['warnings'])->pluck('type')->all();
        $this->assertContains('quotes', $types);
        $this->assertContains('lead', $types);
        $this->assertContains('tasks', $types);
        $quotes = collect($row['warnings'])->firstWhere('type', 'quotes');
        $this->assertSame(2, $quotes['count']);
        $this->assertStringContainsString('COT-2026-0418', $quotes['label']);
        $this->assertStringContainsString('se conservan', $quotes['label']);
        $leadW = collect($row['warnings'])->firstWhere('type', 'lead');
        $this->assertStringContainsString('Gabriela Ortiz Ramírez', $leadW['label']);
        $this->assertStringContainsString('1 negocio', $leadW['effect'], 'Dice que el lead conserva sus otros negocios');
        $this->assertSame(1, collect($row['warnings'])->firstWhere('type', 'tasks')['count'], 'Solo cuenta las tareas abiertas');
        $this->assertFalse(collect($row['warnings'])->contains(fn ($w) => ! empty($w['blocks'])));
    }

    public function test_servicio_de_dependencias_devuelve_lista_vacia_sin_ligas(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $out = app(DealDependencies::class)->for(collect([$deal]));

        $this->assertSame([], $out[$deal->id]);
    }

    public function test_eliminar_sin_permiso_deals_delete_da_403(): void
    {
        $user = $this->userWith([['deals', 'view'], ['deals', 'edit'], ['deals-v2', 'view']]);
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($user)->postJson(route('admin.deals-v2.destroy'), ['ids' => [$deal->id]])->assertStatus(403);
        $this->assertNull($deal->fresh()->deleted_at);
    }

    public function test_eliminar_manda_a_la_papelera_con_deleted_by_y_bitacora(): void
    {
        $user = $this->userWith([['deals', 'view'], ['deals', 'delete'], ['deals-v2', 'view']]);
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[0]);
        $b = $this->makeDeal($p, $s[1]);
        $keep = $this->makeDeal($p, $s[1]);

        $res = $this->actingAs($user)->postJson(route('admin.deals-v2.destroy'), ['ids' => [$a->id, $b->id]]);

        $res->assertOk()->assertJsonPath('count', 2);
        $this->assertStringContainsString('enviados a la papelera', $res->json('message'));
        foreach ([$a, $b] as $d) {
            $t = Deal::withTrashed()->find($d->id);
            $this->assertNotNull($t->deleted_at);
            $this->assertSame($user->id, (int) $t->deleted_by);
            $this->assertTrue(SystemLog::where('entity_type', 'deal')->where('entity_id', $d->id)->where('action', 'deleted')->exists());
        }
        $this->assertNull($keep->fresh()->deleted_at);
    }

    public function test_deshacer_restaura_lo_recien_eliminado_por_el_mismo_usuario(): void
    {
        $user = $this->userWith([['deals', 'view'], ['deals', 'delete'], ['deals-v2', 'view']]);
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[0]);
        $this->actingAs($user)->postJson(route('admin.deals-v2.destroy'), ['ids' => [$a->id]])->assertOk();

        $res = $this->actingAs($user)->postJson(route('admin.deals-v2.undo'), ['ids' => [$a->id]]);

        $res->assertOk()->assertJsonPath('count', 1);
        $fresh = $a->fresh();
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->deleted_by);
    }

    public function test_deshacer_no_restaura_lo_que_elimino_otro_usuario(): void
    {
        $user = $this->userWith([['deals', 'view'], ['deals', 'delete'], ['deals-v2', 'view']]);
        $other = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[0]);
        $this->actingAs($other)->postJson(route('admin.deals-v2.destroy'), ['ids' => [$a->id]])->assertOk();

        $this->actingAs($user)->postJson(route('admin.deals-v2.undo'), ['ids' => [$a->id]])->assertStatus(410);
        $this->assertNull(Deal::find($a->id));
    }

    public function test_rutas_dan_404_con_el_interruptor_apagado(): void
    {
        Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($admin)->getJson(route('admin.deals-v2.dependencies', ['ids' => [$deal->id]]))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.deals-v2.destroy'), ['ids' => [$deal->id]])->assertNotFound();
        $this->assertNull($deal->fresh()->deleted_at);
    }
}

<?php

namespace Tests\Feature\DealsV2;

use App\Models\DealStageHistory;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Negocios v2 — acciones de la Vista general: mover etapa, Ganado/Perdido y acciones en lote. */
class ActionsTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
    }

    public function test_mover_de_etapa_registra_historial_y_responde_el_negocio(): void
    {
        [$p, $s] = $this->makePipeline();
        $d = $this->makeDeal($p, $s[0], ['amount' => 100000]);
        $admin = $this->makeAdmin();

        $res = $this->actingAs($admin)->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $s[1]->id])->assertOk();

        $this->assertSame($s[1]->id, $d->fresh()->pipeline_stage_id);
        $this->assertTrue(DealStageHistory::where('deal_id', $d->id)->where('from_stage_id', $s[0]->id)->where('to_stage_id', $s[1]->id)->where('moved_by', $admin->id)->exists());
        $this->assertSame($s[0]->id, $res->json('previous_stage_id'));
        $this->assertSame($s[1]->id, $res->json('deal.stage_id'));
        $this->assertStringContainsString($d->folio . ' pasó a «Propuesta» · probabilidad 50 % · ponderado $50,000', $res->json('message'));
    }

    public function test_mover_a_una_etapa_que_exige_monto_responde_422_con_el_mensaje(): void
    {
        [$p, $s] = $this->makePipeline();
        $s[1]->update(['required_fields' => ['amount']]);
        $d = $this->makeDeal($p, $s[0], ['amount' => 0]);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $s[1]->id])->assertStatus(422);

        $this->assertStringContainsString('la etapa exige el campo Monto', $res->json('message'));
        $this->assertSame($s[0]->id, $d->fresh()->pipeline_stage_id);
    }

    public function test_mover_sin_permiso_de_editar_responde_403(): void
    {
        [$p, $s] = $this->makePipeline();
        $d = $this->makeDeal($p, $s[0]);
        $u = $this->userWith([['deals', 'view'], ['deals-v2', 'view']]);

        $this->actingAs($u)->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $s[1]->id])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.deals-v2.close'), ['ids' => [$d->id], 'result' => 'won'])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$d->id], 'action' => 'move_stage', 'stage_id' => $s[1]->id])->assertForbidden();
        $this->assertSame($s[0]->id, $d->fresh()->pipeline_stage_id);
    }

    public function test_mover_a_otro_pipeline_o_a_cierre_se_rechaza(): void
    {
        [$p, $s] = $this->makePipeline('A');
        [, $sb] = $this->makePipeline('B');
        $d = $this->makeDeal($p, $s[0]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $sb[1]->id])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $s[4]->id])->assertStatus(422);
        $this->assertSame($s[0]->id, $d->fresh()->pipeline_stage_id);
    }

    public function test_mover_avisa_cuando_la_etapa_rebasa_su_limite_wip(): void
    {
        [$p, $s] = $this->makePipeline();
        $s[1]->update(['wip_limit' => 1]);
        $this->makeDeal($p, $s[1]);
        $d = $this->makeDeal($p, $s[0]);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.deals-v2.move', $d), ['to_stage_id' => $s[1]->id])->assertOk();

        $this->assertTrue($res->json('wip.over'));
        $this->assertSame('warn', $res->json('tone'));
        $this->assertStringContainsString('«Propuesta» rebasa su límite WIP (2/1)', $res->json('message'));
    }

    public function test_perdido_sin_motivo_o_con_motivo_fuera_de_lista_responde_422(): void
    {
        [$p, $s] = $this->makePipeline();
        $d = $this->makeDeal($p, $s[1]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.deals-v2.close'), ['ids' => [$d->id], 'result' => 'lost'])
            ->assertStatus(422)->assertJsonValidationErrors('lost_reason');
        $this->actingAs($admin)->postJson(route('admin.deals-v2.close'), ['ids' => [$d->id], 'result' => 'lost', 'lost_reason' => 'Porque sí'])
            ->assertStatus(422)->assertJsonValidationErrors('lost_reason');
        $this->assertSame('open', $d->fresh()->status);
    }

    public function test_perdido_con_motivo_pasa_a_la_etapa_perdida_con_historial_y_notas(): void
    {
        [$p, $s] = $this->makePipeline();
        $d = $this->makeDeal($p, $s[1], ['notes' => 'Cliente nuevo']);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.deals-v2.close'), [
            'ids' => [$d->id], 'result' => 'lost', 'lost_reason' => 'Precio', 'notes' => 'Eligieron un equipo menor',
        ])->assertOk();

        $d->refresh();
        $this->assertSame('lost', $d->status);
        $this->assertSame($s[4]->id, $d->pipeline_stage_id);
        $this->assertSame('Precio', $d->lost_reason);
        $this->assertNotNull($d->closed_at);
        $this->assertStringContainsString('Cliente nuevo', $d->notes);
        $this->assertStringContainsString('Eligieron un equipo menor', $d->notes);
        $this->assertTrue(DealStageHistory::where('deal_id', $d->id)->where('to_stage_id', $s[4]->id)->exists());
        $this->assertStringContainsString('marcado como perdido · motivo: Precio', $res->json('message'));
        $this->assertSame([$d->id => $s[1]->id], array_map('intval', $res->json('previous')));
    }

    public function test_ganado_en_lote_mueve_a_la_etapa_ganada_y_omite_los_ya_cerrados(): void
    {
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[0]);
        $b = $this->makeDeal($p, $s[2]);
        $lost = $this->makeDeal($p, $s[4], ['closed_at' => now(), 'lost_reason' => 'Precio']);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.deals-v2.close'), ['ids' => [$a->id, $b->id, $lost->id], 'result' => 'won'])->assertOk();

        foreach ([$a, $b] as $d) {
            $this->assertSame('won', $d->fresh()->status);
            $this->assertSame($s[3]->id, $d->fresh()->pipeline_stage_id);
        }
        $this->assertSame('lost', $lost->fresh()->status);
        $this->assertSame(2, $res->json('closed'));
    }

    public function test_lote_mover_asignar_y_etiquetas(): void
    {
        [$p, $s] = $this->makePipeline();
        $s[1]->update(['required_fields' => ['amount']]);
        $a = $this->makeDeal($p, $s[0], ['amount' => 1000]);
        $b = $this->makeDeal($p, $s[0], ['amount' => 0]);
        $admin = $this->makeAdmin();
        $owner = $this->makeUser($admin->role, 'Jorge', 'Castañeda');
        $tag = Tag::create(['name' => 'Urgente']);

        $res = $this->actingAs($admin)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'move_stage', 'stage_id' => $s[1]->id])->assertOk();
        $this->assertSame($s[1]->id, $a->fresh()->pipeline_stage_id);
        $this->assertSame($s[0]->id, $b->fresh()->pipeline_stage_id);
        $this->assertSame(1, $res->json('affected'));
        $this->assertStringContainsString('sin mover ' . $b->folio . ': falta Monto', $res->json('message'));

        $res = $this->actingAs($admin)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'assign_owner', 'owner_id' => $owner->id])->assertOk();
        $this->assertSame($owner->id, $a->fresh()->owner_id);
        $this->assertSame($owner->id, $b->fresh()->owner_id);
        $this->assertStringContainsString('2 negocios asignados a Jorge Castañeda', $res->json('message'));
        $this->assertNotNull($res->json('previous'));

        // «Deshacer» de una asignación: owner_id null deja el negocio sin responsable.
        $this->actingAs($admin)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$b->id], 'action' => 'assign_owner', 'owner_id' => null])->assertOk();
        $this->assertNull($b->fresh()->owner_id);

        $this->actingAs($admin)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$a->id], 'action' => 'add_tag', 'tag_id' => $tag->id])->assertOk();
        $this->assertTrue($a->fresh()->tags->contains($tag->id));
        $this->actingAs($admin)->postJson(route('admin.deals-v2.bulk'), ['ids' => [$a->id], 'action' => 'remove_tag', 'tag_id' => $tag->id])->assertOk();
        $this->assertFalse($a->fresh()->tags->contains($tag->id));
    }
}

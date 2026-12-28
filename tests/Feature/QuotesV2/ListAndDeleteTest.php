<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Quote;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vista general (ALV): datos, filtros, KPIs, celdas editables, lote y el diálogo Eliminar (cancelar / vencer / deshacer). */
class ListAndDeleteTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_datos_filtros_y_kpis(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeQuote(['status' => 'sent', 'guest_company' => 'Hotel Pacífico'], $admin);
        $b = $this->makeQuote(['status' => 'accepted'], $admin);
        $c = $this->makeQuote(['status' => 'draft', 'valid_until' => now()->subDays(3)->toDateString()], $admin);

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.data'))->assertOk();
        $r->assertJsonPath('total', 3)->assertJsonStructure(['rows' => [['id', 'quote_number', 'status_label', 'follow_up', 'urls']], 'totals', 'kpis']);
        $this->assertSame(1, $r->json('kpis.sent'));
        $this->assertSame(1, $r->json('kpis.accepted'));
        $this->assertSame(1, $r->json('kpis.expired'));

        $this->actingAs($admin)->getJson(route('admin.quotes-v2.data', ['status' => 'sent']))->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $a->id);
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.data', ['q' => 'Pacífico']))->assertJsonPath('total', 1);
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.data', ['kpi' => 'expired']))->assertJsonPath('rows.0.id', $c->id);
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.data', ['sort_col' => 'quote_number', 'sort_dir' => 'asc']))->assertJsonPath('rows.0.id', $a->id);
    }

    public function test_filtro_seguimiento_toca_hoy_al_dia_y_pendiente(): void
    {
        $admin = $this->makeAdmin();
        $lead = fn () => \App\Models\Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_email' => uniqid() . '@b.test', 'contact_name' => 'A', 'last_activity_at' => now()]);
        $task = fn ($l, $due) => \App\Models\Task::create(['taskable_type' => \App\Models\Lead::class, 'taskable_id' => $l->id, 'title' => 'Llamar', 'due_at' => $due, 'status' => 'open']);
        $l1 = $lead(); $task($l1, now()->setTime(18, 0));
        $l2 = $lead(); $task($l2, now()->addDays(3));
        $l3 = $lead(); $task($l3, now()->subDays(2));
        $hoy = $this->makeQuote(['status' => 'sent', 'lead_id' => $l1->id], $admin);
        $aldia = $this->makeQuote(['status' => 'sent', 'lead_id' => $l2->id], $admin);
        $vencida = $this->makeQuote(['status' => 'sent', 'lead_id' => $l3->id], $admin);
        $sinLead = $this->makeQuote(['status' => 'sent'], $admin);

        $ids = fn ($f) => collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.data', ['follow_up' => $f]))->assertOk()->json('rows'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$hoy->id], $ids('today'));
        $this->assertSame([$aldia->id], $ids('ok'));
        $this->assertSame(collect([$vencida->id, $sinLead->id])->sort()->values()->all(), $ids('pending'));
    }

    public function test_seguimiento_no_cuenta_el_aviso_de_lead_nuevo_y_dar_seguimiento_lo_pone_al_dia(): void
    {
        $admin = $this->makeAdmin();
        $lead = \App\Models\Lead::create(['source' => 'whatsapp', 'status' => 'contactado', 'contact_name' => 'A', 'last_activity_at' => now()]);
        $task = fn ($title, $due) => \App\Models\Task::create(['taskable_type' => \App\Models\Lead::class, 'taskable_id' => $lead->id, 'title' => $title, 'due_at' => $due, 'status' => 'open']);
        $a = $this->makeQuote(['status' => 'sent', 'lead_id' => $lead->id], $admin);
        $b = $this->makeQuote(['status' => 'sent', 'lead_id' => $lead->id], $admin);
        $aviso = $task('Llegó un lead nuevo por WhatsApp: A', now()->subDays(20));
        $state = function () use ($admin) {
            $rows = fn ($p = []) => collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.data', $p))->assertOk()->json('rows'));
            $all = $rows()->pluck('follow_up', 'id')->all();
            foreach (['pending', 'today', 'ok'] as $f) { // el filtro dice lo mismo que la columna
                $this->assertEqualsCanonicalizing(array_keys($all, $f, true), $rows(['follow_up' => $f])->pluck('id')->all(), $f);
            }

            return $all;
        };
        $this->assertEquals([$a->id => 'ok', $b->id => 'ok'], $state());

        // Su recordatorio venció: solo esa cotización queda pendiente, y «Dar seguimiento» programa el siguiente.
        $t = $task('Dar seguimiento a la cotización ' . $a->quote_number, now()->subDays(2));
        $this->assertEquals([$a->id => 'pending', $b->id => 'ok'], $state());
        $this->postJson(route('admin.quotes.follow-up', $a))->assertOk()->assertJsonPath('created', false)
            ->assertJsonFragment(['message' => 'Seguimiento de la cotización ' . $a->quote_number . ' al día. Próximo recordatorio: ' . now()->addDays(3)->format('d/m/Y') . '.']);
        $this->assertTrue($t->fresh()->due_at->isSameDay(now()->addDays(3)));
        $this->assertEquals([$a->id => 'ok', $b->id => 'ok'], $state());

        // Con otra tarea vencida del lead y sin recordatorio propio, se crea el suyo; repetir no duplica.
        $task('Llamar', now()->subDays(2));
        $this->assertEquals([$a->id => 'ok', $b->id => 'pending'], $state());
        $this->postJson(route('admin.quotes.follow-up', $b))->assertOk();
        $this->postJson(route('admin.quotes.follow-up', $b))->assertOk()->assertJsonFragment(['message' => 'La cotización ' . $b->quote_number . ' ya tenía seguimiento.']);
        $this->assertEquals([$a->id => 'ok', $b->id => 'ok'], $state());
        $this->assertSame(4, \App\Models\Task::where('taskable_id', $lead->id)->count());
        $this->assertSame('open', $aviso->fresh()->status);
    }

    public function test_celdas_editables_y_estatus_aceptada_bloqueado(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['status' => 'draft'], $admin);
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.cells'), ['changes' => [
            ['id' => $q->id, 'field' => 'guest_company', 'value' => 'Nueva Razón SA'],
            ['id' => $q->id, 'field' => 'status', 'value' => 'accepted'],
            ['id' => $q->id, 'field' => 'total', 'value' => '1'],
        ]])->assertOk();
        $this->assertTrue($r->json('results.0.ok'));
        $this->assertFalse($r->json('results.1.ok'));
        $this->assertFalse($r->json('results.2.ok'));
        $this->assertSame('Nueva Razón SA', $q->fresh()->guest_company);
        $this->assertSame('draft', $q->fresh()->status);

        // Válido hasta: DD/MM/AAAA (30/12/2026 no es mes 30); texto inválido da error por celda.
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.cells'), ['changes' => [
            ['id' => $q->id, 'field' => 'valid_until', 'value' => '30/12/2026'],
            ['id' => $q->id, 'field' => 'valid_until', 'value' => '31/02/2026'],
        ]])->assertOk();
        $this->assertTrue($r->json('results.0.ok'));
        $this->assertStringContainsString('DD/MM/AAAA', $r->json('results.1.error'));
        $this->assertSame('2026-12-30', $q->fresh()->valid_until->toDateString());
    }

    public function test_lote_marca_enviada_y_salta_aceptadas(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeQuote(['status' => 'draft'], $admin);
        $b = $this->makeQuote(['status' => 'accepted'], $admin);
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.batch-status'), ['ids' => [$a->id, $b->id], 'status' => 'sent'])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame('sent', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->sent_at);
        $this->assertSame('accepted', $b->fresh()->status);
    }

    public function test_eliminar_revisa_bloquea_aceptada_con_pedido_y_deshace(): void
    {
        $admin = $this->makeAdmin();
        $ok = $this->makeQuote(['status' => 'sent'], $admin);
        $acc = $this->makeQuote(['status' => 'accepted'], $admin);
        SalesOrder::create(['order_number' => 'PED-T-1', 'quote_id' => $acc->id, 'status' => 'pendiente', 'created_by_user_id' => $admin->id]);

        $chk = $this->actingAs($admin)->postJson(route('admin.quotes-v2.delete.check'), ['ids' => [$ok->id, $acc->id]])->assertOk();
        $this->assertSame([$ok->id], $chk->json('can'));
        $this->assertSame([$acc->id], $chk->json('blocked'));

        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.delete.apply'), ['ids' => [$ok->id, $acc->id], 'mode' => 'rejected'])->assertOk();
        $this->assertCount(1, $r->json('updated'));
        $this->assertSame('rejected', $ok->fresh()->status);
        $this->assertNotNull($ok->fresh()->rejected_at);
        $this->assertSame('accepted', $acc->fresh()->status);

        $this->actingAs($admin)->postJson(route('admin.quotes-v2.delete.undo'), ['undo' => $r->json('updated')])->assertOk();
        $this->assertSame('sent', $ok->fresh()->status);
        $this->assertNull($ok->fresh()->rejected_at);
    }

    public function test_marcar_como_vencida(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['status' => 'sent'], $admin);
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.delete.apply'), ['ids' => [$q->id], 'mode' => 'expired'])->assertOk();
        $this->assertSame('expired', $q->fresh()->status);
        $this->assertNull($q->fresh()->rejected_at);
    }

    public function test_eliminar_exige_permiso_de_borrar(): void
    {
        $u = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view']]);
        $q = $this->makeQuote(['status' => 'sent']);
        $this->actingAs($u)->postJson(route('admin.quotes-v2.delete.apply'), ['ids' => [$q->id], 'mode' => 'rejected'])->assertForbidden();
        $this->assertSame('sent', $q->fresh()->status);
    }

    public function test_copiar_crea_borrador_nuevo(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['status' => 'accepted', 'warranty' => '12 meses'], $admin);
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.copy', $q))->assertOk();
        $copy = Quote::findOrFail($r->json('id'));
        $this->assertNotSame($q->quote_number, $copy->quote_number);
        $this->assertSame('draft', $copy->status);
        $this->assertSame('12 meses', $copy->warranty);
        $this->assertCount(2, $copy->items);
    }
}

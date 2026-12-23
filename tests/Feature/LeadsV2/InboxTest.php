<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use App\Models\LeadNote;
use App\Support\SapLeadsUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inbox de correo / Inbox de entrada v2: interruptores, permisos, página, datos JSON y acciones relevadas a la bandeja clásica. */
class InboxTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    private function on(): void
    {
        $this->enableLeadsV2(SapLeadsUi::SCREEN_ENTRY, SapLeadsUi::SCREEN_MAIL);
    }

    // ── interruptor y permisos ──────────────────────────────────────────

    public function test_404_when_setting_off(): void
    {
        $this->disableLeadsV2();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', 'entrada'))->assertNotFound();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', 'correo'))->assertNotFound();
    }

    public function test_each_box_has_its_own_switch(): void
    {
        $this->disableLeadsV2();
        $this->enableLeadsV2(SapLeadsUi::SCREEN_MAIL);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.leads-v2.inbox', 'correo'))->assertOk();
        $this->actingAs($admin)->get(route('admin.leads-v2.inbox', 'entrada'))->assertNotFound();
    }

    public function test_404_without_leads_inbox_v2_module(): void
    {
        $this->on();
        $user = $this->userWith([['leads-inbox', 'view']]);
        $this->actingAs($user)->get(route('admin.leads-v2.inbox', 'entrada'))->assertNotFound();
    }

    public function test_unknown_box_is_404(): void
    {
        $this->on();
        $this->actingAs($this->makeAdmin())->get('/admin/leads-v2/bandeja/otra')->assertNotFound();
    }

    // ── página ──────────────────────────────────────────────────────────

    public function test_admin_sees_entrada_with_rows_and_selected_lead(): void
    {
        $this->on();
        $lead = $this->makeLead(['contact_name' => 'Patricia Gallardo']);
        $res = $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id]));
        $res->assertOk()
            ->assertSee('Inbox de entrada')
            ->assertSee('Nuevo lead')
            ->assertSee('Abrir ficha completa')
            ->assertSee('Respuestas rápidas')
            ->assertSee('data-lvi-boot', false)
            ->assertSee('Patricia Gallardo')
            ->assertDontSee('Elige una conversación de la lista');
        $boot = $this->boot($res->getContent());
        $this->assertSame($lead->id, $boot['payload']['selected']['id']);
        $this->assertSame('entrada', $boot['payload']['box']);
        $this->assertNotEmpty($boot['payload']['rows']);
    }

    public function test_limited_role_sees_correo_without_write_actions(): void
    {
        $this->on();
        $this->makeLead(['source' => 'correo', 'contact_name' => 'Luis Correo']);
        $res = $this->actingAs($this->leadsUser(['view']))->get(route('admin.leads-v2.inbox', 'correo'));
        $res->assertOk()->assertSee('Inbox de correo')->assertSee('Luis Correo');
        $boot = $this->boot($res->getContent());
        $this->assertFalse($boot['config']['can']['edit']);
        $this->assertFalse($boot['config']['can']['create']);
        $this->assertFalse($boot['config']['can']['delete']);
        // Un lead de formulario no aparece en el Inbox de correo.
        $this->assertSame(['Luis Correo'], array_column($boot['payload']['rows'], 'name'));
    }

    public function test_empty_states(): void
    {
        $this->on();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', 'correo'))
            ->assertOk()
            ->assertSee('No hay leads con estos filtros')
            ->assertSee('Selecciona un lead')
            ->assertSee('—');
    }

    public function test_lead_of_other_box_redirects_to_its_box(): void
    {
        $this->on();
        $lead = $this->makeLead(['source' => 'correo']);
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id]))
            ->assertRedirect(route('admin.leads-v2.inbox', ['box' => 'correo', 'lead' => $lead->id]));
    }

    public function test_action_bar_matches_board_without_edit_or_delete(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id]))
            ->assertOk()
            ->assertSee('data-lvi-act="new"', false)->assertSee('data-lvi-act="full"', false)
            ->assertSee('data-lvi-act="replies"', false)->assertSee('data-lvi-act="dark"', false)
            ->assertDontSee('data-lvi-act="edit"', false)->assertDontSee('data-lvi-act="delete"', false);
    }

    public function test_embed_hides_standard_bar_and_action_bar(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $res = $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id, 'embed' => 1]));
        $res->assertOk()->assertSee('lvi--embed', false)->assertDontSee('data-lvi-act="full"', false)->assertDontSee('data-sap-statusbar', false);
        $this->assertTrue($this->boot($res->getContent())['config']['embed']);
    }

    // ── datos JSON ──────────────────────────────────────────────────────

    public function test_data_endpoint_filters_and_selects(): void
    {
        $this->on();
        $a = $this->makeLead(['contact_name' => 'Ana Uno', 'source' => 'whatsapp']);
        $this->makeLead(['contact_name' => 'Beto Dos', 'source' => 'formulario']);
        $admin = $this->makeAdmin();

        $res = $this->actingAs($admin)->getJson(route('admin.leads-v2.inbox.data', ['box' => 'entrada', 'source' => 'whatsapp', 'lead' => $a->id]));
        $res->assertOk()->assertJsonPath('box', 'entrada')->assertJsonPath('selected.id', $a->id)->assertJsonPath('filters.source', 'whatsapp');
        $this->assertSame(['Ana Uno'], array_column($res->json('rows'), 'name'));
        $this->assertArrayHasKey('thread', $res->json('selected'));
        $this->assertArrayHasKey('log', $res->json('selected'));

        $this->actingAs($admin)->getJson(route('admin.leads-v2.inbox.data', ['box' => 'entrada', 'q' => 'Beto']))
            ->assertOk()->assertJsonPath('rows.0.name', 'Beto Dos')->assertJsonCount(1, 'rows');
    }

    public function test_data_endpoint_needs_switch(): void
    {
        $this->disableLeadsV2();
        $this->actingAs($this->makeAdmin())->getJson(route('admin.leads-v2.inbox.data', 'entrada'))->assertNotFound();
    }

    // ── acciones (relevadas a la bandeja clásica) ───────────────────────

    public function test_note_happy_path_and_validation(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $user = $this->leadsUser(['view', 'create']);
        $url = route('admin.leads-v2.inbox.note', ['box' => 'entrada', 'lead' => $lead->id]);

        $this->actingAs($user)->postJson($url, ['body' => 'Llamar el lunes'])->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue(LeadNote::where('lead_id', $lead->id)->where('body', 'Llamar el lunes')->exists());

        $this->actingAs($user)->postJson($url, ['body' => ''])->assertStatus(422)->assertJsonValidationErrors('body');
    }

    public function test_write_without_edit_permission_is_403(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $user = $this->leadsUser(['view']);
        $this->actingAs($user)->postJson(route('admin.leads-v2.inbox.assign', ['box' => 'entrada', 'lead' => $lead->id]), ['assigned_to' => $user->id])
            ->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.leads-v2.inbox.note', ['box' => 'entrada', 'lead' => $lead->id]), ['body' => 'x'])
            ->assertForbidden();
    }

    public function test_assign_and_close_reopen(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.leads-v2.inbox.assign', ['box' => 'entrada', 'lead' => $lead->id]), ['assigned_to' => $admin->id])
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($admin->id, (int) $lead->fresh()->assigned_to);

        $this->actingAs($admin)->postJson(route('admin.leads-v2.inbox.assign', ['box' => 'entrada', 'lead' => $lead->id]), ['assigned_to' => 999999])
            ->assertStatus(422);

        if (! Lead::supportsInboxClose()) {
            return;
        }
        $this->actingAs($admin)->postJson(route('admin.leads-v2.inbox.close', ['box' => 'entrada', 'lead' => $lead->id]))->assertOk()->assertJsonPath('ok', true);
        $this->assertNotNull($lead->fresh()->inbox_closed_at);
        $this->actingAs($admin)->postJson(route('admin.leads-v2.inbox.reopen', ['box' => 'entrada', 'lead' => $lead->id]))->assertOk();
        $this->assertNull($lead->fresh()->inbox_closed_at);
    }

    public function test_store_registers_lead_and_requires_contact(): void
    {
        $this->on();
        $admin = $this->makeAdmin();
        $url = route('admin.leads-v2.inbox.store', 'entrada');

        $this->actingAs($admin)->postJson($url, ['name' => 'Sin datos', 'source' => 'manual'])
            ->assertStatus(422)->assertJsonPath('ok', false);

        $res = $this->actingAs($admin)->postJson($url, ['name' => 'Rosa Nueva', 'phone' => '4491234567', 'source' => 'manual'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('box', 'entrada');
        $this->assertSame('Rosa Nueva', Lead::find($res->json('lead'))->contact_name);
    }

    public function test_contact_update_relay(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.inbox.contact', ['box' => 'entrada', 'lead' => $lead->id]), [
            'name' => 'Patricia G.', 'company' => 'La Huerta', 'phone' => '449 318 2207', 'email' => 'nuevo@example.com', 'position' => 'Compras',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('Compras', $lead->fresh()->contact_position);
    }

    public function test_task_validation(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.inbox.task', ['box' => 'entrada', 'lead' => $lead->id]), ['title' => ''])
            ->assertStatus(422);
    }

    public function test_task_with_status_from_design_dialog(): void
    {
        $this->on();
        $lead = $this->makeLead();
        $admin = $this->makeAdmin();
        $url = route('admin.leads-v2.inbox.task', ['box' => 'entrada', 'lead' => $lead->id]);

        $this->actingAs($admin)->postJson($url, ['title' => 'Llamar mañana', 'assigned_to' => $admin->id, 'status' => 'pending'])
            ->assertOk()->assertJsonPath('ok', true);
        $task = \App\Models\Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->latest('id')->first();
        $this->assertSame('pending', $task->status);

        // Sigue apareciendo en «Tareas» de la ficha aunque no esté «Abierto».
        $data = $this->actingAs($admin)->getJson(route('admin.leads-v2.inbox.data', ['box' => 'entrada', 'lead' => $lead->id]))->assertOk();
        $this->assertContains('Llamar mañana', array_column($data->json('selected.tasks'), 't'));

        $this->actingAs($admin)->postJson($url, ['title' => 'X', 'assigned_to' => $admin->id, 'status' => 'closed'])->assertStatus(422);
    }

    private function boot(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" data-lvi-boot>(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /** Etiquetas de la Ficha con lupa F4: la lista trae todas y agregar o quitar por id funciona. */
    public function test_lead_tags_use_the_f4_list(): void
    {
        $this->enableLeadsV2(\App\Support\SapLeadsUi::SCREEN_LEADS, \App\Support\SapLeadsUi::SCREEN_ENTRY);
        $this->resetSettingCache();
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();
        $tag = \App\Models\Tag::create(['name' => 'Rinnai']);

        $this->actingAs($admin)->get(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id]))->assertOk()
            ->assertSee('"tagsF4":' . json_encode(route('admin.leads-v2.f4', 'tags')), false);
        $this->getJson(route('admin.leads-v2.f4', 'tags'))->assertOk()->assertJsonPath('rows.0.name', 'Rinnai');
        $this->postJson(route('admin.leads-inbox.tags.attach', $lead->id), ['tag_id' => $tag->id])->assertOk();
        $this->assertSame([$tag->id], $lead->tags()->pluck('tags.id')->all());
        $this->deleteJson(route('admin.leads-inbox.tags.detach', [$lead->id, $tag->id]))->assertOk();
        $this->assertSame(0, $lead->tags()->count());

        $js = file_get_contents(public_path('js/admin/sap/leads-inbox.js'));
        $this->assertStringContainsString('data-a="tagF4"', $js);
        $this->assertStringContainsString("case 'tagF4': tagF4();", $js);
    }
}

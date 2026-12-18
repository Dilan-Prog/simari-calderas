<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Setting;
use App\Models\Task;
use App\Models\WhatsappConversation;
use App\Support\AdminNav;
use App\Support\SapFunnelUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Embudo de Venta · Crear v2 (VentasCRM-sales-funnel.dc.html, pantalla «crear»): interruptor, permisos, guardar y validar. */
class CreateV2Test extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        AdminNav::flush();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.TEST']]], 200)]);
    }

    private function enableCreate(bool $on = true): void
    {
        Setting::set(SapFunnelUi::SETTING_KEY, '1');
        Setting::set(SapFunnelUi::CREATE_SETTING_KEY, $on ? '1' : '0');
        $this->resetSettingCache();
        AdminNav::flush();
    }

    private function editor(): \App\Models\User
    {
        return $this->userWith([['sales-funnel', 'view'], ['sales-funnel', 'edit'], ['sales-funnel-v2', 'view']], 'Vendedor embudo');
    }

    private function base(array $over = []): array
    {
        return array_merge([
            'name' => 'Carlos Méndez', 'company' => 'Hotel Sol', 'phone' => '33 1287 4410', 'email' => 'carlos@sol.mx',
            'product' => '', 'stage' => $this->stage['calificado']->id, 'value' => '', 'agent' => null, 'acct' => null,
            'next' => '', 'nextDate' => '', 'msg' => '', 'template' => '', 'params' => [],
        ], $over);
    }

    public function test_404_con_el_interruptor_apagado(): void
    {
        $this->makeFunnel();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.funnel-v2.create'))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base())->assertNotFound();

        // Encendido Crear pero apagado el tablero v2: también 404.
        Setting::set(SapFunnelUi::SETTING_KEY, '0');
        Setting::set(SapFunnelUi::CREATE_SETTING_KEY, '1');
        $this->resetSettingCache();
        $this->actingAs($admin)->get(route('admin.funnel-v2.create'))->assertNotFound();
    }

    public function test_abre_con_el_interruptor_encendido_y_trae_la_etapa_del_tablero(): void
    {
        $this->enableCreate();
        $this->makeFunnel();
        $this->metaAccount();

        $html = $this->actingAs($this->makeAdmin())
            ->get(route('admin.funnel-v2.create', ['pipeline_id' => $this->pipeline->id, 'stage' => $this->stage['calificado']->id]))
            ->assertOk()->getContent();

        foreach (['Nueva conversación', 'Borrador sin guardar', 'Creando', 'AVANCE', 'Conversación', 'Ficha del lead', 'Negocio', 'Cotizaciones', 'Historial',
                     'Etapa y valor', 'Próxima actividad', 'Producto de interés', 'Canal (cuenta de WhatsApp)', 'Guardar y crear otra',
                     'Los mismos datos que la ficha en la Bandeja de leads.', 'Cliente Calificado · 50 %', 'Equiterm', 'Sin chat · solo lead', 'Saludo inicial'] as $t) {
            $this->assertStringContainsString($t, $html, $t);
        }
        // Todos los select llevan data-f4-select (la capa compartida los vuelve F4).
        $this->assertSame(substr_count($html, '<select '), substr_count($html, 'data-f4-select'));
        $this->assertMatchesRegularExpression('/<option value="' . $this->stage['calificado']->id . '" selected>/', $html);
        $this->assertStringContainsString('data-sap-action="save"', $html);
    }

    public function test_permisos_editar_y_modulo_v2(): void
    {
        $this->enableCreate();
        $this->makeFunnel();
        $this->actingAs($this->editor())->get(route('admin.funnel-v2.create'))->assertOk();

        $viewer = $this->userWith([['sales-funnel', 'view'], ['sales-funnel-v2', 'view']], 'Solo ver');
        $this->actingAs($viewer)->get(route('admin.funnel-v2.create'))->assertRedirect(); // permission: redirige sin permiso
        $this->actingAs($viewer)->postJson(route('admin.funnel-v2.store'), $this->base())->assertStatus(403);

        $sinV2 = $this->userWith([['sales-funnel', 'view'], ['sales-funnel', 'edit']], 'Sin v2');
        $this->actingAs($sinV2)->get(route('admin.funnel-v2.create'))->assertNotFound();
    }

    public function test_solo_lead_sin_chat_queda_en_la_etapa_con_negocio_y_tarea(): void
    {
        $this->enableCreate();
        $this->makeFunnel();
        $deals = Pipeline::create(['name' => 'Negocios', 'channel' => 'deals', 'is_default' => true, 'is_active' => true]);
        PipelineStage::create(['pipeline_id' => $deals->id, 'name' => 'Nuevo', 'slug' => 'nuevo', 'order' => 0, 'probability' => 10]);
        $admin = $this->makeAdmin();
        $agent = $this->editor();

        $r = $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base([
            'product' => 'Caldera vertical 15 HP', 'value' => '268,500', 'agent' => $agent->id,
            'next' => 'Llamar para resolver dudas', 'nextDate' => '2026-12-20T16:00',
        ]))->assertOk()->assertJson(['ok' => true, 'conversation_id' => null]);

        $lead = Lead::findOrFail($r->json('id'));
        $this->assertSame('Carlos Méndez', $lead->contact_name);
        $this->assertSame('Hotel Sol', $lead->contact_company);
        $this->assertSame('manual', $lead->source);
        $this->assertSame($this->stage['calificado']->id, (int) $lead->pipeline_stage_id);
        $this->assertSame($agent->id, (int) $lead->assigned_to);

        $deal = Deal::findOrFail($r->json('deal_id'));
        $this->assertSame('Caldera vertical 15 HP', $deal->name);
        $this->assertEquals(268500, (float) $deal->amount);
        $this->assertSame($deal->id, (int) $lead->deal_id);

        $task = Task::findOrFail($r->json('task_id'));
        $this->assertSame('Llamar para resolver dudas', $task->title);
        $this->assertSame(Lead::class, $task->taskable_type);
        $this->assertSame('2026-12-20 16:00', $task->due_at->format('Y-m-d H:i'));
        $this->assertStringContainsString('Cliente Calificado', $r->json('message'));
    }

    public function test_chat_por_la_api_con_plantilla_en_la_etapa_elegida(): void
    {
        $this->enableCreate();
        $this->makeFunnel();
        $acct = $this->metaAccount();

        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.funnel-v2.store'), $this->base([
            'acct' => $acct->id, 'template' => 'saludo_inicial', 'params' => ['Carlos'],
        ]))->assertOk();

        $conv = WhatsappConversation::findOrFail($r->json('conversation_id'));
        $this->assertSame($this->stage['calificado']->id, (int) $conv->pipeline_stage_id);
        $this->assertSame($acct->id, (int) $conv->account_id);
        $this->assertTrue($conv->messages()->where('is_template', true)->where('template_name', 'saludo_inicial')->exists());

        $lead = Lead::findOrFail($r->json('id'));
        $this->assertSame($conv->id, (int) $lead->whatsapp_conversation_id);
        $this->assertSame('whatsapp', $lead->source);
        $this->assertSame($this->stage['calificado']->id, (int) $lead->pipeline_stage_id);
        $this->assertStringContainsString('Conversación creada', $r->json('message'));
    }

    public function test_validacion_con_los_mensajes_del_diseno(): void
    {
        $this->enableCreate();
        $this->makeFunnel();
        $acct = $this->metaAccount();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base([
            'name' => '', 'phone' => '449 12', 'email' => 'pgallardo@lahuerta', 'value' => 'doscientos mil', 'next' => 'Llamar', 'nextDate' => '',
        ]))->assertStatus(422)->assertJsonValidationErrors(['name']);

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base([
            'phone' => '449 12', 'value' => 'doscientos mil', 'next' => 'Llamar', 'nextDate' => '',
        ]))->assertStatus(422)->assertJson(['errors' => [
            'phone' => ['El número de WhatsApp debe tener al menos 10 dígitos.'],
            'value' => ['El valor debe ser un número en MXN.'],
            'nextDate' => ['La próxima actividad necesita fecha y hora.'],
        ]]);

        // Cuenta de la API sin plantilla; con plantilla sin parámetros.
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base(['acct' => $acct->id]))
            ->assertStatus(422)->assertJson(['errors' => ['template' => ['Elige una plantilla aprobada para abrir la conversación.']]]);
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base(['acct' => $acct->id, 'template' => 'saludo_inicial', 'params' => ['']]))
            ->assertStatus(422)->assertJsonValidationErrors(['params']);

        // Etapa de otro embudo (Negocios) no vale.
        $deals = Pipeline::create(['name' => 'Negocios', 'channel' => 'deals', 'is_active' => true]);
        $other = PipelineStage::create(['pipeline_id' => $deals->id, 'name' => 'Nuevo', 'slug' => 'n', 'order' => 0]);
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.store'), $this->base(['stage' => $other->id]))
            ->assertStatus(422)->assertJson(['errors' => ['stage' => ['Esa etapa no pertenece al Embudo de Venta.']]]);

        $this->assertSame(0, Lead::count());
        $this->assertSame(0, WhatsappConversation::count());
    }

    public function test_directorios_muestra_crear_solo_con_el_interruptor(): void
    {
        $this->makeFunnel();
        $admin = $this->makeAdmin();
        $actions = fn () => array_column(app(AdminNav::class)->findModule($admin, 'ventas.sales-funnel')['actions'] ?? [], 'url', 'key');

        Setting::set(SapFunnelUi::SETTING_KEY, '1');
        $this->resetSettingCache();
        AdminNav::flush();
        $this->assertArrayNotHasKey('ventas.sales-funnel.create', $actions());

        $this->enableCreate();
        $a = $actions();
        $this->assertArrayHasKey('ventas.sales-funnel.create', $a);
        $this->assertSame(route('admin.funnel-v2.create'), $a['ventas.sales-funnel.create']);
    }

    public function test_nuevo_chat_del_tablero_abre_crear_solo_con_el_interruptor(): void
    {
        $cfg = function (): array {
            $html = $this->actingAs($this->editor())->get(route('admin.funnel-v2.index'))->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<script type="application\/json" data-funnel-config>(.*?)<\/script>/s', $html, $m));

            return json_decode($m[1], true);
        };

        $this->enableCreate(false);
        $this->assertNull($cfg()['urls']['create'], 'apagado: «Nuevo chat» sigue con el diálogo');

        $this->enableCreate();
        $this->assertStringContainsString('/admin/embudo-v2/crear', (string) $cfg()['urls']['create']);
    }
}

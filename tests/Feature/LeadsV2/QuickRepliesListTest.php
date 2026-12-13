<?php

namespace Tests\Feature\LeadsV2;

use App\Models\LeadQuickReply;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\QuotesV2\QuotesV2Helpers;
use Tests\TestCase;

/** Respuestas rápidas v2 — Vista general (hoja ALV): interruptor, permisos, página, datos, KPIs, filtros, celdas, lote y orden. */
class QuickRepliesListTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetRrCache();
        // La migración siembra respuestas de ejemplo: cada prueba parte de una tabla vacía.
        LeadQuickReply::query()->delete();
        Cache::forget('lead_quick_replies.table');
    }

    private function resetRrCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $p = $ref->getProperty('cache');
            $p->setAccessible(true);
            $p->setValue(null, []);
        }
        Cache::flush();
    }

    private function enableRr(bool $on = true): void
    {
        Setting::set('ui.sap_quick_replies', $on ? '1' : '0');
        $this->resetRrCache();
    }

    /** Rol limitado con leads-inbox-v2 (view) y leads-inbox con las acciones dadas. */
    private function rrUser(array $actions = ['view'], string $role = 'Ejecutivo RR'): User
    {
        $perms = [['leads-inbox-v2', 'view']];
        foreach ($actions as $a) {
            $perms[] = ['leads-inbox', $a];
        }

        return $this->userWith($perms, $role);
    }

    private function reply(string $name, array $attrs = []): LeadQuickReply
    {
        return LeadQuickReply::create(array_merge([
            'name' => $name, 'body' => 'Hola {primer_nombre}, gracias por escribir.',
            'channels' => ['wa_api', 'wa_qr'], 'sort_order' => 10, 'is_active' => true,
        ], $attrs));
    }

    public function test_interruptor_apagado_da_404(): void
    {
        $this->enableRr(false);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.leads-v2.quick-replies.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.leads-v2.quick-replies.data'))->assertNotFound();
    }

    public function test_sin_leads_inbox_v2_da_404_y_con_el_entra(): void
    {
        $this->enableRr();
        $u = $this->userWith([['leads-inbox', 'view']], 'SinV2');
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.index'))->assertNotFound();

        $this->actingAs($this->rrUser(['view']))->get(route('admin.leads-v2.quick-replies.index'))->assertOk();
    }

    public function test_escrituras_sin_leads_inbox_edit_dan_403(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo');
        $u = $this->rrUser(['view']);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.bulk'), ['action' => 'deactivate', 'ids' => [$r->id]])->assertStatus(403);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.cells'), ['changes' => [['id' => $r->id, 'field' => 'name', 'value' => 'X']]])->assertStatus(403);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.reorder', $r), ['dir' => 'up'])->assertStatus(403);
        $this->assertTrue($r->fresh()->is_active);
    }

    public function test_la_pagina_se_pinta_con_el_diseno(): void
    {
        $this->enableRr();
        $this->reply('Saludo inicial');
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.quick-replies.index'))->assertOk()
            ->assertSee('Índice de respuestas rápidas')
            ->assertSee('Respuestas rápidas')
            ->assertSee('Bandeja de Leads')
            ->assertSee('ACTIVAS')
            ->assertSee('EN CORREO')
            ->assertSee('INACTIVAS')
            ->assertSee('Aparecen en el compositor')
            ->assertSee('Mostrar:')
            ->assertSee('Activar')
            ->assertSee('Desactivar')
            ->assertSee('Solo correo')
            ->assertSee('data-replies-list', false)
            ->assertSee('leads-replies-list.js', false)
            ->assertSee('leads-replies-delete.js', false)
            ->assertSee('leads-replies.css', false);
    }

    public function test_rol_limitado_solo_lectura_no_ve_crear_ni_eliminar(): void
    {
        $this->enableRr();
        $this->actingAs($this->rrUser(['view']))->get(route('admin.leads-v2.quick-replies.index'))->assertOk()
            ->assertSee('Índice de respuestas rápidas')
            ->assertDontSee('data-sap-action="create"', false)
            ->assertDontSee('data-sap-action="delete"', false);
    }

    public function test_sin_respuestas_se_pinta_vacio_con_ceros(): void
    {
        $this->enableRr();
        $this->actingAs($this->rrUser(['view', 'edit']))->get(route('admin.leads-v2.quick-replies.index'))->assertOk()
            ->assertSee('Índice de respuestas rápidas');
        $d = $this->actingAs($this->rrUser(['view'], 'Otro RR'))->getJson(route('admin.leads-v2.quick-replies.data'))->assertOk()->json();
        $this->assertSame(0, $d['total']);
        $this->assertSame([], $d['rows']);
        $this->assertSame(['0', '0', '0'], array_column($d['kpis'], 'display'));
    }

    public function test_datos_kpis_y_filas(): void
    {
        $this->enableRr();
        $this->reply('Saludo', ['sort_order' => 10]);
        $this->reply('Correo seguimiento', ['channels' => ['email'], 'sort_order' => 20]);
        $this->reply('Vieja', ['is_active' => false, 'sort_order' => 30]);

        $d = $this->actingAs($this->makeAdmin())->getJson(route('admin.leads-v2.quick-replies.data'))->assertOk()->json();
        $this->assertSame(3, $d['total']);
        $this->assertSame(['Saludo', 'Correo seguimiento', 'Vieja'], array_column($d['rows'], 'name'));
        $this->assertSame(['2', '1', '1'], array_column($d['kpis'], 'display'));
        $row = $d['rows'][0];
        $this->assertSame('WhatsApp API, WhatsApp QR', $row['channels_label']);
        $this->assertSame('Activa', $row['status_label']);
        $this->assertSame('—', $row['uses']);
        $this->assertSame('—', $row['updated_by']);
        $this->assertSame(1, $row['vars']);
        $this->assertSame(['count' => 3, 'active' => 2, 'mail' => 1], $d['totals']);
    }

    public function test_filtros_q_correo_y_estado(): void
    {
        $this->enableRr();
        $this->reply('Saludo');
        $this->reply('Cotización enviada', ['channels' => ['email'], 'body' => 'Te mandé la cotización']);
        $this->reply('Vieja', ['is_active' => false]);
        $admin = $this->makeAdmin();
        $url = route('admin.leads-v2.quick-replies.data');

        $this->assertSame(['Cotización enviada'], array_column($this->actingAs($admin)->getJson($url . '?q=cotizacion')->json('rows'), 'name'));
        $this->assertSame(['Cotización enviada'], array_column($this->actingAs($admin)->getJson($url . '?mail=1')->json('rows'), 'name'));
        $this->assertSame(['Vieja'], array_column($this->actingAs($admin)->getJson($url . '?active=0')->json('rows'), 'name'));
        $this->assertSame(2, $this->actingAs($admin)->getJson($url . '?wa=1')->json('total'));
    }

    public function test_celdas_guardan_y_validan(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo');
        $u = $this->rrUser(['view', 'edit']);
        $res = $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.cells'), ['changes' => [
            ['id' => $r->id, 'field' => 'name', 'value' => 'Saludo nuevo'],
            ['id' => $r->id, 'field' => 'sort_order', 'value' => '-3'],
            ['id' => $r->id, 'field' => 'is_active', 'value' => '0'],
            ['id' => $r->id, 'field' => 'name', 'value' => str_repeat('x', 61)],
        ]])->assertOk()->json();
        $this->assertFalse($res['ok']);
        $this->assertSame(2, $res['saved']);
        $this->assertSame('El orden debe ser un número entero de 0 o más.', $res['results'][1]['error']);
        $this->assertSame('El texto del botón admite hasta 60 caracteres.', $res['results'][3]['error']);
        $r->refresh();
        $this->assertSame('Saludo nuevo', $r->name);
        $this->assertFalse($r->is_active);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.cells'), [])->assertStatus(422);
    }

    public function test_lote_activa_y_desactiva(): void
    {
        $this->enableRr();
        $a = $this->reply('A');
        $b = $this->reply('B');
        $u = $this->rrUser(['view', 'edit']);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.bulk'), ['action' => 'deactivate', 'ids' => [$a->id, $b->id]])
            ->assertOk()->assertJson(['ok' => true, 'updated' => 2]);
        $this->assertFalse($a->fresh()->is_active);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.bulk'), ['action' => 'activate', 'ids' => [$a->id]])->assertOk();
        $this->assertTrue($a->fresh()->is_active);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.bulk'), ['action' => 'borrar', 'ids' => [$a->id]])->assertStatus(422);
    }

    public function test_subir_y_bajar_en_el_orden(): void
    {
        $this->enableRr();
        $a = $this->reply('A', ['sort_order' => 10]);
        $b = $this->reply('B', ['sort_order' => 20]);
        $u = $this->rrUser(['view', 'edit']);

        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.reorder', $b), ['dir' => 'up'])->assertOk();
        $this->assertSame(10, (int) $b->fresh()->sort_order);
        $this->assertSame(20, (int) $a->fresh()->sort_order);

        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.reorder', $b), ['dir' => 'up'])->assertStatus(422);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.reorder', $b), ['dir' => 'arriba'])->assertStatus(422);
    }
}

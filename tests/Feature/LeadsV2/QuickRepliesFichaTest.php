<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use App\Models\LeadQuickReply;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\QuotesV2\QuotesV2Helpers;
use Tests\TestCase;

/** Respuestas rápidas v2 — Ficha Ver / Crear / Editar / Copiar y guardar (JSON) con las validaciones del diseño. */
class QuickRepliesFichaTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetRrCache();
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
            'name' => $name, 'body' => 'Hola {primer_nombre}, ¿cómo va {negocio}?',
            'channels' => ['wa_api', 'email'], 'sort_order' => 10, 'is_active' => true,
        ], $attrs));
    }

    public function test_interruptor_apagado_y_sin_modulo_v2_dan_404(): void
    {
        $r = $this->reply('Saludo');
        $this->enableRr(false);
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.quick-replies.show', $r))->assertNotFound();
        $this->enableRr();
        $u = $this->userWith([['leads-inbox', 'view'], ['leads-inbox', 'edit']], 'SinV2');
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.show', $r))->assertNotFound();
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.create'))->assertNotFound();
    }

    public function test_ver_se_pinta_con_el_diseno_para_admin_y_rol_limitado(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo inicial');
        foreach ([$this->makeAdmin(), $this->rrUser(['view'])] as $u) {
            $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.show', $r))->assertOk()
                ->assertSee('RESPUESTA RÁPIDA · BANDEJA DE LEADS')
                ->assertSee('Saludo inicial')
                ->assertSee('Botón y mensaje')
                ->assertSee('Dónde aparece')
                ->assertSee('Texto del botón')
                ->assertSee('WhatsApp API (Meta)')
                ->assertSee('Vacío = al final (máximo + 10)')
                ->assertSee('Variables disponibles')
                ->assertSee('Así se vería')
                ->assertSee('CARACTERES')
                ->assertSee('USOS')
                ->assertSee('Propuesta: hoy no se registra quién la crea, edita o borra')
                ->assertSee('leads-replies-ficha.js', false)
                ->assertSee('leads-replies-delete.js', false);
        }
    }

    public function test_sin_leads_ni_historial_muestra_guiones(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo');
        $this->actingAs($this->rrUser(['view']))->get(route('admin.leads-v2.quick-replies.show', $r))->assertOk()
            ->assertSee('— Todavía no hay leads para el ejemplo', false)
            ->assertSee('Actualizó <b>—</b>', false);
    }

    public function test_asi_se_veria_usa_un_lead_real(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo');
        Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_email' => 'a@b.test', 'contact_name' => 'Ana López', 'contact_company' => 'Acme', 'last_activity_at' => now()]);
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.quick-replies.show', $r))->assertOk()
            ->assertSee('Lead: Ana López')
            ->assertSee('Ejemplo');
    }

    public function test_crear_y_editar_exigen_leads_inbox_edit(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo');
        $u = $this->rrUser(['view']);
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.create'))->assertRedirect(); // el middleware de permisos redirige en HTML
        $this->actingAs($u)->getJson(route('admin.leads-v2.quick-replies.create'))->assertStatus(403);
        $this->actingAs($u)->getJson(route('admin.leads-v2.quick-replies.edit', $r))->assertStatus(403);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.store'), ['name' => 'X', 'body' => 'Y', 'channels' => ['email']])->assertStatus(403);
        $this->actingAs($u)->putJson(route('admin.leads-v2.quick-replies.update', $r), ['name' => 'X', 'body' => 'Y', 'channels' => ['email']])->assertStatus(403);
        $this->assertSame(1, LeadQuickReply::count());
    }

    public function test_crear_se_pinta_y_copiar_precarga(): void
    {
        $this->enableRr();
        $u = $this->rrUser(['view', 'edit']);
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.create'))->assertOk()
            ->assertSee('Nueva respuesta rápida')
            ->assertSee('Borrador sin guardar')
            ->assertSee('AVANCE')
            // Barra de «crear» del diseño: en gris Copiar, Eliminar, Exportar, Importar e Imprimir.
            ->assertSee('Guardar y crear otra')
            ->assertSee('Importar: no aplica en Crear')
            ->assertSee('Imprimir: no aplica en Crear');
        $src = $this->reply(str_repeat('a', 60));
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.create', ['copiar' => $src->id]))->assertOk()
            ->assertSee(str_repeat('a', 52) . ' (copia)')
            ->assertSee('El orden queda al final.');
    }

    public function test_guardar_nueva_valida_con_los_mensajes_del_diseno(): void
    {
        $this->enableRr();
        $u = $this->rrUser(['view', 'edit']);
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.store'), ['name' => '', 'body' => '', 'channels' => [], 'sort_order' => '-1'])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El texto del botón es obligatorio.')
            ->assertJsonPath('errors.body.0', 'El mensaje es obligatorio.')
            ->assertJsonPath('errors.channels.0', 'Elige al menos un canal donde estará activa.')
            ->assertJsonPath('errors.sort_order.0', 'El orden debe ser un número entero de 0 o más.');
        $this->actingAs($u)->postJson(route('admin.leads-v2.quick-replies.store'), ['name' => str_repeat('x', 61), 'body' => str_repeat('y', 4001), 'channels' => ['email']])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El texto del botón admite hasta 60 caracteres.')
            ->assertJsonPath('errors.body.0', 'El mensaje admite hasta 4000 caracteres.');
        $this->assertSame(0, LeadQuickReply::count());
    }

    public function test_guardar_nueva_con_orden_vacio_va_al_final(): void
    {
        $this->enableRr();
        $this->reply('Primera', ['sort_order' => 30]);
        $res = $this->actingAs($this->rrUser(['view', 'edit']))->postJson(route('admin.leads-v2.quick-replies.store'), [
            'name' => 'Seguimiento', 'body' => 'Hola {nombre}', 'channels' => ['wa_qr', 'email'], 'sort_order' => null, 'is_active' => true,
        ])->assertOk()->assertJson(['ok' => true, 'name' => 'Seguimiento'])->json();
        $r = LeadQuickReply::findOrFail($res['id']);
        $this->assertSame(40, (int) $r->sort_order);
        $this->assertEqualsCanonicalizing(['wa_qr', 'email'], $r->channels);
        $this->assertTrue($r->is_active);
        $this->assertStringContainsString('/leads-v2/respuestas-rapidas/' . $r->id, $res['url']);
    }

    public function test_editar_se_pinta_y_actualiza(): void
    {
        $this->enableRr();
        $r = $this->reply('Saludo', ['sort_order' => 15]);
        $u = $this->rrUser(['view', 'edit']);
        $this->actingAs($u)->get(route('admin.leads-v2.quick-replies.edit', $r))->assertOk()
            ->assertSee('Editando: Saludo')
            // Barra de «editar» del diseño: Guardar · Cancelar · Deshacer · Rehacer y en gris Crear, Copiar, Eliminar, Exportar, Imprimir.
            ->assertSee('Crear: no aplica en Editar')
            ->assertSee('Exportar: no aplica en Editar')
            ->assertDontSee('data-sap-action="delete"', false)
            ->assertDontSee('data-sap-action="preview"', false)
            // Fecha del encabezado en DD/MM/AAAA.
            ->assertSee($r->updated_at->format('d/m/Y'));
        $this->actingAs($u)->putJson(route('admin.leads-v2.quick-replies.update', $r), [
            'name' => 'Saludo corto', 'body' => 'Hola', 'channels' => ['email'], 'sort_order' => '', 'is_active' => false,
        ])->assertOk()->assertJson(['ok' => true]);
        $r->refresh();
        $this->assertSame('Saludo corto', $r->name);
        $this->assertSame(15, (int) $r->sort_order);
        $this->assertSame(['email'], $r->channels);
        $this->assertFalse($r->is_active);
        $this->actingAs($u)->putJson(route('admin.leads-v2.quick-replies.update', $r), ['name' => 'X', 'body' => 'Y', 'channels' => ['fax']])->assertStatus(422);
    }
}

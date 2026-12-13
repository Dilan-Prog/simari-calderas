<?php

namespace Tests\Feature\LeadsV2;

use App\Models\LeadQuickReply;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\QuotesV2\QuotesV2Helpers;
use Tests\TestCase;

/** Respuestas rápidas v2 — Diálogo Eliminar: «Dónde se usa», alternativa Desactivar y eliminar definitivo. */
class QuickRepliesDeleteTest extends TestCase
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
        Setting::set('ui.sap_quick_replies', '1');
        $this->resetRrCache();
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
            'name' => $name, 'body' => 'Hola', 'channels' => ['wa_api', 'wa_qr', 'email'], 'sort_order' => 10, 'is_active' => true,
        ], $attrs));
    }

    public function test_interruptor_apagado_da_404(): void
    {
        $r = $this->reply('Saludo');
        Setting::set('ui.sap_quick_replies', '0');
        $this->resetRrCache();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->getJson(route('admin.leads-v2.quick-replies.delete.check', ['ids' => [$r->id]]))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.leads-v2.quick-replies.delete.apply'), ['ids' => [$r->id], 'action' => 'delete'])->assertNotFound();
        $this->assertNotNull($r->fresh());
    }

    public function test_revisar_da_avisos_sin_bloqueos(): void
    {
        $r = $this->reply('Saludo');
        $off = $this->reply('Vieja', ['is_active' => false]);
        $items = $this->actingAs($this->rrUser(['view']))
            ->getJson(route('admin.leads-v2.quick-replies.delete.check', ['ids' => [$r->id, $off->id]]))
            ->assertOk()->json('items');
        $this->assertCount(2, $items);
        $this->assertSame([], $items[0]['blockers']);
        $this->assertTrue($items[0]['can_delete']);
        $this->assertSame('Aparece hoy en 3 canales: WhatsApp API, WhatsApp QR y Correo', $items[0]['warnings'][0]['label']);
        $this->assertSame('Los mensajes ya enviados con esta respuesta no cambian', $items[0]['warnings'][1]['label']);
        $this->assertSame('Hoy no aparece en el compositor (está inactiva o sin canales)', $items[1]['warnings'][0]['label']);
    }

    public function test_revisar_valida_y_responde_404_si_no_existen(): void
    {
        $u = $this->rrUser(['view']);
        $this->actingAs($u)->getJson(route('admin.leads-v2.quick-replies.delete.check'))->assertStatus(422);
        $this->actingAs($u)->getJson(route('admin.leads-v2.quick-replies.delete.check', ['ids' => [99999]]))
            ->assertNotFound()->assertJson(['message' => 'Las respuestas rápidas elegidas ya no existen.']);
    }

    public function test_aplicar_sin_edit_da_403(): void
    {
        $r = $this->reply('Saludo');
        $this->actingAs($this->rrUser(['view']))->postJson(route('admin.leads-v2.quick-replies.delete.apply'), ['ids' => [$r->id], 'action' => 'delete'])->assertStatus(403);
        $this->assertNotNull($r->fresh());
    }

    public function test_alternativa_desactivar(): void
    {
        $r = $this->reply('Saludo');
        $this->actingAs($this->rrUser(['view', 'edit']))->postJson(route('admin.leads-v2.quick-replies.delete.apply'), ['ids' => [$r->id], 'action' => 'deactivate'])
            ->assertOk()->assertJson(['ok' => true, 'deleted' => [], 'deactivated' => [$r->id]]);
        $this->assertFalse($r->fresh()->is_active);
    }

    public function test_eliminar_definitivo_en_lote(): void
    {
        $a = $this->reply('A');
        $b = $this->reply('B');
        $keep = $this->reply('C');
        $this->actingAs($this->rrUser(['view', 'edit']))->postJson(route('admin.leads-v2.quick-replies.delete.apply'), ['ids' => [$a->id, $b->id], 'action' => 'delete'])
            ->assertOk()->assertJson(['ok' => true, 'deactivated' => []]);
        $this->assertNull($a->fresh());
        $this->assertNull($b->fresh());
        $this->assertNotNull($keep->fresh());
    }

    public function test_aplicar_valida_la_accion(): void
    {
        $r = $this->reply('Saludo');
        $this->actingAs($this->rrUser(['view', 'edit']))->postJson(route('admin.leads-v2.quick-replies.delete.apply'), ['ids' => [$r->id], 'action' => 'papelera'])->assertStatus(422);
        $this->assertNotNull($r->fresh());
    }
}

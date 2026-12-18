<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bandeja de leads v2 — Eliminar (= cerrar conversación): revisar, aplicar, deshacer y permisos. */
class DeleteTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_check_lists_items_and_validates_ids(): void
    {
        $this->enableLeadsV2();
        $lead = $this->makeLead();
        $user = $this->leadsUser(['view']);

        $this->actingAs($user)->getJson(route('admin.leads-v2.delete.check', ['ids' => [$lead->id]]))
            ->assertOk()->assertJsonPath('items.0.id', $lead->id)->assertJsonPath('items.0.label', 'Patricia Gallardo');
        $this->actingAs($user)->getJson(route('admin.leads-v2.delete.check'))
            ->assertStatus(422)->assertJsonPath('errors.ids.0', 'Elige al menos un lead.');
    }

    public function test_apply_and_undo_close_and_reopen(): void
    {
        if (! Lead::supportsInboxClose()) {
            $this->markTestSkipped('Sin columnas inbox_closed_*');
        }
        $this->enableLeadsV2();
        $lead = $this->makeLead();
        $user = $this->leadsUser(['edit']);

        $this->actingAs($user)->postJson(route('admin.leads-v2.delete.apply'), ['ids' => [$lead->id]])->assertOk()->assertJsonPath('closed', [$lead->id]);
        $this->assertTrue($lead->fresh()->isInboxClosed());
        $this->assertNotNull(Lead::find($lead->id), 'El lead no se borra');

        $this->actingAs($user)->postJson(route('admin.leads-v2.delete.undo'), ['ids' => [$lead->id]])->assertOk()->assertJsonPath('reopened', [$lead->id]);
        $this->assertFalse($lead->fresh()->isInboxClosed());
    }

    public function test_apply_needs_edit_and_setting(): void
    {
        $lead = $this->makeLead();
        $this->enableLeadsV2();
        $this->actingAs($this->leadsUser(['view']))->postJson(route('admin.leads-v2.delete.apply'), ['ids' => [$lead->id]])->assertForbidden();

        $this->disableLeadsV2();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.delete.apply'), ['ids' => [$lead->id]])->assertNotFound();
    }
}

<?php

namespace Tests\Feature\TasksV2;

use App\Models\Lead;
use App\Models\Task;
use App\Models\Workflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tareas v2 · huecos contra el diseño aprobado (VentasCRM-tasks.dc.html y TareaVer.dc.html):
 * barra de la vista general (Copiar, Completar resaltado, «Filtro rápido»), Copiar → Crear prellenado,
 * barras de Crear / Editar (grises y Completar / Reabrir), filas de «Por qué existe», Registro y Relacionado.
 */
class DesignGapsTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        $this->enableTasksV2();
    }

    private function makeLead(): Lead
    {
        return Lead::create(['source' => 'formulario', 'status' => 'nuevo', 'contact_name' => 'Gabriela Ortiz Ramírez',
            'contact_company' => 'Lácteos del Bajío', 'contact_phone' => '4773901244', 'last_activity_at' => now()]);
    }

    public function test_vista_general_trae_copiar_completar_resaltado_y_filtro_rapido(): void
    {
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.tasks-v2.index'))->assertOk()
            ->assertSee('Filtro rápido')
            ->assertSee('data-sap-action="copy"', false)
            ->assertSee('Filtro por columna')
            ->getContent();

        $this->assertMatchesRegularExpression('/sap-btn--primary[^>]*data-sap-action="complete"|data-sap-action="complete"[^>]*sap-btn--primary/', $html,
            'Completar es el botón resaltado de la barra (diseño: cls pri)');
        // Orden del diseño: Completar · Reasignar · Posponer | Copiar | Eliminar | Actualizar | Exportar · Imprimir.
        $pos = fn (string $id) => strpos($html, 'data-sap-action="' . $id . '"');
        $this->assertTrue($pos('postpone') < $pos('copy') && $pos('copy') < $pos('delete') && $pos('delete') < $pos('refresh') && $pos('refresh') < $pos('export') && $pos('export') < $pos('print'));
    }

    public function test_copiar_abre_crear_prellenado_con_copia_y_estado_abierto(): void
    {
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();
        $src = $this->makeTask(['title' => 'Visita técnica al cuarto de máquinas', 'status' => 'closed', 'closed_at' => now(), 'priority' => 'alta',
            'assigned_to' => $admin->id, 'taskable_type' => Lead::class, 'taskable_id' => $lead->id, 'description' => 'Llevar medidor.']);

        $this->actingAs($admin)->get(route('admin.tasks-v2.create', ['copy' => $src->id]))->assertOk()
            ->assertSee('value="Visita técnica al cuarto de máquinas (copia)"', false)
            ->assertSee('Llevar medidor.')
            ->assertSee('Gabriela Ortiz Ramírez')
            ->assertSee('"copyOf":"' . $src->folio, false)
            ->assertSee('Borrador sin guardar');

        // Sin copia (o con un id inexistente) el formulario sale vacío.
        $this->actingAs($admin)->get(route('admin.tasks-v2.create', ['copy' => 999999]))->assertOk()
            ->assertDontSee('(copia)')->assertSee('"copyOf":null', false);
    }

    public function test_barras_de_crear_y_editar_como_el_diseno(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);

        $this->actingAs($admin)->get(route('admin.tasks-v2.create'))->assertOk()
            ->assertSee('data-sap-action="x-export"', false)->assertSee('data-sap-action="x-import"', false)
            ->assertSee('Exportar: no aplica en Crear')->assertSee('Importar: no aplica en Crear');

        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()
            ->assertSee('data-sap-action="edit-close"', false)->assertSee('Completar')
            ->assertSee('Exportar: no aplica en Editar');

        $task->update(['status' => 'closed', 'closed_at' => now()]);
        $html = $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-sap-action="edit-close"[\s\S]{0,1200}Reabrir/', $html);
    }

    public function test_completar_devuelve_updated_at_para_el_control_optimista(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);

        $res = $this->actingAs($admin)->postJson(route('admin.tasks-v2.complete', $task))->assertOk()->json();
        $this->assertNotEmpty($res['updated_at']);

        // Guardar desde Editar con la nueva fecha no choca (sin 409) y no reabre la tarea.
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.update', $task), [
            '_method' => 'PUT', 'expected_updated_at' => $res['updated_at'], 'title' => 'Llamar para confirmar teléfono',
            'assigned_to' => $admin->id, 'status' => 'closed',
        ])->assertOk();
        $this->assertSame('closed', $task->fresh()->status);
    }

    public function test_ver_por_que_registro_y_relacionado_como_el_diseno(): void
    {
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();
        $wf = Workflow::create(['name' => 'Lead sin correo', 'type' => 'lead', 'enrollment_trigger' => ['type' => 'manual'],
            'is_active' => true, 'reenrollment_allowed' => false]);
        $task = $this->makeTask(['assigned_to' => $admin->id, 'taskable_type' => Lead::class, 'taskable_id' => $lead->id, 'created_by_workflow_id' => $wf->id]);
        $other = $this->makeTask(['title' => 'Enviar cotización de suavizador', 'taskable_type' => Lead::class, 'taskable_id' => $lead->id]);

        $html = $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Canal del lead')->assertSee($lead->source_label)
            ->assertSee('Se cierra sola')
            ->assertSee('Bandeja de leads')
            ->assertSee('<span role="columnheader">Tarea</span>', false)
            ->assertSee($other->folio)
            ->getContent();

        // Orden de whyRows: Automatización, Disparador, Canal del lead, Se cierra sola.
        $a = strpos($html, '>Automatización<'); $c = strpos($html, '>Canal del lead<'); $s = strpos($html, '>Se cierra sola<');
        $this->assertTrue($a !== false && $a < $c && $c < $s);
        // Datos del registro: ID, Creada, Creada por, Modificada, Cerrada el, Eliminada (sin Folio aparte).
        $reg = substr($html, strpos($html, 'aria-label="Datos del registro"'), 4000);
        $this->assertStringNotContainsString('title="Folio"', $reg);
        $this->assertStringContainsString('title="Creada por"', $reg);
    }

    public function test_editar_sin_notas_apunta_a_la_pestana_general(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);

        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()
            ->assertSee('Aún no hay notas. Escribe una en «Agregar nota» (pestaña General).');
    }
}

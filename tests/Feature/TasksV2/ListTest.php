<?php

namespace Tests\Feature\TasksV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Task;
use App\Models\Workflow;
use App\Services\Tasks\TaskActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tareas v2 — Vista general: interruptor, chips con conteo, filtros, orden, paginación y «Todas» con eliminadas. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00'));
    }

    private function data(array $q = []): array
    {
        return $this->getJson(route('admin.tasks-v2.data', $q))->assertOk()->json();
    }

    private function ids(array $q = []): array
    {
        $ids = array_column($this->data($q)['rows'], 'id');
        sort($ids);

        return $ids;
    }

    /** Escenario del diseño: mía, vencida sin asignar, de hoy, cerrada, sin asignar a futuro y una eliminada. */
    private function scenario($admin, $otro): array
    {
        $a = $this->makeTask(['title' => 'Mía para mañana', 'assigned_to' => $admin->id, 'due_at' => '2026-12-14 10:00:00']);
        $b = $this->makeTask(['title' => 'Cobrar factura vencida F-2291', 'assigned_to' => null, 'due_at' => '2026-12-12 10:00:00', 'priority' => 'alta']);
        $c = $this->makeTask(['title' => 'Llamar hoy', 'assigned_to' => $otro->id, 'status' => 'pending', 'due_at' => '2026-12-13 18:00:00']);
        $d = $this->makeTask(['title' => 'Enviar ficha técnica', 'assigned_to' => $admin->id, 'status' => 'closed', 'due_at' => '2026-12-10 12:00:00', 'priority' => 'baja']);
        $e = $this->makeTask(['title' => 'Sin dueño a fin de mes', 'assigned_to' => null, 'due_at' => '2026-12-30 09:00:00']);
        $f = $this->makeTask(['title' => 'Borrada', 'assigned_to' => $admin->id]);
        app(TaskActions::class)->delete($f, $admin);

        return compact('a', 'b', 'c', 'd', 'e', 'f');
    }

    public function test_sin_interruptor_todo_da_404(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.tasks-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.tasks-v2.data'))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.bulk'), ['action' => 'complete', 'ids' => [1]])->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.export'), ['scope' => 'todos', 'format' => 'csv', 'columns' => ['folio']])->assertNotFound();
    }

    public function test_la_vista_general_pinta_la_hoja_el_tablero_y_las_ligas(): void
    {
        $this->enableTasksV2();
        $res = $this->actingAs($this->makeAdmin())->get(route('admin.tasks-v2.index'));
        $res->assertOk()
            ->assertSee('data-tasks-list', false)
            ->assertSee('Mis tareas')
            ->assertSee('Esta semana')
            ->assertSee('Automatizaciones que crean tareas')
            ->assertSee(route('admin.tasks-v2.data'), false)
            ->assertSee('tasks-list.js', false);
    }

    public function test_chips_con_conteo_y_filtro_de_cada_uno(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $t = $this->scenario($admin, $otro);
        $this->actingAs($admin);

        $counts = $this->data()['counts'];
        $this->assertSame(['todas' => 6, 'mias' => 1, 'vencidas' => 1, 'hoy' => 1, 'semana' => 2, 'sinasignar' => 2, 'completadas' => 1], $counts);

        $this->assertSame([$t['a']->id], $this->ids(['view' => 'mias']));
        $this->assertSame([$t['b']->id], $this->ids(['view' => 'vencidas']));
        $this->assertSame([$t['c']->id], $this->ids(['view' => 'hoy']));
        $this->assertSame([$t['a']->id, $t['c']->id], $this->ids(['view' => 'semana']));
        $this->assertSame([$t['b']->id, $t['e']->id], $this->ids(['view' => 'sinasignar']));
        $this->assertSame([$t['d']->id], $this->ids(['view' => 'completadas']));
        $this->assertCount(6, $this->ids(['view' => 'todas']));
        $this->assertCount(6, $this->ids(), '«Todas» es la variante por omisión');
    }

    public function test_todas_muestra_las_eliminadas_con_quien_las_borro_y_las_demas_no(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $t = $this->scenario($admin, $this->makeAdmin('Jorge', 'Lozano'));
        $this->actingAs($admin);

        $row = collect($this->data(['view' => 'todas'])['rows'])->firstWhere('id', $t['f']->id);
        $this->assertTrue($row['deleted']);
        $this->assertSame('Eliminada por Mariana Ríos', $row['deleted_label']);

        foreach (['mias', 'vencidas', 'hoy', 'semana', 'sinasignar', 'completadas'] as $v) {
            $this->assertNotContains($t['f']->id, $this->ids(['view' => $v]), $v);
        }
        // Los filtros también se aplican sobre «Todas».
        $this->assertSame([$t['f']->id], $this->ids(['view' => 'todas', 'q' => 'Borrada']));
    }

    public function test_filas_con_la_forma_de_la_hoja(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $t = $this->scenario($admin, $this->makeAdmin('Jorge', 'Lozano'));
        $this->actingAs($admin);

        $rows = collect($this->data()['rows'])->keyBy('id');
        $b = $rows[$t['b']->id];
        $this->assertSame($t['b']->folio, $b['folio']);
        $this->assertSame('Sin asignar', $b['owner_label']);
        $this->assertSame('overdue', $b['due_state']);
        $this->assertStringContainsString('· vencida', $b['due_text']);
        $this->assertSame('Abierto', $b['status_label']);
        $this->assertSame('Alta', $b['priority_label']);
        $this->assertSame('Manual', $b['origin_label']);
        $this->assertSame(route('admin.tasks-v2.show', $t['b']->id), $b['url']);
        $this->assertStringContainsString('· hoy', $rows[$t['c']->id]['due_text']);
        $this->assertStringNotContainsString('vencida', $rows[$t['d']->id]['due_text'], 'Las cerradas no se marcan vencidas');
    }

    public function test_filtros_busqueda_estado_prioridad_responsable_origen_y_relacionado(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $t = $this->scenario($admin, $otro);

        $lead = Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_email' => 'g@b.test', 'contact_name' => 'Gabriela Ortiz Ramírez', 'last_activity_at' => now()]);
        $wf = Workflow::create(['name' => 'Lead sin correo', 'type' => 'deal', 'enrollment_trigger' => [], 'is_active' => true]);
        $g = $this->makeTask(['title' => 'Pedir email por WhatsApp', 'taskable_type' => Lead::class, 'taskable_id' => $lead->id, 'created_by_workflow_id' => $wf->id, 'description' => 'Formulario del sitio sin correo']);
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Paz', 'company' => 'Hospital San Rafael', 'email' => 'h' . uniqid() . '@x.test',
            'phone' => '5555555555', 'password_hash' => bcrypt('secret'), 'document_type' => 'ine', 'source' => 'admin', 'status' => 'active']);
        $h = $this->makeTask(['title' => 'Cobranza', 'taskable_type' => Customer::class, 'taskable_id' => $customer->id]);
        $this->actingAs($admin);

        $this->assertSame([$t['b']->id], $this->ids(['q' => 'f-2291']));
        $this->assertSame([$g->id], $this->ids(['q' => 'formulario del sitio']), 'Busca en la descripción');
        $this->assertSame([$g->id], $this->ids(['q' => $g->folio]), 'Busca por folio TAR-…');
        $this->assertSame([$g->id], $this->ids(['q' => 'Gabriela Ortiz']), 'Busca en el registro relacionado (lead)');
        $this->assertSame([$h->id], $this->ids(['q' => 'San Rafael']), 'Busca en el registro relacionado (cliente)');

        $this->assertSame([$t['c']->id], $this->ids(['est' => 'pending']));
        $this->assertSame([$t['d']->id], $this->ids(['pr' => 'baja']));
        $this->assertSame([$t['c']->id], $this->ids(['owner' => $otro->id]));
        $sin = $this->ids(['owner' => 'sin']);
        $this->assertContains($t['b']->id, $sin);
        $this->assertNotContains($t['a']->id, $sin);
        $this->assertSame([$g->id], $this->ids(['ori' => 'auto']));
        $this->assertNotContains($g->id, $this->ids(['ori' => 'manual']));
        $this->assertSame([$g->id], $this->ids(['relT' => 'lead']));
        $this->assertSame([$h->id], $this->ids(['relT' => 'cliente']));

        $row = collect($this->data(['relT' => 'lead'])['rows'])->first();
        $this->assertSame('Lead · Gabriela Ortiz Ramírez', $row['related_text']);
        $this->assertSame('Automatización · Lead sin correo', $row['origin_label']);
        $this->assertNotNull($row['related']['url']);

        // Filtros combinados con un chip.
        $this->assertSame([], $this->ids(['view' => 'completadas', 'pr' => 'alta']));
    }

    public function test_orden_y_paginacion_del_servidor(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $t = $this->scenario($admin, $this->makeAdmin('Jorge', 'Lozano'));
        $this->actingAs($admin);

        $d = $this->data(['view' => 'semana', 'sort_col' => 'due_at', 'sort_dir' => 'desc']);
        $this->assertSame([$t['a']->id, $t['c']->id], array_column($d['rows'], 'id'));

        $p = $this->data(['sort_col' => 'folio', 'sort_dir' => 'asc', 'per_page' => 2, 'page' => 2]);
        $this->assertSame(6, $p['total']);
        $this->assertSame(3, $p['last_page']);
        $this->assertSame(2, $p['page']);
        $this->assertSame([$t['c']->id, $t['d']->id], array_column($p['rows'], 'id'));

        $this->assertSame($t['b']->id, $this->data(['sort_col' => 'priority', 'sort_dir' => 'desc'])['rows'][0]['id'], 'Alta primero');
        $all = $this->data(['per_page' => 'all']);
        $this->assertCount(6, $all['rows']);
    }
}

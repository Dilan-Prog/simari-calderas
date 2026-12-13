<?php

namespace Tests\Feature\TasksV2;

use App\Services\Tasks\TaskActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Tareas v2 — panel Exportar: grupos del diseño (Tarea, Fechas, Asignación y origen), xlsx y csv, alcances. */
class ExportTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00'));
        $this->enableTasksV2();
    }

    private function sheetRows($response): array
    {
        $file = $response->baseResponse->getFile()->getPathname();

        return IOFactory::load($file)->getActiveSheet()->toArray(null, false, false, false);
    }

    public function test_catalogo_con_los_grupos_y_formatos_del_diseno(): void
    {
        $admin = $this->makeAdmin();
        $this->makeTask(['due_at' => '2026-12-10 10:00:00']);
        $this->makeTask();
        $gone = $this->makeTask();
        app(TaskActions::class)->delete($gone, $admin);

        $res = $this->actingAs($admin)->getJson(route('admin.tasks-v2.export.columns', ['filters' => ['view' => 'vencidas']]))->assertOk();
        $this->assertSame(['Tarea', 'Fechas', 'Asignación y origen'], collect($res->json('groups'))->pluck('label')->all());
        $cols = collect($res->json('columns'));
        $this->assertSame(['Folio', 'Título', 'Tipo', 'Prioridad', 'Estado', 'Descripción'], $cols->where('group', 'tarea')->pluck('label')->values()->all());
        $this->assertSame(['Vence', 'Creada', 'Cerrada el'], $cols->where('group', 'fechas')->pluck('label')->values()->all());
        $this->assertSame(['Responsable', 'Origen', 'Relacionado con'], $cols->where('group', 'asignacion')->pluck('label')->values()->all());
        $this->assertSame(['xlsx', 'csv'], collect($res->json('formats'))->pluck('id')->all());
        $res->assertJsonPath('counts.all', 2)->assertJsonPath('counts.filtered', 1);
    }

    public function test_csv_de_todas_sin_eliminadas(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask(['title' => 'Cotizar suavizador ñandú', 'assigned_to' => $admin->id, 'priority' => 'alta']);
        $gone = $this->makeTask(['title' => 'Borrada']);
        app(TaskActions::class)->delete($gone, $admin);

        $res = $this->actingAs($admin)->post(route('admin.tasks-v2.export'), [
            'scope' => 'todos', 'format' => 'csv', 'columns' => ['owner', 'folio', 'title', 'priority', 'no_existe'],
        ])->assertOk();

        $this->assertStringContainsString('tareas_2026-12-13.csv', $res->headers->get('Content-Disposition'));
        $rows = $this->sheetRows($res);
        $this->assertSame(['Folio', 'Título', 'Prioridad', 'Responsable'], $rows[0], 'Orden del catálogo, sin columnas desconocidas');
        $this->assertCount(2, $rows);
        $this->assertSame([$a->folio, 'Cotizar suavizador ñandú', 'Alta', 'Mariana Ríos'], $rows[1]);
    }

    public function test_xlsx_de_seleccionadas_y_de_filtradas(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask(['title' => 'Vencida', 'due_at' => '2026-12-12 10:00:00']);
        $b = $this->makeTask(['title' => 'Cerrada', 'status' => 'closed', 'closed_at' => '2026-12-11 09:30:00']);
        $this->makeTask(['title' => 'Futura']);
        $this->actingAs($admin);

        $res = $this->post(route('admin.tasks-v2.export'), [
            'scope' => 'seleccionados', 'format' => 'xlsx', 'ids' => [$b->id], 'columns' => ['folio', 'status', 'closed_at', 'origin'], 'filename' => 'Mis tareas',
        ])->assertOk();
        $this->assertStringContainsString('mis_tareas.xlsx', $res->headers->get('Content-Disposition'));
        $rows = $this->sheetRows($res);
        $this->assertSame(['Folio', 'Estado', 'Cerrada el', 'Origen'], $rows[0]);
        $this->assertSame([$b->folio, 'Cerrada', '11 dic 2026 09:30', 'Manual'], $rows[1]);

        $rows = $this->sheetRows($this->post(route('admin.tasks-v2.export'), [
            'scope' => 'filtrados', 'format' => 'xlsx', 'filters' => ['view' => 'vencidas'], 'columns' => ['title', 'due_at'],
        ])->assertOk());
        $this->assertSame([['Título', 'Vence'], ['Vencida', '12 dic 2026 10:00']], $rows);
    }

    public function test_validaciones(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->postJson(route('admin.tasks-v2.export'), ['scope' => 'todos', 'format' => 'csv', 'columns' => []])->assertStatus(422);
        $this->postJson(route('admin.tasks-v2.export'), ['scope' => 'todos', 'format' => 'pdf', 'columns' => ['folio']])->assertStatus(422);
        $this->postJson(route('admin.tasks-v2.export'), ['scope' => 'seleccionados', 'format' => 'csv', 'columns' => ['folio']])->assertStatus(422);
    }
}

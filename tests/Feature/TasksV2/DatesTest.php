<?php

namespace Tests\Feature\TasksV2;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Tareas v2 · fechas con el formato único de la capa SAP: se muestran DD/MM/AAAA (con hora «DD/MM/AAAA HH:MM»)
 * en la hoja, el tablero, Exportar y la ficha; «Vence · fecha» es un campo con calendario (data-sap-date) que
 * sigue enviando aaaa-mm-dd. Los tiempos relativos («Vencida hace 16 h») no cambian.
 */
class DatesTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    private const OLD = '/\b\d{2} (ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic)\b/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        $this->enableTasksV2();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hoja_y_tablero_usan_dd_mm_aaaa(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['due_at' => Carbon::create(2030, 12, 2, 18, 0), 'status' => 'closed', 'closed_at' => Carbon::create(2030, 12, 3, 9, 5)]);

        $rows = collect($this->actingAs($admin)->getJson(route('admin.tasks-v2.data'))->assertOk()->json('rows'))->keyBy('id');
        $r = $rows[$task->id];
        $this->assertSame('02/12/2030 18:00', $r['due_text']);
        $this->assertSame('02/12/2030 18:00', $r['due_short']);
        $this->assertSame('02/12/2030 18:00', $r['due_label']);
        $this->assertSame('03/12/2030 09:05', $r['closed_label']);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $r['created_label']);
    }

    public function test_ficha_ver_y_editar_sin_fechas_con_mes_en_letra_y_campo_con_calendario(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => Carbon::create(2030, 12, 2, 18, 0)]);
        $task->notes()->create(['body' => 'Nota de prueba', 'user_id' => $admin->id]);

        $html = $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('02/12/2030 18:00')
            ->getContent();
        $this->assertDoesNotMatchRegularExpression(self::OLD, strip_tags($html), 'Ninguna fecha «02 dic 2030» en Ver');

        $edit = $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()
            ->assertSee('data-sap-date', false)
            ->assertSee('name="due_date"', false)
            ->assertSee('value="2030-12-02"', false)
            ->assertSee('DD/MM/AAAA · calendario con F4')
            ->assertSee('02/12/2030 18:00')
            ->getContent();
        $this->assertDoesNotMatchRegularExpression(self::OLD, strip_tags($edit), 'Ninguna fecha «02 dic 2030» en Editar');

        $this->actingAs($admin)->get(route('admin.tasks-v2.create'))->assertOk()->assertSee('data-sap-date', false);
    }

    public function test_acciones_y_exportar_responden_dd_mm_aaaa(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => Carbon::create(2030, 12, 2, 18, 0)]);

        $msg = $this->actingAs($admin)->postJson(route('admin.tasks-v2.postpone', $task), ['by' => '1d'])->assertOk()->json('message');
        $this->assertStringContainsString('vence 03/12/2030 18:00', $msg);

        $note = $this->actingAs($admin)->postJson(route('admin.tasks-v2.notes.store', $task), ['body' => 'Hola'])->assertCreated()->json();
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $note['note']['when']);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $note['event']['when']);

        $this->assertSame('03/12/2030 18:00', Task::find($task->id) ? \App\Support\TasksV2\TaskRow::make($task->fresh())['due_label'] : null);
    }
}

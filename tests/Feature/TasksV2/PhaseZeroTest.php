<?php

namespace Tests\Feature\TasksV2;

use App\Models\AdminNotification;
use App\Models\Task;
use App\Services\Tasks\TaskActions;
use App\Support\SapTasksUi;
use App\Support\TasksV2\TaskRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 0 de Tareas v2: interruptor, redirección de las clásicas, recordatorios y acciones compartidas. */
class PhaseZeroTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_el_interruptor_exige_el_setting_y_el_permiso_tasks_v2(): void
    {
        $admin = $this->makeAdmin();
        $this->assertFalse(SapTasksUi::enabled($admin));
        $this->enableTasksV2();
        $this->assertTrue(SapTasksUi::enabled($admin));

        $sinPermiso = $this->userWith([['deals', 'view']]);
        $this->assertFalse(SapTasksUi::enabled($sinPermiso));
        $conPermiso = $this->userWith([['tasks-v2', 'view']], 'Ventas');
        $this->assertTrue(SapTasksUi::enabled($conPermiso));
    }

    public function test_las_clasicas_redirigen_solo_con_el_default_y_clasica_1_se_queda(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $this->enableTasksV2(false);
        $this->actingAs($admin)->get(route('admin.tasks.index'))->assertOk();

        $this->enableTasksV2(true);
        $this->actingAs($admin)->get(route('admin.tasks.index'))->assertRedirect(route('admin.tasks-v2.index'));
        $this->actingAs($admin)->get(route('admin.tasks.show', $task))->assertRedirect(route('admin.tasks-v2.show', $task));
        $this->actingAs($admin)->get(route('admin.tasks.index', ['clasica' => 1]))->assertOk();
        // La preferencia por la clásica dura la sesión.
        $this->actingAs($admin)->get(route('admin.tasks.index'))->assertOk();
    }

    public function test_recordatorio_se_envia_una_vez_y_se_reprograma_al_cambiar_la_fecha(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addMinutes(30), 'remind_offset' => '1h', 'remind_via' => 'panel']);
        $later = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addDays(3), 'remind_offset' => '1h']);

        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->assertNotNull($task->fresh()->reminded_at);
        $this->assertNull($later->fresh()->reminded_at);
        $this->assertSame(1, AdminNotification::where('subject_type', 'task')->where('subject_id', $task->id)->where('title', 'like', 'Recordatorio%')->count());

        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->assertSame(1, AdminNotification::where('subject_type', 'task')->where('subject_id', $task->id)->where('title', 'like', 'Recordatorio%')->count());

        $task->update(['due_at' => now()->addDays(2)]);
        $this->assertNull($task->fresh()->reminded_at);
    }

    public function test_acciones_registran_el_historial_como_el_clasico(): void
    {
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $task = $this->makeTask(['due_at' => now()->setTime(10, 0)->addDay()]);
        $a = app(TaskActions::class);

        $this->assertTrue($a->complete($task, $admin));
        $this->assertNotNull($task->fresh()->closed_at);
        $this->assertFalse($a->complete($task->fresh(), $admin));
        $this->assertTrue($a->reopen($task->fresh(), $admin));
        $this->assertSame('open', $task->fresh()->status);
        $this->assertNotNull($task->fresh()->closed_at, 'closed_at se conserva al reabrir');

        $this->assertTrue($a->reassign($task->fresh(), $otro->id, $admin));
        $this->assertTrue($a->postpone($task->fresh(), '3d', $admin));
        $this->assertSame(now()->setTime(10, 0)->addDays(4)->format('Y-m-d H:i'), $task->fresh()->due_at->format('Y-m-d H:i'));
        $this->assertTrue($a->setPriority($task->fresh(), 'alta', $admin));

        $this->assertTrue($a->delete($task->fresh(), $admin));
        $trashed = Task::withTrashed()->find($task->id);
        $this->assertTrue($trashed->trashed());
        $this->assertSame($admin->id, (int) $trashed->deleted_by);
        $this->assertTrue($a->restore($trashed, $admin));
        $this->assertNull(Task::find($task->id)->deleted_by);

        $titles = $task->events()->pluck('title')->all();
        $this->assertContains('Estatus actualizado a «Cerrada»', $titles);
        $this->assertContains('Responsable cambiado a Jorge Lozano', $titles);
        $this->assertContains('Tarea eliminada', $titles);
        $this->assertContains('Tarea restaurada', $titles);
    }

    public function test_task_row_calcula_folio_estado_de_fecha_y_origen(): void
    {
        $this->makeAdmin();
        $vencida = $this->makeTask(['due_at' => now()->subHour()]);
        $cerrada = $this->makeTask(['due_at' => now()->subDay(), 'status' => 'closed']);
        $semana = $this->makeTask(['due_at' => now()->addDays(3)]);

        $rows = TaskRow::query()->whereIn('id', [$vencida->id, $cerrada->id, $semana->id])->get()->keyBy('id');
        $this->assertSame('TAR-' . str_pad((string) $vencida->id, 4, '0', STR_PAD_LEFT), $vencida->folio);
        $this->assertSame('overdue', TaskRow::make($rows[$vencida->id])['due_state']);
        $this->assertSame('closed', TaskRow::make($rows[$cerrada->id])['due_state']);
        $this->assertSame('week', TaskRow::make($rows[$semana->id])['due_state']);
        $this->assertSame('manual', TaskRow::make($rows[$semana->id])['origin']['key']);
    }
}

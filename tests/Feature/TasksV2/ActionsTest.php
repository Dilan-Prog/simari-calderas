<?php

namespace Tests\Feature\TasksV2;

use App\Models\Lead;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tareas v2 · acciones de una tarea (ActionsController). */
class ActionsTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_sin_interruptor_responde_404(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.complete', $task))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.tasks-v2.dependencies', $task))->assertNotFound();
        $this->assertSame('open', $task->fresh()->status);
    }

    public function test_completar_y_reabrir(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.complete', $task))->assertOk()
            ->assertJsonPath('changed', true)->assertJsonPath('task.status', 'closed');
        $closedAt = $task->fresh()->closed_at;
        $this->assertNotNull($closedAt);
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.complete', $task))->assertOk()->assertJsonPath('changed', false);

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.reopen', $task))->assertOk()->assertJsonPath('task.status', 'open');
        $this->assertEquals($closedAt->format('Y-m-d H:i:s'), $task->fresh()->closed_at->format('Y-m-d H:i:s'));
        $this->assertSame(['Estatus actualizado a «Cerrada»', 'Estatus actualizado a «Abierto»'], $task->events()->orderBy('id')->pluck('title')->all());
    }

    public function test_formulario_normal_redirige_a_la_ficha(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $this->actingAs($admin)->post(route('admin.tasks-v2.complete', $task))->assertRedirect(route('admin.tasks-v2.show', $task));
        $this->assertSame('closed', $task->fresh()->status);
    }

    public function test_reasignar_y_quitar_responsable(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $task = $this->makeTask(['assigned_to' => $admin->id]);

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.reassign', $task), ['user_id' => $otro->id])->assertOk()->assertJsonPath('task.owner', 'Jorge Lozano');
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.reassign', $task), ['user_id' => null])->assertOk();
        $this->assertNull($task->fresh()->assigned_to);
        $this->assertSame(['Responsable cambiado a Jorge Lozano', 'Responsable cambiado a Sin asignar'], $task->events()->orderBy('id')->pluck('title')->all());

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.reassign', $task), ['user_id' => 999999])->assertStatus(422);
    }

    public function test_posponer(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $due = now()->addDay()->setTime(16, 0)->startOfMinute();
        $task = $this->makeTask(['due_at' => $due]);

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.postpone', $task), ['by' => '3d'])->assertOk()->assertJsonPath('changed', true);
        $this->assertSame($due->copy()->addDays(3)->format('Y-m-d H:i'), $task->fresh()->due_at->format('Y-m-d H:i'));
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.postpone', $task), ['by' => '2y'])->assertStatus(422);

        $task->update(['status' => 'closed']);
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.postpone', $task), ['by' => '1d'])->assertStatus(422)
            ->assertJsonPath('message', 'Las tareas cerradas no se posponen: reábrela primero.');
    }

    public function test_nota(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $res = $this->actingAs($admin)->postJson(route('admin.tasks-v2.notes.store', $task), ['body' => '  Le escribí por WhatsApp.  ']);
        $res->assertCreated()->assertJsonPath('note.body', 'Le escribí por WhatsApp.')->assertJsonPath('note.who', $admin->full_name);
        $this->assertSame(1, $task->notes()->count());
        $this->assertTrue($task->events()->where('type', 'note')->where('title', 'Nota agregada')->exists());

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.notes.store', $task), ['body' => ''])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.notes.store', $task), ['body' => str_repeat('a', 2001)])->assertStatus(422);
    }

    public function test_dependencias_solo_avisan(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $lead = Lead::create(['source' => 'formulario', 'status' => 'nuevo', 'contact_name' => 'Gabriela Ortiz', 'last_activity_at' => now()]);
        $task = $this->makeTask(['taskable_type' => Lead::class, 'taskable_id' => $lead->id, 'due_at' => now()->subDay()]);
        $task->notes()->create(['body' => 'x', 'user_id' => $admin->id]);
        $task->logEvent('note', 'Nota agregada', $admin->id);

        $res = $this->actingAs($admin)->getJson(route('admin.tasks-v2.dependencies', $task));
        $res->assertOk()->assertJsonPath('task.folio', $task->folio)->assertJsonPath('blocking', [])->assertJsonPath('alternative.available', true);
        $labels = collect($res->json('warnings'))->pluck('label')->implode(' | ');
        $this->assertStringContainsString('1 nota y 1 movimiento', $labels);
        $this->assertStringContainsString('Tareas vencidas', $labels);
        $this->assertStringContainsString('Eliminada por ' . $admin->full_name, $labels);
    }

    public function test_eliminar_y_restaurar(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $res = $this->actingAs($admin)->deleteJson(route('admin.tasks-v2.destroy', $task));
        $res->assertOk()->assertJsonPath('undo_url', route('admin.tasks-v2.restore', $task->id));
        $this->assertSoftDeleted('tasks', ['id' => $task->id, 'deleted_by' => $admin->id]);

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.complete', $task->id))->assertNotFound();

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.restore', $task->id))->assertOk()->assertJsonPath('task.deleted', false);
        $fresh = Task::find($task->id);
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->deleted_by);
        $this->assertSame(['Tarea eliminada', 'Tarea restaurada'], $fresh->events()->orderBy('id')->pluck('title')->all());
    }
}

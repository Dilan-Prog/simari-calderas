<?php

namespace Tests\Feature\DealsV2;

use App\Models\Deal;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Negocios v2 · «Agendar tarea» (App\Models\Task ligada al negocio) y completar / reabrir desde la ficha. */
class TaskTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    public function test_agendar_tarea_la_liga_al_negocio(): void
    {
        $this->enableDealsV2();
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $owner = $this->userWith([['deals', 'view']], 'Ventas');
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $res = $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', [
            'title' => 'Llamar para confirmar recepción', 'due_date' => '2027-01-10', 'due_time' => '16:00',
            'priority' => 'alta', 'type' => 'llamada', 'assigned_to' => $owner->id, 'description' => 'Preguntar por el director',
        ]);

        $res->assertCreated()->assertJsonPath('task.title', 'Llamar para confirmar recepción');
        $task = Task::first();
        $this->assertSame(Deal::class, $task->taskable_type);
        $this->assertSame($deal->id, $task->taskable_id);
        $this->assertSame($owner->id, $task->assigned_to);
        $this->assertSame('2027-01-10 16:00', $task->due_at->format('Y-m-d H:i'));
        $this->assertSame('alta', $task->priority);
        $this->assertSame('open', $task->status);
        $this->assertTrue($task->events()->where('type', 'created')->exists());
        $this->assertSame($task->id, $deal->fresh()->openTasksForRow->first()->id);
    }

    public function test_sin_responsable_queda_el_usuario_y_sin_titulo_da_422(): void
    {
        $this->enableDealsV2();
        $this->actingAs($admin = $this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', ['title' => ''])
            ->assertStatus(422)->assertJsonPath('errors.title.0', 'Escribe el título de la tarea.');
        $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', ['title' => 'Sin fecha', 'priority' => 'urgente'])
            ->assertStatus(422)->assertJsonValidationErrors('priority');

        $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', ['title' => 'Sin fecha'])->assertCreated();
        $t = Task::first();
        $this->assertSame($admin->id, $t->assigned_to);
        $this->assertNull($t->due_at);
        $this->assertSame('media', $t->priority);
    }

    public function test_agendar_tarea_requiere_editar_negocios(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->actingAs($this->userWith([['deals', 'view'], ['deals-v2', 'view']]));

        $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', ['title' => 'X'])->assertForbidden();
        $this->assertSame(0, Task::count());
    }

    public function test_completar_y_reabrir(): void
    {
        $this->enableDealsV2();
        $this->actingAs($admin = $this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $task = $deal->tasks()->create(['title' => 'Visita técnica', 'status' => 'open', 'assigned_to' => $admin->id]);

        $this->postJson('/admin/negocios-v2/tareas/' . $task->id . '/completar')->assertOk()->assertJsonPath('task.status', 'closed');
        $task->refresh();
        $this->assertSame('closed', $task->status);
        $this->assertNotNull($task->closed_at);
        $this->assertTrue($task->events()->where('type', 'status')->exists());

        $this->postJson('/admin/negocios-v2/tareas/' . $task->id . '/completar')->assertOk()->assertJsonPath('task.status', 'open');
        $this->assertSame('open', $task->fresh()->status);
    }

    public function test_completar_una_tarea_que_no_es_de_negocio_da_404(): void
    {
        $this->enableDealsV2();
        $this->actingAs($admin = $this->makeAdmin());
        $task = Task::create(['title' => 'Suelta', 'status' => 'open', 'assigned_to' => $admin->id]);

        $this->postJson('/admin/negocios-v2/tareas/' . $task->id . '/completar')->assertNotFound();
    }
}

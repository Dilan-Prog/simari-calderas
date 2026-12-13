<?php

namespace Tests\Feature\TasksV2;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tareas v2 — acciones en lote de la hoja y el tablero (todo pasa por TaskActions y queda en task_events). */
class BulkTest extends TestCase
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

    private function bulk(array $body)
    {
        return $this->postJson(route('admin.tasks-v2.bulk'), $body);
    }

    private function titles(Task $t): array
    {
        return $t->events()->pluck('title')->all();
    }

    public function test_completar_varias_registra_el_historial_y_devuelve_el_estado_anterior(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask(['status' => 'pending']);
        $b = $this->makeTask();
        $c = $this->makeTask(['status' => 'closed']);
        $this->actingAs($admin);

        $res = $this->bulk(['action' => 'complete', 'ids' => [$a->id, $b->id, $c->id]])->assertOk();
        $res->assertJsonPath('updated', 2)->assertJsonPath("previous.{$a->id}", 'pending')->assertJsonPath("previous.{$b->id}", 'open');
        $this->assertStringContainsString('2 tareas', $res->json('message'));
        $this->assertSame('closed', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->closed_at);
        $this->assertContains('Estatus actualizado a «Cerrada»', $this->titles($a));
        $this->assertNotContains('Estatus actualizado a «Cerrada»', $this->titles($c), 'La ya cerrada no se toca');

        // Deshacer: regresa cada una a su estado anterior.
        $this->bulk(['action' => 'status', 'ids' => [$a->id, $b->id], 'values' => [$a->id => 'pending', $b->id => 'open']])->assertOk();
        $this->assertSame('pending', $a->fresh()->status);
        $this->assertSame('open', $b->fresh()->status);
    }

    public function test_cambiar_estado_desde_el_tablero(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask();
        $this->actingAs($admin);

        $this->bulk(['action' => 'status', 'ids' => [$a->id], 'status' => 'in_review'])->assertOk()->assertJsonPath("previous.{$a->id}", 'open');
        $this->assertSame('in_review', $a->fresh()->status);
        $this->assertContains('Estatus actualizado a «En Revisión»', $this->titles($a));
        $this->bulk(['action' => 'status', 'ids' => [$a->id], 'status' => 'nada'])->assertStatus(422);
    }

    public function test_reasignar_y_quitar_responsable(): void
    {
        $admin = $this->makeAdmin();
        $jorge = $this->makeAdmin('Jorge', 'Lozano');
        $a = $this->makeTask(['assigned_to' => $admin->id]);
        $b = $this->makeTask();
        $this->actingAs($admin);

        $res = $this->bulk(['action' => 'reassign', 'ids' => [$a->id, $b->id], 'user_id' => $jorge->id])->assertOk();
        $res->assertJsonPath("previous.{$a->id}", $admin->id)->assertJsonPath("previous.{$b->id}", null);
        $this->assertSame($jorge->id, (int) $a->fresh()->assigned_to);
        $this->assertContains('Responsable cambiado a Jorge Lozano', $this->titles($b));

        $this->bulk(['action' => 'reassign', 'ids' => [$a->id], 'user_id' => null])->assertOk();
        $this->assertNull($a->fresh()->assigned_to);
        $this->assertContains('Responsable cambiado a Sin asignar', $this->titles($a));

        $this->bulk(['action' => 'reassign', 'ids' => [$a->id], 'user_id' => 999999])->assertStatus(422);
    }

    public function test_posponer_mueve_la_fecha_y_se_puede_deshacer(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask(['due_at' => '2026-12-12 10:00:00']);
        $b = $this->makeTask(['due_at' => null]);
        $this->actingAs($admin);

        $res = $this->bulk(['action' => 'postpone', 'ids' => [$a->id, $b->id], 'by' => '1w'])->assertOk();
        $this->assertSame('2026-12-19 10:00', $a->fresh()->due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 09:00', $b->fresh()->due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-12 10:00', $res->json("previous.{$a->id}"));
        $this->assertNull($res->json("previous.{$b->id}"));
        $this->assertContains('Fecha límite cambiada: 12/12/2026 10:00 → 19/12/2026 10:00', $this->titles($a));

        $this->bulk(['action' => 'due', 'ids' => [$a->id, $b->id], 'values' => [$a->id => '2026-12-12 10:00', $b->id => null]])->assertOk();
        $this->assertSame('2026-12-12 10:00', $a->fresh()->due_at->format('Y-m-d H:i'));
        $this->assertNull($b->fresh()->due_at);

        $this->bulk(['action' => 'postpone', 'ids' => [$a->id], 'by' => '2y'])->assertStatus(422);
    }

    public function test_cambiar_prioridad(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask(['priority' => 'media']);
        $this->actingAs($admin);

        $this->bulk(['action' => 'priority', 'ids' => [$a->id], 'priority' => 'alta'])->assertOk()->assertJsonPath("previous.{$a->id}", 'media');
        $this->assertSame('alta', $a->fresh()->priority);
        $this->assertContains('Prioridad cambiada: Media → Alta', $this->titles($a));
        $this->bulk(['action' => 'priority', 'ids' => [$a->id], 'priority' => 'urgente'])->assertStatus(422);
    }

    public function test_eliminar_es_borrado_logico_y_deshacer_restaura(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask();
        $b = $this->makeTask();
        $this->actingAs($admin);

        $res = $this->bulk(['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('updated', 2);
        $this->assertStringContainsString('Eliminar', $res->json('message'));
        $trashed = Task::withTrashed()->find($a->id);
        $this->assertTrue($trashed->trashed());
        $this->assertSame($admin->id, (int) $trashed->deleted_by);
        $this->assertContains('Tarea eliminada', $this->titles($a));

        $this->bulk(['action' => 'restore', 'ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('updated', 2);
        $this->assertFalse(Task::find($a->id)->trashed());
        $this->assertNull(Task::find($a->id)->deleted_by);
        $this->assertContains('Tarea restaurada', $this->titles($a));
    }

    public function test_las_eliminadas_no_reciben_otras_acciones_y_validaciones(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeTask();
        $this->actingAs($admin);
        $this->bulk(['action' => 'delete', 'ids' => [$a->id]])->assertOk();

        $this->bulk(['action' => 'complete', 'ids' => [$a->id]])->assertOk()->assertJsonPath('updated', 0);
        $this->assertSame('open', Task::withTrashed()->find($a->id)->status);

        $this->bulk(['action' => 'borrar_todo', 'ids' => [$a->id]])->assertStatus(422);
        $this->bulk(['action' => 'complete', 'ids' => []])->assertStatus(422);
    }
}

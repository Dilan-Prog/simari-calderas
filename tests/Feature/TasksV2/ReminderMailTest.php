<?php

namespace Tests\Feature\TasksV2;

use App\Mail\TaskReminderMail;
use App\Models\AdminNotification;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Tareas v2 · Recordatorio por correo (tasks:send-reminders + «Avisar por» en la ficha). */
class ReminderMailTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    private function panelNotices(Task $task): int
    {
        return AdminNotification::where('subject_type', 'task')->where('subject_id', $task->id)->where('title', 'like', 'Recordatorio%')->count();
    }

    public function test_correo_envia_al_responsable_ademas_del_panel_y_registra_movimiento(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addMinutes(30), 'remind_offset' => '1h', 'remind_via' => 'correo']);

        $this->artisan('tasks:send-reminders')->assertSuccessful();

        Mail::assertSent(TaskReminderMail::class, fn (TaskReminderMail $m) => $m->hasTo($admin->email) && $m->task->is($task));
        Mail::assertSent(TaskReminderMail::class, 1);
        $this->assertSame(1, $this->panelNotices($task));
        $this->assertNotNull($task->fresh()->reminded_at);
        $event = $task->events()->where('type', 'reminder')->first();
        $this->assertNotNull($event);
        $this->assertSame('Recordatorio enviado por correo a ' . $admin->full_name, $event->title);
        // El movimiento no genera otra notificación.
        $this->assertSame(0, AdminNotification::where('subject_type', 'task')->where('subject_id', $task->id)->where('title', $task->title)->count());

        // La segunda corrida no reenvía.
        $this->artisan('tasks:send-reminders')->assertSuccessful();
        Mail::assertSent(TaskReminderMail::class, 1);
        $this->assertSame(1, $task->events()->where('type', 'reminder')->count());
    }

    public function test_correo_se_renderiza_con_folio_y_boton(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'priority' => 'alta', 'related_reference' => 'Pedido 77', 'remind_offset' => '1h', 'remind_via' => 'correo']);

        $html = (new TaskReminderMail($task))->render();
        $this->assertStringContainsString($task->folio, $html);
        $this->assertStringContainsString('Abrir tarea', $html);
        $this->assertStringContainsString(route('admin.tasks.show', $task), $html);
        $this->assertStringContainsString('Pedido 77', $html);

        $this->enableTasksV2();
        $this->assertStringContainsString(route('admin.tasks-v2.show', $task), (new TaskReminderMail($task))->render());
    }

    public function test_panel_no_envia_correo(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addMinutes(30), 'remind_offset' => '1h', 'remind_via' => 'panel']);

        $this->artisan('tasks:send-reminders')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(1, $this->panelNotices($task));
        $this->assertSame('Recordatorio enviado en el panel', $task->events()->where('type', 'reminder')->value('title'));
    }

    public function test_sin_responsable_solo_panel(): void
    {
        Mail::fake();
        $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => null, 'due_at' => now()->addMinutes(30), 'remind_offset' => '1h', 'remind_via' => 'correo']);

        $this->artisan('tasks:send-reminders')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertNotNull($task->fresh()->reminded_at);
        $this->assertStringContainsString('sin responsable', $task->events()->where('type', 'reminder')->value('title'));
    }

    public function test_falla_del_correo_no_bloquea_panel_ni_reminded_at(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addMinutes(30), 'remind_offset' => '1h', 'remind_via' => 'correo']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));

        $this->artisan('tasks:send-reminders')->assertSuccessful();

        $this->assertSame(1, $this->panelNotices($task));
        $this->assertNotNull($task->fresh()->reminded_at);
        $this->assertStringContainsString('no se pudo enviar', $task->events()->where('type', 'reminder')->value('title'));
    }

    public function test_validacion_acepta_correo_y_rechaza_whatsapp(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $base = ['title' => 'Llamar', 'assigned_to' => $admin->id, 'due_date' => now()->addDay()->toDateString(), 'due_time' => '16:30', 'remind_offset' => '1h'];

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), $base + ['remind_via' => 'correo'])->assertCreated();
        $this->assertSame('correo', Task::latest('id')->value('remind_via'));

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), $base + ['remind_via' => 'whatsapp'])
            ->assertStatus(422)->assertJsonValidationErrors('remind_via');
    }

    public function test_ficha_muestra_avisar_por_correo_y_estado_enviado(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'remind_offset' => '1h', 'remind_via' => 'correo']);

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Correo (a ' . $admin->email . ')');

        $task->forceFill(['reminded_at' => now()->setTime(9, 5)])->saveQuietly();
        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('09:05 por correo');

        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()
            ->assertSee('value="correo" checked', false)
            ->assertSee('solo se envía WhatsApp a clientes desde sus conversaciones');
    }
}

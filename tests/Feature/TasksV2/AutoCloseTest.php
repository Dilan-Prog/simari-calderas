<?php

namespace Tests\Feature\TasksV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Task;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\Workflow;
use App\Models\WorkflowEnrollment;
use App\Models\WorkflowStep;
use App\Services\Tasks\TaskActions;
use App\Services\Tasks\TaskAutoClose;
use App\Services\WorkflowActionExecutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «Se cierra sola»: tareas de «falta dato de contacto» que se cierran al aparecer el dato. */
class AutoCloseTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create($over + [
            'source' => 'web', 'status' => 'nuevo', 'contact_name' => 'Ana Torres',
            'contact_phone' => '449 123 4567', 'last_activity_at' => now(),
        ]);
    }

    private function customer(array $over = []): Customer
    {
        return Customer::create($over + [
            'first_name' => 'Juan', 'last_name' => 'Pérez', 'email' => 'juan.' . uniqid() . '@example.com',
            'phone' => '5555555555', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'test', 'company' => 'ACME',
        ]);
    }

    /** Corre el paso flag_missing_contact sobre el registro y regresa la tarea creada (o null). */
    private function flag($enrollable, string $channel): ?Task
    {
        $wf = Workflow::create(['name' => 'Seguimiento', 'type' => 'lead', 'enrollment_trigger' => ['type' => 'manual'],
            'is_active' => true, 'reenrollment_allowed' => false]);
        $step = WorkflowStep::create(['workflow_id' => $wf->id, 'parent_step_id' => null, 'order' => 0, 'step_type' => 'action',
            'action_type' => 'flag_missing_contact', 'action_config' => ['channel' => $channel]]);
        $enrollment = WorkflowEnrollment::create(['workflow_id' => $wf->id, 'enrollable_type' => $enrollable->getMorphClass(),
            'enrollable_id' => $enrollable->getKey(), 'current_step_id' => $step->id, 'status' => 'active', 'enrolled_at' => now()]);

        app(WorkflowActionExecutor::class)->execute($enrollment, $step);

        return Task::where('created_by_workflow_id', $wf->id)->latest('id')->first();
    }

    private function conversationFor(Customer $customer): WhatsappConversation
    {
        $account = WhatsappAccount::create(['name' => 'Ventas QR', 'phone_number' => '+52 449 111 2222', 'provider' => 'baileys',
            'connection_type' => WhatsappAccount::CONNECTION_QR, 'session_id' => 'sess-1', 'session_status' => 'connected', 'is_active' => true]);

        return WhatsappConversation::create(['account_id' => $account->id, 'customer_id' => $customer->id,
            'contact_phone' => '524491234567', 'status' => 'open', 'started_at' => now()]);
    }

    public function test_flag_missing_contact_marca_la_tarea_para_cerrarse_sola(): void
    {
        $lead = $this->lead();
        $email = $this->flag($lead, 'email');
        $wa = $this->flag($this->lead(['contact_name' => 'Luis']), 'whatsapp');

        $this->assertNotNull($email);
        $this->assertStringStartsWith('Sin correo:', $email->title);
        $this->assertSame('email', $email->auto_close_on);
        $this->assertNull($email->auto_closed_at);
        $this->assertSame('whatsapp', $wa->auto_close_on);

        // Si ya tiene el dato, no se crea tarea (comportamiento de siempre).
        $this->assertNull($this->flag($this->lead(['contact_email' => 'ya@example.com']), 'email'));
    }

    public function test_has_contact_for_coincide_con_el_criterio_del_envio(): void
    {
        $exec = app(WorkflowActionExecutor::class);
        $lead = $this->lead();
        $this->assertFalse($exec->hasContactFor($lead, 'email'));
        $this->assertFalse($exec->hasContactFor($lead, 'whatsapp'));

        $lead->update(['contact_email' => 'ana@example.com']);
        $this->assertTrue($exec->hasContactFor($lead->fresh(), 'email'));

        $customer = $this->customer();
        $lead->update(['customer_id' => $customer->id]);
        $this->assertFalse($exec->hasContactFor($lead->fresh(), 'whatsapp'));
        $this->conversationFor($customer);
        $this->assertTrue($exec->hasContactFor($lead->fresh(), 'whatsapp'));
    }

    public function test_el_barrido_cierra_cuando_el_lead_ya_tiene_correo_y_deja_historial_del_sistema(): void
    {
        $lead = $this->lead();
        $task = $this->flag($lead, 'email');

        $this->assertSame(0, app(TaskAutoClose::class)->sweep());
        $this->assertSame('open', $task->fresh()->status);

        $lead->update(['contact_email' => 'ana@example.com']);
        $this->artisan('tasks:auto-close')->assertExitCode(0);

        $task->refresh();
        $this->assertSame('closed', $task->status);
        $this->assertNotNull($task->closed_at);
        $this->assertNotNull($task->auto_closed_at);
        $this->assertSame('email', $task->auto_close_on);

        $event = $task->events()->where('type', 'status')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertNull($event->user_id);
        $this->assertStringStartsWith('Cerrada automáticamente: ', $event->title);
        $this->assertStringEndsWith('ya tiene correo', $event->title);

        // Idempotente: un segundo barrido no hace nada.
        $this->assertSame(0, app(TaskAutoClose::class)->sweep());
        $this->assertSame(1, $task->events()->where('title', 'like', 'Cerrada automáticamente%')->count());
    }

    public function test_el_barrido_cierra_cuando_el_cliente_ligado_ya_tiene_conversacion_de_whatsapp(): void
    {
        $customer = $this->customer();
        $lead = $this->lead(['customer_id' => $customer->id]);
        $task = $this->flag($lead, 'whatsapp');
        $this->assertSame('whatsapp', $task->auto_close_on);

        $this->assertFalse(app(TaskAutoClose::class)->check($task->fresh()));

        $this->conversationFor($customer);
        $this->assertTrue(app(TaskAutoClose::class)->check($task->fresh()));

        $task->refresh();
        $this->assertSame('closed', $task->status);
        $this->assertTrue($task->events()->where('title', 'like', 'Cerrada automáticamente:%ya tiene WhatsApp')->exists());
    }

    public function test_conserva_closed_at_de_un_cierre_anterior(): void
    {
        $lead = $this->lead();
        $task = $this->flag($lead, 'email');
        $first = now()->subDays(3)->startOfMinute();
        $task->update(['closed_at' => $first]);

        $lead->update(['contact_email' => 'ana@example.com']);
        app(TaskAutoClose::class)->sweep();

        $this->assertSame($first->format('Y-m-d H:i'), $task->fresh()->closed_at->format('Y-m-d H:i'));
    }

    public function test_reabrir_desactiva_el_cierre_automatico_y_el_barrido_no_la_vuelve_a_cerrar(): void
    {
        $admin = $this->makeAdmin();
        $lead = $this->lead();
        $task = $this->flag($lead, 'email');
        $lead->update(['contact_email' => 'ana@example.com']);
        app(TaskAutoClose::class)->sweep();

        $this->assertTrue(app(TaskActions::class)->reopen($task->fresh(), $admin));

        $task->refresh();
        $this->assertSame('open', $task->status);
        $this->assertNull($task->auto_close_on);
        $this->assertNotNull($task->auto_closed_at);
        $this->assertTrue($task->events()->where('title', 'Cierre automático desactivado al reabrir')->where('user_id', $admin->id)->exists());

        $this->assertSame(0, app(TaskAutoClose::class)->sweep());
        $this->assertSame('open', $task->fresh()->status);
    }

    public function test_cerrar_y_reabrir_a_mano_sin_cierre_automatico_no_toca_la_marca(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->flag($this->lead(), 'email');
        $a = app(TaskActions::class);
        $a->complete($task, $admin);
        $a->reopen($task->fresh(), $admin);

        $task->refresh();
        $this->assertSame('email', $task->auto_close_on);
        $this->assertFalse($task->events()->where('title', 'Cierre automático desactivado al reabrir')->exists());
    }

    public function test_las_tareas_manuales_no_se_tocan(): void
    {
        $lead = $this->lead(['contact_email' => 'ana@example.com']);
        $manual = $this->makeTask(['title' => 'Sin correo: Ana Torres', 'taskable_type' => $lead->getMorphClass(), 'taskable_id' => $lead->id]);

        $this->assertSame(0, app(TaskAutoClose::class)->sweep());
        $this->assertFalse(app(TaskAutoClose::class)->check($manual->fresh()));
        $this->assertSame('open', $manual->fresh()->status);
    }

    public function test_el_respaldo_de_la_migracion_marca_solo_las_abiertas_de_automatizacion(): void
    {
        $wf = Workflow::create(['name' => 'Viejo', 'type' => 'lead', 'enrollment_trigger' => ['type' => 'manual'], 'is_active' => true, 'reenrollment_allowed' => false]);
        $mk = fn (string $title, string $status = 'open', $wfId = null) => DB::table('tasks')->insertGetId([
            'title' => $title, 'status' => $status, 'created_by_workflow_id' => $wfId ?? $wf->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $email = $mk('Sin correo: Ana');
        $wa = $mk('Sin WhatsApp: Luis');
        $waNo = $mk('WhatsApp no enviado: COT-1');
        $closed = $mk('Sin correo: Cerrada', 'closed');
        $other = $mk('Llamar a Ana');
        DB::table('tasks')->where('id', $other)->update(['created_by_workflow_id' => null]);
        $manual = DB::table('tasks')->insertGetId(['title' => 'Sin correo: Manual', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $migration = require database_path('migrations/2026_12_13_710000_add_auto_close_to_tasks.php');
        $migration->up(); // idempotente: las columnas ya existen, solo corre el respaldo

        $on = fn ($id) => DB::table('tasks')->where('id', $id)->value('auto_close_on');
        $this->assertSame('email', $on($email));
        $this->assertSame('whatsapp', $on($wa));
        $this->assertSame('whatsapp', $on($waNo));
        $this->assertNull($on($closed));
        $this->assertNull($on($other));
        $this->assertNull($on($manual));
    }

    public function test_la_ficha_muestra_se_cierra_sola(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $lead = $this->lead();
        $task = $this->flag($lead, 'email');

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Se cierra sola')->assertSee('Al recibir correo');

        $lead->update(['contact_email' => 'ana@example.com']);
        app(TaskAutoClose::class)->sweep();
        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Cerrada automáticamente el');

        app(TaskActions::class)->reopen($task->fresh(), $admin);
        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Desactivado (se reabrió)');

        $manual = $this->makeTask();
        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $manual))->assertOk()->assertDontSee('Se cierra sola');
    }
}

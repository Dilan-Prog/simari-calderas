<?php

namespace Tests\Feature\TasksV2;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Task;
use App\Models\TaskEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tareas v2 · Ficha Ver / Crear / Editar (FichaController). */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    private function makeLead(array $over = []): Lead
    {
        return Lead::create($over + ['source' => 'formulario', 'status' => 'nuevo', 'contact_name' => 'Gabriela Ortiz Ramírez',
            'contact_company' => 'Lácteos del Bajío', 'contact_phone' => '4773901244', 'last_activity_at' => now()]);
    }

    private function makeCustomer(): Customer
    {
        $c = new Customer();
        $c->forceFill(['first_name' => 'Rafael', 'last_name' => 'Soto', 'company' => 'Hospital San Rafael', 'email' => 'c-' . uniqid() . '@example.com',
            'phone' => '4771234567', 'document_type' => 'cfdi', 'source' => 'admin', 'status' => 'active', 'rfc' => 'HSR950612AB3'])->save();

        return $c;
    }

    public function test_sin_interruptor_responde_404(): void
    {
        $admin = $this->makeAdmin();
        $task = $this->makeTask();

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.tasks-v2.create'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), ['title' => 'X', 'assigned_to' => $admin->id])->assertNotFound();
    }

    public function test_ver_muestra_encabezado_pestanas_y_datos(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'taskable_type' => Lead::class, 'taskable_id' => $lead->id,
            'description' => 'Pedirle el correo por WhatsApp.', 'priority' => 'alta', 'due_at' => now()->subHours(16), 'remind_offset' => '1h', 'remind_via' => 'panel']);
        $task->notes()->create(['body' => 'Le escribí por WhatsApp.', 'user_id' => $admin->id]);

        $res = $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task));
        $res->assertOk()
            ->assertSee($task->folio)
            ->assertSee('Llamar para confirmar teléfono')
            ->assertSee('Resumen')->assertSee('Notas')->assertSee('Relacionado')->assertSee('Registro')
            ->assertSee('Vencida hace 16 h')
            ->assertSee('Gabriela Ortiz Ramírez')
            ->assertSee('Le escribí por WhatsApp.')
            ->assertSee('Pedirle el correo por WhatsApp.')
            ->assertSee('1 hora antes')
            ->assertSee('Otras tareas de este lead')
            ->assertSee('Datos del registro');
    }

    public function test_abrir_la_ficha_marca_notificaciones_y_registra_vista_una_vez(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);
        AdminNotification::create(['user_id' => $admin->id, 'type' => 'task', 'title' => 'Tarea', 'body' => 'x', 'url' => '/admin', 'subject_type' => 'task', 'subject_id' => $task->id]);

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()->assertSee('Vista ');
        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk();

        $this->assertSame(0, AdminNotification::where('user_id', $admin->id)->where('subject_id', $task->id)->whereNull('read_at')->count());
        $this->assertSame(1, $task->events()->where('type', 'viewed')->count());
        $this->assertSame('Vista por su responsable (' . $admin->full_name . ')', $task->events()->where('type', 'viewed')->value('title'));
    }

    public function test_otro_usuario_no_registra_vista(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $task = $this->makeTask(['assigned_to' => $otro->id]);

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk();
        $this->assertSame(0, $task->events()->where('type', 'viewed')->count());
    }

    public function test_registro_deriva_creada_correo_y_cerrada_como_el_clasico(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['status' => 'closed', 'closed_at' => now()->subHour()]);
        LeadInboundEmail::create(['message_id' => 'm-1', 'from_email' => 'laura@hotel.test', 'from_name' => 'Laura Méndez', 'subject' => 'Cotizar suavizador',
            'excerpt' => 'Necesito un suavizador', 'received_at' => now()->subDay(), 'task_id' => $task->id]);

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task))->assertOk()
            ->assertSee('Tarea creada · Correo N8N')
            ->assertSee('Correo recibido: Cotizar suavizador')
            ->assertSee('Tarea cerrada')
            ->assertSee('Por qué existe esta tarea')
            ->assertSee('Reabrir');
    }

    public function test_crear_muestra_formulario(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.tasks-v2.create'))->assertOk()
            ->assertSee('Nueva tarea')->assertSee('Título')->assertSee('Responsable')->assertSee('Relacionado con')
            ->assertSee('Recordatorio')->assertSee('Avisar por')->assertSee('value="correo"', false)->assertSee('no disponible')->assertSee('AVANCE');
    }

    public function test_crear_con_relacionado_f4_liga_el_registro(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();

        $res = $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), [
            'title' => 'Pedir correo', 'type' => 'whatsapp', 'priority' => 'alta', 'status' => 'open',
            'due_date' => now()->addDay()->toDateString(), 'due_time' => '16:30', 'assigned_to' => $admin->id,
            'related' => 'lead:' . $lead->id, 'description' => 'Por WhatsApp', 'remind_offset' => '1h', 'remind_via' => 'panel',
            'note' => 'Primera nota',
        ]);
        $res->assertCreated()->assertJsonPath('task.related.key', 'lead');

        $task = Task::latest('id')->first();
        $this->assertSame(Lead::class, $task->taskable_type);
        $this->assertSame($lead->id, (int) $task->taskable_id);
        $this->assertSame('16:30', $task->due_at->format('H:i'));
        $this->assertSame('1h', $task->remind_offset);
        $this->assertSame(1, $task->notes()->count());
        $this->assertTrue($task->events()->where('type', 'created')->where('title', 'Tarea creada')->exists());
        $this->assertTrue($task->events()->where('type', 'note')->exists());
        $res->assertJsonPath('redirect', route('admin.tasks-v2.show', $task));
    }

    public function test_crear_sin_relacionado_conserva_referencia_libre_y_liga_folio_de_cotizacion(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), [
            'title' => 'Llamar', 'assigned_to' => $admin->id, 'related_reference' => 'Pedido por teléfono',
        ])->assertCreated();
        $task = Task::latest('id')->first();
        $this->assertNull($task->taskable_type);
        $this->assertSame('Pedido por teléfono', $task->related_reference);
        $this->assertSame('open', $task->status);
        $this->assertSame('media', $task->priority);
    }

    public function test_validacion_con_mensajes_del_diseno(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();

        $res = $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), ['title' => '  ', 'due_time' => '25:00', 'remind_offset' => '1h', 'remind_via' => 'whatsapp']);
        $res->assertStatus(422)
            ->assertJsonPath('errors.title.0', 'El título de la tarea es obligatorio.')
            ->assertJsonPath('errors.assigned_to.0', 'Elige un responsable (F4).')
            ->assertJsonPath('errors.due_time.0', 'La hora debe ir en formato 24 h, de 00:00 a 23:59.')
            ->assertJsonPath('errors.remind_offset.0', 'Para programar un recordatorio indica la fecha de vencimiento.');
        $this->assertArrayHasKey('remind_via', $res->json('errors'));
        $this->assertStringStartsWith('No se guardó', $res->json('message'));

        $this->actingAs($admin)->postJson(route('admin.tasks-v2.store'), ['title' => 'X', 'assigned_to' => $admin->id, 'related' => 'lead:999999'])
            ->assertStatus(422)->assertJsonValidationErrors('related');
        $this->assertSame(0, Task::count());
    }

    public function test_editar_registra_movimientos_como_el_clasico(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $otro = $this->makeAdmin('Jorge', 'Lozano');
        $customer = $this->makeCustomer();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'description' => 'Texto viejo', 'due_at' => now()->addDays(2)->setTime(16, 0)]);
        $oldDue = $task->due_at->format('d/m/Y H:i');
        $newDue = now()->addDays(5)->setTime(10, 15);

        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task))->assertOk()->assertSee('Editando');

        $res = $this->actingAs($admin)->putJson(route('admin.tasks-v2.update', $task), [
            'title' => 'Llamar al hospital', 'type' => 'visita', 'priority' => 'alta', 'status' => 'closed',
            'due_date' => $newDue->toDateString(), 'due_time' => '10:15', 'assigned_to' => $otro->id,
            'related' => 'cliente:' . $customer->id, 'related_reference' => 'Ref nueva', 'description' => 'Texto nuevo',
            'remind_offset' => '', 'remind_via' => 'panel', 'note' => 'Nota desde editar',
        ]);
        $res->assertOk();

        $task->refresh();
        $this->assertSame('closed', $task->status);
        $this->assertNotNull($task->closed_at);
        $this->assertSame(Customer::class, $task->taskable_type);
        $titles = $task->events()->pluck('title')->all();
        $this->assertContains('Título cambiado: «Llamar para confirmar teléfono» → «Llamar al hospital»', $titles);
        $this->assertContains('Tipo cambiado: Llamada → Visita', $titles);
        $this->assertContains('Prioridad cambiada: Media → Alta', $titles);
        $this->assertContains('Fecha límite cambiada: ' . $oldDue . ' → ' . $newDue->format('d/m/Y H:i'), $titles);
        $this->assertContains('Descripción editada (antes: «Texto viejo»)', $titles);
        $this->assertContains('Relacionado con cambiado: «—» → «Ref nueva»', $titles);
        $this->assertContains('Estatus actualizado a «Cerrada»', $titles);
        $this->assertContains('Responsable cambiado a Jorge Lozano', $titles);
        $this->assertContains('Nota agregada', $titles);
        $this->assertTrue(collect($titles)->contains(fn ($t) => str_starts_with($t, 'Registro relacionado cambiado: «—» → «Cliente · Hospital San Rafael»')));
    }

    public function test_editar_sin_cambios_no_registra_movimientos(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id, 'due_at' => now()->addDays(2)->setTime(16, 0)]);

        $this->actingAs($admin)->putJson(route('admin.tasks-v2.update', $task), [
            'title' => $task->title, 'type' => 'llamada', 'priority' => 'media', 'status' => 'open',
            'due_date' => $task->due_at->toDateString(), 'due_time' => '16:00', 'assigned_to' => $admin->id, 'related' => '', 'related_reference' => '',
            'description' => '', 'remind_offset' => '', 'remind_via' => 'panel',
        ])->assertOk();

        $this->assertSame(0, TaskEvent::where('task_id', $task->id)->count());
    }

    public function test_control_optimista_devuelve_409(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);

        $this->actingAs($admin)->putJson(route('admin.tasks-v2.update', $task), [
            'title' => 'Otro', 'assigned_to' => $admin->id, 'expected_updated_at' => now()->subDay()->toIso8601String(),
        ])->assertStatus(409);
        $this->assertSame('Llamar para confirmar teléfono', $task->fresh()->title);
    }

    public function test_tarea_eliminada_abre_solo_lectura_con_restaurar(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $task = $this->makeTask(['assigned_to' => $admin->id]);
        app(\App\Services\Tasks\TaskActions::class)->delete($task, $admin);

        $this->actingAs($admin)->get(route('admin.tasks-v2.show', $task->id))->assertOk()
            ->assertSee('Eliminada por ' . $admin->full_name)
            ->assertSee('Restaurar');
        $this->actingAs($admin)->get(route('admin.tasks-v2.edit', $task->id))->assertNotFound();
        $this->assertSame(0, $task->events()->where('type', 'viewed')->count());
    }
}

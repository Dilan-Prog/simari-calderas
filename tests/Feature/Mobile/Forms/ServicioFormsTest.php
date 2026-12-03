<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\Category;
use App\Models\ChemicalProjection;
use App\Models\Customer;
use App\Models\CustomerPortalRole;
use App\Models\CustomerPortalUser;
use App\Models\MaterialDeliveryReport;
use App\Models\MonitoringEntry;
use App\Models\MonitoringEquipment;
use App\Models\MonitoringProgram;
use App\Models\MonitoringProgramItem;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Quote;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\ServiceLog;
use App\Models\ServiceType;
use App\Models\TechnicalService;
use App\Models\User;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Escrituras de la app móvil, grupo «Servicio» (config/mobile_forms/servicio.php).
 * Se prueban los adaptadores directamente (contrato: docs/api-movil-escrituras.md).
 *
 * Correr con base propia: DB_DATABASE=laravel_test_servicio php artisan test --filter=ServicioFormsTest
 */
class ServicioFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->staff();
        $this->customer = $this->makeCustomer();
        $this->actingAs($this->user);
    }

    // ── Utilidades ────────────────────────────────────────────────────────────

    private function adapter(string $module)
    {
        $def = config("mobile_forms.servicio.$module");
        $this->assertIsArray($def, "Falta config/mobile_forms/servicio.php → $module");
        $def['model'] ??= collect(config('mobile_modules'))->collapse()->get($module)['model'];

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(array $over = []): WriteContext
    {
        return WriteContext::for($this->user, $over);
    }

    private function staff(string $status = 'active'): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Tecnico'], ['name_role_es' => 'Técnico']);

        return User::create([
            'first_name' => 'Tec', 'last_name' => 'Nico', 'position' => 'Técnico', 'phone' => '5555555555',
            'email' => 'tec-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => $status, 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function makeCustomer(array $over = []): Customer
    {
        return Customer::create(array_merge([
            'first_name' => 'Juan', 'last_name' => 'Pérez', 'email' => 'juan-' . uniqid() . '@example.com',
            'phone' => '5555555555', 'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
            'company' => 'Calderas Norte',
        ], $over));
    }

    private function product(array $over = []): Products
    {
        $cat = Category::create(['name' => 'Químicos', 'slug' => 'cat-' . uniqid(), 'is_active' => true]);

        return Products::create(array_merge([
            'category_id' => $cat->id, 'name' => 'Inhibidor X', 'slug' => 'p-' . uniqid(), 'sku' => 'INH-' . uniqid(),
            'price' => 100, 'stock' => 10, 'is_active' => true,
        ], $over));
    }

    private function serviceType(): ServiceType
    {
        // La tabla no tiene timestamps (y el modelo no lo declara): insert directo.
        return ServiceType::findOrFail(ServiceType::query()->insertGetId(['name' => 'Preventivo', 'is_active' => true]));
    }

    private function serviceData(array $over = []): array
    {
        return array_merge([
            'customer_id'     => $this->customer->id,
            'service_type_id' => $this->serviceType()->id,
            'service_date'    => '2026-12-10',
            'service_time'    => '09:30',
            'priority'        => 'high',
            'address'         => 'Av. Siempre Viva 123',
        ], $over);
    }

    private function service(string $status = 'scheduled', array $over = []): TechnicalService
    {
        $svc = $this->adapter('technical-services')->create($this->serviceData($over), $this->ctx());
        if ($status !== 'scheduled') {
            $svc->forceFill(['status' => $status])->save();
        }

        return $svc->fresh();
    }

    // ── technical-services ────────────────────────────────────────────────────

    public function test_ts_alta_programa_con_tecnicos_materiales_y_bitacora(): void
    {
        $tech = $this->staff();
        $product = $this->product(['name' => 'Secuestrante', 'sku' => 'SEC-1']);

        $svc = $this->adapter('technical-services')->create($this->serviceData([
            'service_time'       => '10:15:00',
            'estimated_duration' => '4.5',
            'technician_ids'     => [$tech->id],
            'materials'          => [
                ['product_id' => $product->id, 'quantity' => 3, 'unit' => 'litros'],
                ['product_name' => 'Empaque', 'quantity' => 2, 'unit' => 'piezas', 'notes' => 'repuesto'],
            ],
        ]), $this->ctx());

        $this->assertSame('scheduled', $svc->status);
        $this->assertMatchesRegularExpression('/^SVC-\d{4}-\d{4}$/', $svc->service_number);
        $this->assertSame(4, (int) $svc->current_step);
        $this->assertNull($svc->draft_token);
        $this->assertSame('10:15', substr($svc->service_time, 0, 5));
        $this->assertSame([$tech->id], $svc->assignedTechnicians->pluck('id')->all());
        $this->assertSame(['Secuestrante', 'Empaque'], $svc->plannedMaterials->pluck('product_name')->all());
        $this->assertSame('SEC-1', $svc->plannedMaterials->first()->product_sku);
        $this->assertEqualsCanonicalizing(['created', 'technicians_updated', 'status_changed'], ServiceLog::where('service_id', $svc->id)->pluck('action')->all());
        $this->assertDatabaseHas('service_logs', ['service_id' => $svc->id, 'comment' => 'Servicio programado desde la app móvil.', 'performed_by_user_id' => $this->user->id]);

        $values = $this->adapter('technical-services')->values($svc);
        $this->assertSame('4.5', $values['estimated_duration']);
        $this->assertSame([$tech->id], $values['technician_ids']);
        $this->assertCount(2, $values['materials']);
    }

    public function test_ts_alta_toma_el_cliente_de_la_cotizacion(): void
    {
        $other = $this->makeCustomer(['company' => 'Otra']);
        $quote = Quote::create(['quote_number' => 'COT-T-1', 'status' => 'accepted', 'customer_id' => $other->id,
            'created_by_user_id' => $this->user->id, 'guest_name' => 'X', 'guest_email' => 'x@example.com']);

        $svc = $this->adapter('technical-services')->create($this->serviceData(['from_quote_id' => $quote->id]), $this->ctx());

        $this->assertSame($other->id, (int) $svc->customer_id);
        $this->assertSame($quote->id, (int) $svc->from_quote_id);
    }

    public function test_ts_alta_rechaza_tecnico_inactivo_y_datos_faltantes(): void
    {
        $inactive = $this->staff('inactive');

        try {
            $this->adapter('technical-services')->create([
                'customer_id' => $this->customer->id, 'technician_ids' => [$inactive->id],
                'materials' => [['quantity' => 0, 'unit' => 'cubetas']],
            ], $this->ctx());
            $this->fail('Debió rechazar');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertArrayHasKey('service_type_id', $errors);
            $this->assertArrayHasKey('service_date', $errors);
            $this->assertArrayHasKey('technician_ids.0', $errors);
            $this->assertArrayHasKey('materials.0.quantity', $errors);
            $this->assertArrayHasKey('materials.0.unit', $errors);
            $this->assertArrayHasKey('materials.0.product_name', $errors);
        }
        $this->assertSame(0, TechnicalService::count());
    }

    public function test_ts_edicion_reemplaza_datos_y_solo_en_borrador_o_programado(): void
    {
        $svc = $this->service('scheduled', ['materials' => [['product_name' => 'Viejo', 'quantity' => 1, 'unit' => 'kg']]]);
        $tech = $this->staff();

        $data = $this->adapter('technical-services')->values($svc);
        $data['service_date'] = '2026-12-20';
        $data['technician_ids'] = [$tech->id];
        $data['materials'] = [['product_name' => 'Nuevo', 'quantity' => 5, 'unit' => 'metros']];

        $updated = $this->adapter('technical-services')->update($svc, $data, $this->ctx(['baseVersion' => $svc->updated_at->format(DATE_ATOM)]));

        $this->assertSame('2026-12-20', $updated->service_date->format('Y-m-d'));
        $this->assertSame('scheduled', $updated->status);
        $this->assertSame([$tech->id], $updated->assignedTechnicians->pluck('id')->all());
        $this->assertSame(['Nuevo'], $updated->plannedMaterials->pluck('product_name')->all());

        $done = $this->service('completed');
        $this->expectException(DomainException::class);
        $this->adapter('technical-services')->update($done, $this->adapter('technical-services')->values($done), $this->ctx());
    }

    public function test_ts_edicion_con_version_vieja_da_conflicto(): void
    {
        $svc = $this->service();
        $old = $svc->updated_at->copy()->subMinutes(5)->format(DATE_ATOM);

        try {
            $this->adapter('technical-services')->update($svc, $this->adapter('technical-services')->values($svc), $this->ctx(['baseVersion' => $old]));
            $this->fail('Debió dar conflicto');
        } catch (ConflictException $e) {
            $this->assertSame($svc->updated_at->format(DATE_ATOM), $e->serverVersion);
            $this->assertSame('scheduled', $e->serverValues['status']);
        }
    }

    public function test_ts_acciones_de_estado_con_reglas_del_panel(): void
    {
        $a = $this->adapter('technical-services');
        $svc = $this->service();

        $this->assertTrue($a->actionEnabled('start', $svc));
        $this->assertFalse($a->actionEnabled('complete', $svc));

        $svc = $a->action('start', $svc, [], $this->ctx());
        $this->assertSame('in_progress', $svc->status);

        $svc = $a->action('complete', $svc, ['comment' => 'Todo bien'], $this->ctx());
        $this->assertSame('completed', $svc->status);
        $this->assertDatabaseHas('service_logs', ['service_id' => $svc->id, 'action' => 'status_changed', 'comment' => 'Todo bien']);

        // Completado: ya no se cancela ni se inicia (409 con el estado del servidor).
        $this->assertFalse($a->actionEnabled('cancel', $svc));
        try {
            $a->action('cancel', $svc, [], $this->ctx());
            $this->fail('No debió cancelar');
        } catch (ConflictException $e) {
            $this->assertSame('completed', $e->serverValues['status']);
        }

        $draft = $this->service('draft');
        $draft = $a->action('schedule', $draft, [], $this->ctx());
        $this->assertSame('scheduled', $draft->status);
        $draft = $a->action('cancel', $draft, ['comment' => 'Cliente canceló'], $this->ctx());
        $this->assertSame('cancelled', $draft->status);
    }

    public function test_ts_borrado_solo_borrador_o_cancelado(): void
    {
        $a = $this->adapter('technical-services');
        $scheduled = $this->service();
        try {
            $a->delete($scheduled, $this->ctx());
            $this->fail('No debió borrar');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Borrador o Cancelado', $e->getMessage());
        }

        $cancelled = $this->service('cancelled');
        $a->delete($cancelled, $this->ctx());
        $this->assertModelMissing($cancelled);
    }

    // ── service-calendar ──────────────────────────────────────────────────────

    public function test_calendario_reprograma_y_deja_bitacora(): void
    {
        $svc = $this->service();
        $svc->forceFill(['week_number' => 50])->save();
        $a = $this->adapter('service-calendar');

        $svc = $a->action('reschedule', $svc, [
            'service_date' => '2026-12-28', 'service_time' => '16:00',
            'original_date' => '2026-12-10', 'original_time' => '09:30',
        ], $this->ctx());

        $this->assertSame('2026-12-28', $svc->service_date->format('Y-m-d'));
        $this->assertSame('16:00', substr($svc->service_time, 0, 5));
        $this->assertSame(Carbon::parse('2026-12-28')->isoWeek, (int) $svc->week_number);
        $log = ServiceLog::where('service_id', $svc->id)->where('action', 'rescheduled')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->user->id, (int) $log->performed_by_user_id);
        $this->assertStringContainsString('2026-12-10 09:30 → 2026-12-28 16:00', $log->comment);

        // Sin cambios: no deja otra bitácora.
        $a->action('reschedule', $svc, ['service_date' => '2026-12-28', 'service_time' => '16:00'], $this->ctx());
        $this->assertSame(1, ServiceLog::where('service_id', $svc->id)->where('action', 'rescheduled')->count());
    }

    public function test_calendario_rechaza_completados_y_cancelados(): void
    {
        $svc = $this->service('completed');
        $this->assertFalse($this->adapter('service-calendar')->actionEnabled('reschedule', $svc));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('No se puede reprogramar un servicio en estado Completado.');
        $this->adapter('service-calendar')->action('reschedule', $svc, ['service_date' => '2026-12-28'], $this->ctx());
    }

    public function test_calendario_conflicto_si_la_fecha_original_ya_no_coincide(): void
    {
        $svc = $this->service();
        $svc->update(['service_date' => '2026-12-15']); // alguien lo movió en el panel

        try {
            $this->adapter('service-calendar')->action('reschedule', $svc, [
                'service_date' => '2026-12-28', 'original_date' => '2026-12-10', 'original_time' => '09:30',
            ], $this->ctx());
            $this->fail('Debió dar conflicto');
        } catch (ConflictException $e) {
            $this->assertSame('2026-12-15', $e->serverValues['service_date']);
        }
        $this->assertSame('2026-12-15', $svc->fresh()->service_date->format('Y-m-d'));
    }

    // ── monitoring ────────────────────────────────────────────────────────────

    private function program(): MonitoringProgram
    {
        return $this->adapter('monitoring')->create([
            'customer_id' => $this->customer->id, 'name' => 'Caldera 1', 'start_date' => '2026-11-30',
            'weeks' => 4, 'status' => 'active',
            'items' => [
                ['kind' => 'parameter', 'name' => 'pH', 'limit_min' => 10.5, 'limit_max' => 11.5, 'start_week' => 1, 'end_week' => 4],
                ['kind' => 'chemical', 'name' => 'Inhibidor', 'unit' => 'L', 'planned_daily_dose' => 2, 'start_week' => 1, 'end_week' => 2],
            ],
        ], $this->ctx());
    }

    public function test_monitoreo_alta_de_programa_y_registro_de_lectura_y_dosis(): void
    {
        $program = $this->program();
        $this->assertSame($this->user->id, (int) $program->created_by_user_id);
        [$ph, $chem] = $program->items()->get()->all();
        $eq = MonitoringEquipment::create(['customer_id' => $this->customer->id, 'name' => 'Caldera A', 'type' => 'caldera', 'is_active' => true]);

        $a = $this->adapter('monitoring');
        $a->action('record_entry', $program, ['item_id' => $ph->id, 'entry_date' => '2026-12-02', 'value' => 12, 'equipment_id' => $eq->id, 'note' => 'Alto'], $this->ctx());
        $a->action('record_entry', $program, ['item_id' => $chem->id, 'entry_date' => '2026-12-02', 'value' => 1.5], $this->ctx());

        $reading = MonitoringEntry::where('item_id', $ph->id)->first();
        $this->assertSame(MonitoringEntry::TYPE_READING, $reading->entry_type);
        $this->assertFalse($reading->in_range);
        $this->assertSame($this->user->id, (int) $reading->recorded_by_user_id);
        $this->assertSame($eq->id, (int) $reading->equipment_id);
        $this->assertSame(MonitoringEntry::TYPE_DOSE, MonitoringEntry::where('item_id', $chem->id)->value('entry_type'));
    }

    public function test_monitoreo_registro_rechaza_elemento_equipo_y_fecha_fuera_del_programa(): void
    {
        $program = $this->program();
        $otherProgram = MonitoringProgram::create(['customer_id' => $this->customer->id, 'name' => 'Otro', 'start_date' => '2026-11-30', 'weeks' => 1, 'status' => 'active']);
        $foreignItem = MonitoringProgramItem::create(['program_id' => $otherProgram->id, 'kind' => 'parameter', 'name' => 'TDS', 'start_week' => 1, 'end_week' => 1]);
        $foreignEq = MonitoringEquipment::create(['customer_id' => $this->makeCustomer()->id, 'name' => 'Ajeno', 'type' => 'otro', 'is_active' => true]);

        try {
            $this->adapter('monitoring')->action('record_entry', $program, [
                'item_id' => $foreignItem->id, 'entry_date' => '2027-03-01', 'value' => 1, 'equipment_id' => $foreignEq->id,
            ], $this->ctx());
            $this->fail('Debió rechazar');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('item_id', $e->errors());
            $this->assertArrayHasKey('equipment_id', $e->errors());
            $this->assertArrayHasKey('entry_date', $e->errors());
        }
        $this->assertSame(0, MonitoringEntry::count());
    }

    public function test_monitoreo_edicion_pide_confirmar_al_quitar_elementos_con_registros(): void
    {
        $program = $this->program();
        $a = $this->adapter('monitoring');
        [$ph] = $program->items()->get()->all();
        $a->action('record_entry', $program, ['item_id' => $ph->id, 'entry_date' => '2026-12-01', 'value' => 11], $this->ctx());

        $values = $a->values($program);
        $values['items'] = array_values(array_filter($values['items'], fn ($i) => $i['name'] !== 'pH'));
        $values['name'] = 'Caldera 1 (rev)';

        try {
            $a->update($program, $values, $this->ctx());
            $this->fail('Debió pedir confirmación');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('pH (1 registros)', $e->errors()['items'][0]);
        }

        $values['confirm_cascade'] = true;
        $updated = $a->update($program, $values, $this->ctx());
        $this->assertSame('Caldera 1 (rev)', $updated->name);
        $this->assertSame(['Inhibidor'], $updated->items()->pluck('name')->all());
        $this->assertSame(0, MonitoringEntry::count());
    }

    public function test_monitoreo_programa_valida_semanas_y_agrega_equipo(): void
    {
        try {
            $this->adapter('monitoring')->create([
                'customer_id' => $this->customer->id, 'name' => 'X', 'start_date' => '2026-12-01', 'weeks' => 2, 'status' => 'active',
                'items' => [['kind' => 'parameter', 'name' => 'pH', 'limit_min' => 9, 'limit_max' => 8, 'start_week' => 1, 'end_week' => 3]],
            ], $this->ctx());
            $this->fail('Debió rechazar');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.end_week', $e->errors());
        }

        $program = $this->program();
        $this->adapter('monitoring')->action('add_equipment', $program, ['name' => 'Torre 2', 'type' => 'torre_enfriamiento'], $this->ctx());
        $this->assertDatabaseHas('monitoring_equipment', ['customer_id' => $this->customer->id, 'name' => 'Torre 2', 'created_via' => 'staff', 'is_active' => 1]);
    }

    // ── clients ───────────────────────────────────────────────────────────────

    private function clientData(array $over = []): array
    {
        return array_merge([
            'full_name' => 'María López Ruiz', 'company' => 'Hotel Sol', 'email' => 'Maria@Hotel.COM',
            'phone' => '8112223344', 'tipo_persona' => 'moral', 'rfc_generic' => true, 'rfc' => 'IGNORADO',
            'source' => 'referido', 'status' => 'active',
            'address_line1' => 'Calle 1', 'same_as_fiscal' => false, 'address_line2' => 'Bodega 2',
            'city' => 'Monterrey', 'state' => 'NL', 'postal_code' => '64000',
        ], $over);
    }

    public function test_clientes_alta_como_el_panel(): void
    {
        $c = $this->adapter('clients')->create($this->clientData(), $this->ctx());

        $this->assertSame('María', $c->first_name);
        $this->assertSame('López Ruiz', $c->last_name);
        $this->assertSame('maria@hotel.com', $c->email);
        $this->assertSame('XAXX010101000', $c->rfc);
        $this->assertSame('', $c->document_type);
        $this->assertNull($c->password_hash);
        $this->assertEqualsCanonicalizing(['fiscal', 'envio'], $c->customer_addresses()->pluck('label')->all());

        $sin = $this->adapter('clients')->create($this->clientData(['full_name' => 'Pedro', 'sin_correo' => true, 'email' => 'otro@x.com', 'address_line1' => null]), $this->ctx());
        $this->assertNull($sin->email);
        $this->assertSame(0, $sin->customer_addresses()->count());
    }

    public function test_clientes_rechaza_correo_de_portal_duplicado_y_nombre_invalido(): void
    {
        $role = CustomerPortalRole::create(['customer_id' => $this->customer->id, 'name' => 'Consulta']);
        CustomerPortalUser::create(['customer_id' => $this->customer->id, 'role_id' => $role->id, 'first_name' => 'Mia',
            'last_name' => 'Miembro', 'email' => 'miembro@equipo.com', 'password' => 'clave-segura-1', 'status' => 'active']);

        foreach ([
            ['email' => 'MIEMBRO@equipo.com'],
            ['email' => $this->customer->email],
            ['full_name' => 'Juan 123'],
            ['source' => 'tiktok'],
        ] as $bad) {
            try {
                $this->adapter('clients')->create($this->clientData($bad), $this->ctx());
                $this->fail('Debió rechazar ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(array_key_first($bad), $e->errors());
            }
        }
    }

    public function test_clientes_edicion_direcciones_y_conflicto(): void
    {
        $a = $this->adapter('clients');
        $c = $a->create($this->clientData(), $this->ctx());

        // Sin la clave de dirección: se conservan.
        $data = $a->values($c);
        unset($data['address_line1']);
        $data['phone'] = '8100000000';
        $c = $a->update($c, $data, $this->ctx());
        $this->assertSame('8100000000', $c->phone);
        $this->assertSame(2, $c->customer_addresses()->count());

        // Con la dirección: se recrean como en el panel.
        $data = $a->values($c);
        $data['same_as_fiscal'] = true;
        $data['address_line1'] = 'Calle Nueva 9';
        $c = $a->update($c, $data, $this->ctx());
        $this->assertSame(['Calle Nueva 9'], $c->customer_addresses()->pluck('address_line1')->all());
        $this->assertTrue($a->values($c)['rfc_generic']);

        $this->expectException(ConflictException::class);
        $a->update($c, $data, $this->ctx(['baseVersion' => $c->updated_at->copy()->subDay()->toIso8601String()]));
    }

    public function test_clientes_activar_desactivar_y_borrar_con_bloqueos(): void
    {
        $a = $this->adapter('clients');
        $c = $a->create($this->clientData(['email' => 'borrable@example.com']), $this->ctx());

        $c = $a->action('deactivate', $c, [], $this->ctx());
        $this->assertSame('inactive', $c->status);
        $this->assertFalse($a->actionEnabled('deactivate', $c));
        $c = $a->action('activate', $c, [], $this->ctx());
        $this->assertSame('active', $c->status);

        // Con servicios no se borra.
        $this->service('scheduled', ['customer_id' => $this->customer->id]);
        try {
            $a->delete($this->customer, $this->ctx());
            $this->fail('No debió borrar');
        } catch (DomainException $e) {
            $this->assertStringContainsString('orden(es) de servicio', $e->getMessage());
        }

        $a->delete($c, $this->ctx());
        $this->assertModelMissing($c);
        $this->assertDatabaseMissing('customer_addresses', ['customer_id' => $c->id]);
    }

    // ── chemical-planning ─────────────────────────────────────────────────────

    public function test_planeacion_quimicos_upsert_por_cliente_y_producto(): void
    {
        $a = $this->adapter('chemical-planning');
        $p = $this->product();

        $first = $a->create(['customer_id' => $this->customer->id, 'product_id' => $p->id, 'projected_quantity' => 40, 'period' => '2026-12'], $this->ctx());
        $again = $a->create(['customer_id' => $this->customer->id, 'product_id' => $p->id, 'projected_quantity' => 55.5], $this->ctx());

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, ChemicalProjection::count());
        $this->assertSame('55.50', (string) $again->fresh()->projected_quantity);

        $edited = $a->update($again, ['projected_quantity' => 10, 'period' => 'mensual', 'customer_id' => 999999], $this->ctx());
        $this->assertSame('mensual', $edited->period);
        $this->assertSame($this->customer->id, (int) $edited->customer_id);

        $this->expectException(ValidationException::class);
        $a->create(['customer_id' => $this->customer->id, 'product_id' => $p->id, 'projected_quantity' => -1], $this->ctx());
    }

    // ── material-delivery-reports ─────────────────────────────────────────────

    /** @return array{0: SalesOrder, 1: SalesOrderItem, 2: SalesOrderItem} */
    private function order(string $status = 'en_preparacion'): array
    {
        $order = SalesOrder::create(['order_number' => 'PED-' . uniqid(), 'customer_id' => $this->customer->id,
            'status' => $status, 'created_by_user_id' => $this->user->id]);
        $a = SalesOrderItem::create(['sales_order_id' => $order->id, 'product_name' => 'Inhibidor', 'product_sku' => 'INH',
            'unit' => 'L', 'quantity_ordered' => 10, 'quantity_delivered' => 4, 'sort_order' => 0]);
        $b = SalesOrderItem::create(['sales_order_id' => $order->id, 'product_name' => 'Biocida', 'product_sku' => 'BIO',
            'unit' => 'kg', 'quantity_ordered' => 5, 'quantity_delivered' => 0, 'sort_order' => 1]);

        return [$order, $a, $b];
    }

    public function test_entrega_material_alta_completa_firmada(): void
    {
        [$order, $a, $b] = $this->order();
        $at = Carbon::parse('2026-12-02 15:30:00');

        $report = $this->adapter('material-delivery-reports')->create([
            'sales_order_id' => $order->id, 'delivery_date' => '2026-12-02', 'delivery_location' => 'Planta',
            'items' => [
                ['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 6],
                ['sales_order_item_id' => $b->id, 'quantity_delivered_in_event' => 0],
            ],
            'observations' => 'Sin novedad',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
            'received_by_name' => 'Luis Recibe', 'received_by_position' => 'Almacén',
        ], $this->ctx(['occurredAt' => $at]));

        $this->assertMatchesRegularExpression('/^REM-\d{4}-\d{4}$/', $report->report_number);
        $this->assertSame('signed', $report->status);
        $this->assertSame(6, (int) $report->current_step);
        $this->assertSame($at->format('Y-m-d H:i'), $report->signed_at->format('Y-m-d H:i'));
        $this->assertSame($this->customer->id, (int) $report->customer_id);
        $this->assertSame('Sin novedad', $report->observations);
        $this->assertSame(['Inhibidor'], $report->items->pluck('product_name')->all());
        // No toca lo entregado del pedido.
        $this->assertSame(4, (int) $a->fresh()->quantity_delivered);

        $draft = $this->adapter('material-delivery-reports')->create([
            'sales_order_id' => $order->id, 'delivery_date' => '2026-12-03',
            'items' => [['sales_order_item_id' => $b->id, 'quantity_delivered_in_event' => 1]],
        ], $this->ctx());
        $this->assertSame('draft', $draft->status);
        $this->assertSame(5, (int) $draft->current_step);
        $this->assertNotSame($report->report_number, $draft->report_number);
    }

    public function test_entrega_material_rechaza_pendiente_partida_ajena_y_pedido_no_elegible(): void
    {
        [$order, $a] = $this->order();
        [, $foreign] = $this->order();
        [$pending] = $this->order('pendiente');
        $adapter = $this->adapter('material-delivery-reports');

        try {
            $adapter->create(['sales_order_id' => $order->id, 'delivery_date' => '2026-12-02', 'items' => [
                ['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 7],
                ['sales_order_item_id' => $foreign->id, 'quantity_delivered_in_event' => 1],
            ]], $this->ctx());
            $this->fail('Debió rechazar');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('excede el pendiente por entregar (6)', $e->errors()['items.0.quantity_delivered_in_event'][0]);
            $this->assertArrayHasKey('items.1.sales_order_item_id', $e->errors());
        }

        foreach ([
            ['sales_order_id' => $pending->id, 'items' => [['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 1]]],
            ['sales_order_id' => $order->id, 'items' => [['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 0]]],
            ['sales_order_id' => $order->id, 'signature_data' => 'data:image/png;base64,AAAA',
             'items' => [['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 1]]],
        ] as $bad) {
            try {
                $adapter->create($bad + ['delivery_date' => '2026-12-02'], $this->ctx());
                $this->fail('Debió rechazar ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame(0, MaterialDeliveryReport::count());
    }

    public function test_entrega_material_guarda_fotos(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD no disponible');
        }
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'servicio-forms-' . uniqid();
        config(['uploads.base_path' => $dir]);
        [$order, $a] = $this->order();

        try {
            $adapter = $this->adapter('material-delivery-reports');
            $report = $adapter->create([
                'sales_order_id' => $order->id, 'delivery_date' => '2026-12-02',
                'items' => [['sales_order_item_id' => $a->id, 'quantity_delivered_in_event' => 1]],
            ], $this->ctx(['files' => ['photos' => [UploadedFile::fake()->image('evidencia.jpg', 400, 300)]]]));

            $this->assertSame(1, $report->images()->count());
            $this->assertSame([], $adapter->warnings());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_service_reports_no_se_declara(): void
    {
        $this->assertNull(config('mobile_forms.servicio.service-reports'));
        foreach (['service-calendar', 'monitoring', 'clients', 'chemical-planning', 'material-delivery-reports'] as $key) {
            $this->assertNotNull(collect(config('mobile_modules'))->collapse()->get($key), "$key no está en mobile_modules");
        }
    }

    // ── Humo HTTP (motor POST /modulos/...) ───────────────────────────────────

    private const BASE = '/api/mobile/v1';

    /** Da permisos al rol del usuario de prueba (todos comparten el rol «Tecnico»). */
    private function grant(array $permissions): void
    {
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['code' => "$module.$action"],
                ['name' => "$module $action", 'module' => $module, 'action' => $action]
            );
            $this->user->role->permissions()->syncWithoutDetaching([$perm->id]);
        }
    }

    private function headers(string $key): array
    {
        return [
            'Authorization'   => 'Bearer ' . $this->user->createToken('test-device', ['mobile'])->plainTextToken,
            'Idempotency-Key' => $key,
        ];
    }

    public function test_http_alta_de_servicio_y_reprogramar_con_conflicto(): void
    {
        $this->grant([['technical-services', 'view'], ['technical-services', 'create'], ['service-calendar', 'view'], ['service-calendar', 'edit']]);

        $this->getJson(self::BASE . '/modulos/technical-services/esquema', $this->headers('x'))->assertOk()
            ->assertJsonPath('key', 'technical-services');

        $body = ['data' => $this->serviceData(), 'occurred_at' => now()->toIso8601String()];
        $res = $this->postJson(self::BASE . '/modulos/technical-services', $body, $this->headers('svc-1'))->assertCreated();
        $this->assertMatchesRegularExpression('/^SVC-\d{4}-\d{4}$/', $res->json('data.title'));
        $id = $res->json('data.id');

        $this->postJson(self::BASE . '/modulos/technical-services', $body, $this->headers('svc-1'))
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, TechnicalService::count());

        TechnicalService::whereKey($id)->update(['service_date' => '2026-12-15']);
        $this->postJson(self::BASE . "/modulos/service-calendar/$id/acciones/reschedule", [
            'data' => ['service_date' => '2026-12-20', 'original_date' => '2026-12-10', 'original_time' => '09:30'],
        ], $this->headers('cal-1'))
            ->assertStatus(409)
            ->assertJsonPath('conflict.server_values.service_date', '2026-12-15');

        $this->postJson(self::BASE . "/modulos/service-calendar/$id/acciones/reschedule", [
            'data' => ['service_date' => '2026-12-20', 'original_date' => '2026-12-15', 'original_time' => '09:30'],
        ], $this->headers('cal-2'))->assertOk();
        $this->assertSame('2026-12-20', TechnicalService::find($id)->service_date->format('Y-m-d'));
    }

    public function test_http_registro_de_monitoreo_cliente_proyeccion_y_entrega(): void
    {
        $this->grant([
            ['monitoring', 'view'], ['monitoring', 'create'], ['clients', 'view'], ['clients', 'create'],
            ['chemical-planning', 'view'], ['chemical-planning', 'edit'], // el alta pide `edit`, como el panel
            ['material-delivery-reports', 'view'], ['material-delivery-reports', 'create'],
        ]);
        $program = $this->program();
        $ph = $program->items()->first();

        $this->postJson(self::BASE . "/modulos/monitoring/{$program->id}/acciones/record_entry", [
            'data' => ['item_id' => $ph->id, 'entry_date' => '2026-12-01', 'value' => 11],
        ], $this->headers('mon-1'))->assertOk();
        $this->assertSame(1, MonitoringEntry::count());

        $this->postJson(self::BASE . '/modulos/clients', ['data' => $this->clientData(['email' => 'http@example.com'])], $this->headers('cli-1'))
            ->assertCreated();
        $this->postJson(self::BASE . '/modulos/clients', ['data' => $this->clientData(['email' => 'http@example.com'])], $this->headers('cli-2'))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(self::BASE . '/modulos/chemical-planning', ['data' => [
            'customer_id' => $this->customer->id, 'product_id' => $this->product()->id, 'projected_quantity' => 12,
        ]], $this->headers('chem-1'))->assertCreated();

        [$order, $line] = $this->order();
        $res = $this->postJson(self::BASE . '/modulos/material-delivery-reports', ['data' => [
            'sales_order_id' => $order->id, 'delivery_date' => '2026-12-02',
            'items' => [['sales_order_item_id' => $line->id, 'quantity_delivered_in_event' => 2]],
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=', 'received_by_name' => 'Luis',
        ]], $this->headers('rem-1'))->assertCreated();
        $this->assertMatchesRegularExpression('/^REM-\d{4}-\d{4}$/', $res->json('data.title'));
    }
}

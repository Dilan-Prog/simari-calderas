<?php

namespace Tests\Feature\DealsV2;

use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Deal;
use App\Models\DealStageHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negocios v2 · Ficha (Ver / Crear / Editar) en /admin/negocios-v2. Guarda con DealService y los mismos
 * nombres de campo que el DealController clásico; mensajes de validación del diseño (VentasCRM-deals).
 */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    private function base(array $over = []): array
    {
        return array_merge([
            'name' => 'Reemplazo de caldera planta 2',
            'amount' => '1486200',
            'currency' => 'MXN',
            'company_snapshot' => 'Lácteos del Bajío',
        ], $over);
    }

    // ------------------------------------------------------------ interruptor y permisos

    public function test_sin_el_interruptor_las_rutas_dan_404(): void
    {
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->get('/admin/negocios-v2/crear')->assertNotFound();
        $this->get('/admin/negocios-v2/' . $deal->id)->assertNotFound();
        $this->get('/admin/negocios-v2/' . $deal->id . '/editar')->assertNotFound();
    }

    public function test_sin_permiso_de_crear_o_editar_responde_403(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->actingAs($this->userWith([['deals', 'view'], ['deals-v2', 'view']]));

        $this->get('/admin/negocios-v2/' . $deal->id)->assertOk();
        $this->getJson('/admin/negocios-v2/crear')->assertForbidden();
        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id]))->assertForbidden();
        $this->getJson('/admin/negocios-v2/' . $deal->id . '/editar')->assertForbidden();
        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id]))->assertForbidden();
        $this->assertSame(1, Deal::count());
    }

    public function test_sin_el_modulo_deals_v2_da_404(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->actingAs($this->userWith([['deals', 'view'], ['deals', 'edit']]));

        $this->get('/admin/negocios-v2/' . $deal->id)->assertNotFound();
    }

    // ------------------------------------------------------------ pantallas

    public function test_crear_pinta_el_formulario_y_toma_pipeline_y_etapa_de_la_url(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline('Proyectos de calderas');

        $res = $this->get('/admin/negocios-v2/crear?pipeline_id=' . $p->id . '&stage_id=' . $s[1]->id);

        $res->assertOk()
            ->assertSee('Nuevo negocio')
            ->assertSee('Se asigna al guardar')
            ->assertSee('Guardar y crear otro')
            ->assertSee('Borrador sin guardar')
            ->assertSee('Proyectos de calderas')
            ->assertSee('Propuesta · 50 %')
            ->assertSee('Registrar como cliente al guardar')
            ->assertSee('Los datos de contacto solo se usan cuando no hay cliente registrado.')
            ->assertSee('Para mover con historial, usa el Kanban')
            ->assertDontSee('Guardar como borrador');
    }

    public function test_ver_pinta_encabezado_y_pestanas(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline('Ventas directas');
        $c = $this->makeCustomer(['company' => 'Hotel Sierra Azul']);
        $deal = $this->makeDeal($p, $s[1], ['customer_id' => $c->id, 'amount' => 200000]);
        $deal->tasks()->create(['title' => 'Llamar para confirmar', 'status' => 'open', 'assigned_to' => auth()->id()]);

        $res = $this->get('/admin/negocios-v2/' . $deal->id);

        $res->assertOk()
            ->assertSee($deal->folio)
            ->assertSee('NEGOCIO · VENTAS DIRECTAS')
            ->assertSee('Modo ver')
            ->assertSee('Propuesta · 50 %')
            ->assertSee('Hotel Sierra Azul')
            ->assertSee('MONTO')->assertSee('$200,000')
            ->assertSee('PONDERADO')->assertSee('$100,000')
            ->assertSee('COTIZACIONES')->assertSee('TAREAS')
            ->assertSee('Detalle')->assertSee('Cliente y contacto')->assertSee('Cotizaciones')
            ->assertSee('Contactos')->assertSee('Tareas')->assertSee('Actividad')
            ->assertSee('Llamar para confirmar')
            ->assertSee('Crear cotización')
            ->assertSee('Agendar tarea')
            ->assertSee('Movimientos de etapa y actividad')
            ->assertSee(route('admin.quotes.create', ['deal_id' => $deal->id]), false);
    }

    public function test_editar_pinta_la_banda_de_edicion(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->get('/admin/negocios-v2/' . $deal->id . '/editar')
            ->assertOk()
            ->assertSee('Editando: ' . $deal->folio . ' · ' . $deal->name)
            ->assertSee('Editando')
            ->assertSee('expected_updated_at', false);
    }

    // ------------------------------------------------------------ crear

    public function test_crear_con_cliente_del_f4(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $c = $this->makeCustomer();

        $res = $this->postJson('/admin/negocios-v2', [
            'name' => 'Caldera 150 HP', 'pipeline_id' => $p->id, 'customer_id' => $c->id, 'amount' => '1,486,200.50', 'currency' => 'USD',
            'expected_close_date' => '2027-01-15', 'owner_id' => auth()->id(), 'source' => 'Sitio web', 'notes' => 'Urgente',
        ]);

        $res->assertCreated()->assertJsonPath('deal.customer_id', $c->id);
        $deal = Deal::first();
        $this->assertSame($s[0]->id, $deal->pipeline_stage_id);
        $this->assertSame('1486200.50', $deal->amount);
        $this->assertSame('USD', $deal->currency);
        $this->assertSame('2027-01-15', $deal->expected_close_date->toDateString());
        $this->assertSame('open', $deal->status);
        $this->assertSame(1, DealStageHistory::where('deal_id', $deal->id)->count());
        $this->assertStringContainsString('/admin/negocios-v2/' . $deal->id, $res->json('redirect'));
    }

    public function test_crear_con_monto_vacio_guarda_cero(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'amount' => '']))->assertCreated();
        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'amount' => null, 'name' => 'Otro']))->assertCreated();

        $this->assertSame(['0.00', '0.00'], Deal::orderBy('id')->pluck('amount')->all());
    }

    public function test_crear_respeta_la_etapa_elegida_y_estado_ganado_va_a_la_etapa_ganada(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[2]->id]))->assertCreated();
        $this->assertSame($s[2]->id, Deal::latest('id')->first()->pipeline_stage_id);

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[0]->id, 'status' => 'won', 'name' => 'Ganado']))->assertCreated();
        $won = Deal::where('name', 'Ganado')->first();
        $this->assertSame($s[3]->id, $won->pipeline_stage_id);
        $this->assertSame('won', $won->status);
        $this->assertNotNull($won->closed_at);
    }

    public function test_crear_con_registrar_como_cliente_crea_el_cliente(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $res = $this->postJson('/admin/negocios-v2', $this->base([
            'pipeline_id' => $p->id, 'contact_snapshot_name' => 'Gabriela Ortiz', 'contact_snapshot_email' => 'gaby@lacteos.mx',
            'contact_snapshot_phone' => '4773901244', 'register_customer' => '1',
        ]));

        $res->assertCreated();
        $customer = Customer::where('email', 'gaby@lacteos.mx')->first();
        $this->assertNotNull($customer);
        $this->assertSame($customer->id, Deal::first()->customer_id);
        $this->assertStringContainsString('Se registró al cliente', $res->json('message'));
    }

    public function test_registrar_como_cliente_liga_al_existente_sin_duplicar(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();
        $c = $this->makeCustomer(['email' => 'compras@lacteos.mx']);

        $res = $this->postJson('/admin/negocios-v2', $this->base([
            'pipeline_id' => $p->id, 'contact_snapshot_name' => 'Gaby', 'contact_snapshot_email' => 'compras@lacteos.mx', 'register_customer' => '1',
        ]));

        $res->assertCreated();
        $this->assertSame(1, Customer::count());
        $this->assertSame($c->id, Deal::first()->customer_id);
        $this->assertStringContainsString('Se ligó al cliente existente', $res->json('message'));
    }

    public function test_contacto_del_cliente_se_guarda_y_copia_sus_datos(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();
        $c = $this->makeCustomer();
        $ct = CustomerContact::create(['customer_id' => $c->id, 'name' => 'Ing. Saúl Herrera', 'position' => 'Jefe de mantenimiento', 'email' => 'mantto@lacteos.mx', 'phone' => '4771180042']);

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'customer_id' => $c->id, 'contact_id' => $ct->id]))->assertCreated();

        $deal = Deal::first();
        $this->assertSame($ct->id, $deal->contact_id);
        $this->assertSame('Ing. Saúl Herrera', $deal->contact_snapshot_name);
        $this->assertSame('mantto@lacteos.mx', $deal->contact_snapshot_email);
        $this->assertSame('4771180042', $deal->contact_snapshot_phone);
    }

    public function test_contacto_de_otro_cliente_se_rechaza(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();
        $c = $this->makeCustomer();
        $other = $this->makeCustomer();
        $ct = CustomerContact::create(['customer_id' => $other->id, 'name' => 'Otro']);

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'customer_id' => $c->id, 'contact_id' => $ct->id]))
            ->assertStatus(422)->assertJsonValidationErrors('contact_id');
    }

    // ------------------------------------------------------------ validación (mensajes del diseño)

    public function test_mensajes_de_validacion_del_diseno(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());

        $res = $this->postJson('/admin/negocios-v2', ['name' => '', 'amount' => '-15000', 'contact_snapshot_email' => 'no-es-correo']);

        $res->assertStatus(422);
        $e = $res->json('errors');
        $this->assertSame('El nombre del negocio es obligatorio.', $e['name'][0]);
        $this->assertSame('Selecciona un pipeline.', $e['pipeline_id'][0]);
        $this->assertSame('El monto no puede ser negativo ni llevar letras.', $e['amount'][0]);
        $this->assertSame('Sin cliente registrado: captura al menos el nombre de contacto o la empresa.', $e['contact_snapshot_name'][0]);
        $this->assertSame('El email de contacto no es válido.', $e['contact_snapshot_email'][0]);
        $this->assertNotEmpty($res->json('message'));
        $this->assertSame(0, Deal::count());
    }

    public function test_monto_con_letras_se_rechaza(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'amount' => '12abc']))
            ->assertStatus(422)->assertJsonPath('errors.amount.0', 'El monto no puede ser negativo ni llevar letras.');
    }

    public function test_etapa_de_otro_pipeline_se_rechaza(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline('A');
        [, $sb] = $this->makePipeline('B');

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $sb[0]->id]))
            ->assertStatus(422)->assertJsonValidationErrors('pipeline_stage_id');
    }

    public function test_perdido_sin_motivo_responde_422_y_motivo_valido_lo_guarda(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);
        $payload = $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[1]->id, 'status' => 'lost']);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $payload)
            ->assertStatus(422)->assertJsonPath('errors.lost_reason.0', 'Si el estado es Perdido, indica el motivo de pérdida.');
        $this->assertSame('open', $deal->fresh()->status);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $payload + ['lost_reason' => 'Inventado'])
            ->assertStatus(422)->assertJsonValidationErrors('lost_reason');

        $this->putJson('/admin/negocios-v2/' . $deal->id, $payload + ['lost_reason' => 'Precio'])->assertOk();
        $deal->refresh();
        $this->assertSame('lost', $deal->status);
        $this->assertSame('Precio', $deal->lost_reason);
        $this->assertSame($s[4]->id, $deal->pipeline_stage_id);
    }

    public function test_perdido_al_crear_sin_motivo_responde_422(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $this->postJson('/admin/negocios-v2', $this->base(['pipeline_id' => $p->id, 'status' => 'lost']))
            ->assertStatus(422)->assertJsonPath('errors.lost_reason.0', 'Si el estado es Perdido, indica el motivo de pérdida.');
    }

    // ------------------------------------------------------------ editar

    public function test_cambiar_estado_mueve_a_la_etapa_de_cierre_con_historial(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[1]->id, 'status' => 'won']))
            ->assertOk()->assertJsonPath('deal.status', 'won');

        $deal->refresh();
        $this->assertSame($s[3]->id, $deal->pipeline_stage_id);
        $this->assertNotNull($deal->closed_at);
        $h = DealStageHistory::where('deal_id', $deal->id)->orderByDesc('id')->first();
        $this->assertSame($s[1]->id, $h->from_stage_id);
        $this->assertSame($s[3]->id, $h->to_stage_id);
        $this->assertSame(auth()->id(), $h->moved_by);
    }

    public function test_cambiar_etapa_usa_move_stage_con_historial(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[2]->id, 'amount' => '5000']))->assertOk();

        $deal->refresh();
        $this->assertSame($s[2]->id, $deal->pipeline_stage_id);
        $this->assertSame('5000.00', $deal->amount);
        $this->assertSame(2, DealStageHistory::where('deal_id', $deal->id)->count());
    }

    public function test_etapa_con_campo_obligatorio_responde_422(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $s[2]->update(['required_fields' => ['expected_close_date']]);
        $deal = $this->makeDeal($p, $s[0]);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[2]->id]))
            ->assertStatus(422)->assertJsonValidationErrors('pipeline_stage_id');
        $this->assertSame($s[0]->id, $deal->fresh()->pipeline_stage_id);
    }

    public function test_cambiar_de_pipeline_mueve_con_historial(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$a, $sa] = $this->makePipeline('A');
        [$b, $sb] = $this->makePipeline('B');
        $deal = $this->makeDeal($a, $sa[1]);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $b->id]))->assertOk();

        $deal->refresh();
        $this->assertSame($b->id, $deal->pipeline_id);
        $this->assertSame($sb[0]->id, $deal->pipeline_stage_id);
        $this->assertSame(2, DealStageHistory::where('deal_id', $deal->id)->count());
    }

    public function test_control_optimista_responde_409_si_otro_usuario_guardo_antes(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $opened = $deal->updated_at->copy()->subMinutes(5)->toIso8601String();

        $res = $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'name' => 'Pisado', 'expected_updated_at' => $opened]));

        $res->assertStatus(409);
        $this->assertStringContainsString('Otro usuario guardó antes', $res->json('message'));
        $this->assertNotSame('Pisado', $deal->fresh()->name);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'name' => 'Bien', 'expected_updated_at' => $deal->fresh()->updated_at->toIso8601String()]))
            ->assertOk()->assertJsonPath('deal.name', 'Bien');
        $this->assertNotEmpty($this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id]))->json('updated_at'));
    }

    public function test_editar_conserva_un_motivo_antiguo_fuera_del_catalogo(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[4], ['lost_reason' => 'Motivo viejo']);

        $this->putJson('/admin/negocios-v2/' . $deal->id, $this->base(['pipeline_id' => $p->id, 'pipeline_stage_id' => $s[4]->id, 'status' => 'lost', 'lost_reason' => 'Motivo viejo', 'notes' => 'x']))
            ->assertOk();
        $this->assertSame('x', $deal->fresh()->notes);
    }
}

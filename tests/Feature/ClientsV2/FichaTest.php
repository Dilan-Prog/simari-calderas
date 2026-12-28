<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ficha de Clientes v2: Crear / Ver / Editar, ClientV2Form y permisos. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableClientsV2();
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Ing. Marco Antonio Ruiz', 'company' => 'Hospital San Rafael, S.A. de C.V.', 'email' => 'compras@hsr.com.mx',
            'phone' => '444 812 3456', 'wa' => '', 'rfc' => 'hsr850120ab4', 'tipo' => 'moral', 'doc' => '', 'src' => 'campana',
            'status' => 'activo', 'tags' => [], 'notes' => 'Planta con 2 calderas; visitas martes y jueves.',
            'fStreet' => 'Blvd. Aeropuerto 2150, Parque Industrial', 'fCity' => 'León', 'fState' => 'Guanajuato', 'fZip' => '37290', 'fCountry' => 'México',
            'same' => true, 'sStreet' => '', 'sCity' => '', 'sZip' => '', 'sRef' => '',
        ], $over);
    }

    public function test_crear_muestra_el_formulario_vacio_con_avance(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.create'))
            ->assertOk()->assertSee('Nuevo cliente')->assertSee('AVANCE')->assertSee('Borrador sin guardar')
            ->assertSee('Creando')->assertSee('Guardar y crear otro')->assertSee('Ventas y CRM');
    }

    public function test_guardar_vacio_devuelve_los_mensajes_del_diseno(): void
    {
        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.store'), ['status' => ''])->assertStatus(422);
        $e = $r->json('errors');
        $this->assertSame('El nombre completo es obligatorio.', $e['name'][0]);
        $this->assertArrayNotHasKey('company', $e);
        $this->assertArrayNotHasKey('phone', $e);
        $this->assertArrayNotHasKey('email', $e);
        $this->assertSame('Indica cómo nos conoció el cliente.', $e['src'][0]);
        $this->assertSame('Estado del cliente es obligatorio.', $e['status'][0]);
    }

    public function test_formatos_invalidos_con_mensajes_del_diseno(): void
    {
        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.store'), $this->payload([
            'email' => 'compras@lacteosbajio', 'rfc' => 'LBA1108', 'fZip' => '3729', 'phone' => '477 12',
        ]))->assertStatus(422);
        $e = $r->json('errors');
        $this->assertSame('El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).', $e['email'][0]);
        $this->assertSame('El RFC debe tener 12 (moral) o 13 (física) caracteres.', $e['rfc'][0]);
        $this->assertSame('El código postal fiscal debe tener 5 dígitos.', $e['fZip'][0]);
        $this->assertSame('El teléfono debe tener 10 dígitos.', $e['phone'][0]);
    }

    public function test_correo_repetido_o_de_usuario_del_portal_se_rechaza(): void
    {
        $other = $this->makeCustomer(['email' => 'ya@existe.com']);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.clients-v2.store'), $this->payload(['email' => 'ya@existe.com']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $role = \App\Models\CustomerPortalRole::create(['customer_id' => $other->id, 'name' => 'R', 'is_system' => false]);
        \App\Models\CustomerPortalUser::create(['customer_id' => $other->id, 'role_id' => $role->id, 'first_name' => 'A', 'email' => 'miembro@x.com', 'password' => 'secret123', 'status' => 'active']);
        $this->actingAs($admin)->postJson(route('admin.clients-v2.store'), $this->payload(['email' => 'miembro@x.com']))
            ->assertStatus(422)->assertJsonPath('errors.email.0', \App\Rules\EmailNotPortalMember::MESSAGE);
    }

    public function test_crear_guarda_con_puntuacion_mapea_campos_y_direcciones(): void
    {
        $t1 = Tag::create(['name' => 'Calderas']);
        $t2 = Tag::create(['name' => 'Albercas']);
        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.store'), $this->payload([
            'tags' => [$t1->id, $t2->id], 'wa' => '4441112233', 'same' => false,
            'sStreet' => 'Carretera León–Silao km 8.5, Planta 2', 'sCity' => 'Silao', 'sZip' => '36275', 'sRef' => 'Entrada por caseta 3',
        ]))->assertStatus(201)->assertJsonPath('company', 'Hospital San Rafael, S.A. de C.V.');

        $c = Customer::findOrFail($r->json('id'));
        $this->assertSame('Ing.', $c->first_name);
        $this->assertSame('Marco Antonio Ruiz', $c->last_name);
        $this->assertSame('4441112233', $c->whatsapp);
        $this->assertSame('HSR850120AB4', $c->rfc);
        $this->assertSame('', $c->document_type);
        $this->assertSame('campaña', $c->source);
        $this->assertSame('active', $c->status);
        $this->assertNull($c->password_hash);
        $this->assertEqualsCanonicalizing([$t1->id, $t2->id], $c->tags()->pluck('tags.id')->all());

        $fiscal = $c->customer_addresses()->where('label', 'fiscal')->first();
        $this->assertTrue((bool) $fiscal->is_default);
        $this->assertSame('León', $fiscal->city);
        $envio = $c->customer_addresses()->where('label', 'envio')->first();
        $this->assertSame('Silao', $envio->city);
        $this->assertSame('36275', $envio->postal_code);
        $this->assertSame('Guanajuato', $envio->state);
        $this->assertSame('Entrada por caseta 3', $envio->reference);
        $this->assertFalse((bool) $envio->is_default);
        // El contacto principal se creó solo (Customer::booted).
        $this->assertSame('Ing. Marco Antonio Ruiz', $c->primaryContact->name);
    }

    public function test_editar_actualiza_en_su_lugar_y_conserva_el_id_de_la_fiscal(): void
    {
        $admin = $this->makeAdmin();
        $c = Customer::findOrFail($this->actingAs($admin)->postJson(route('admin.clients-v2.store'), $this->payload())->json('id'));
        $fiscalId = $c->customer_addresses()->where('label', 'fiscal')->value('id');

        $c->refresh();
        $this->actingAs($admin)->putJson(route('admin.clients-v2.update', $c->id), $this->payload([
            'updated_at' => $c->updated_at->toIso8601String(), 'fCity' => 'Silao', 'same' => false,
            'sStreet' => 'Planta 2', 'sCity' => 'Irapuato', 'sZip' => '36500',
        ]))->assertOk();

        $fiscal = CustomerAddress::find($fiscalId);
        $this->assertNotNull($fiscal, 'la dirección fiscal no se borra ni se recrea');
        $this->assertSame('Silao', $fiscal->city);
        $envio = $c->customer_addresses()->where('label', 'envio')->first();
        $this->assertSame('Irapuato', $envio->city);
        $this->assertSame('36500', $envio->postal_code);
        $envioId = $envio->id;

        // Otro guardado con envío distinto conserva también el id del envío.
        $c->refresh();
        $this->actingAs($admin)->putJson(route('admin.clients-v2.update', $c->id), $this->payload([
            'updated_at' => $c->updated_at->toIso8601String(), 'same' => false, 'sStreet' => 'Planta 3', 'sCity' => 'Celaya', 'sZip' => '38000',
        ]))->assertOk();
        $this->assertSame('Celaya', CustomerAddress::find($envioId)->city);

        // Misma que fiscal = true borra el envío; la fiscal sigue.
        $c->refresh();
        $this->actingAs($admin)->putJson(route('admin.clients-v2.update', $c->id), $this->payload(['updated_at' => $c->updated_at->toIso8601String(), 'same' => true]))->assertOk();
        $this->assertNull(CustomerAddress::find($envioId));
        $this->assertNotNull(CustomerAddress::find($fiscalId));
        $this->assertSame(1, $c->customer_addresses()->count());
    }

    public function test_bloqueo_optimista_devuelve_409(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $stale = $c->updated_at->copy()->subMinutes(5)->toIso8601String();
        $this->actingAs($admin)->putJson(route('admin.clients-v2.update', $c->id), $this->payload(['updated_at' => $stale]))
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Otro usuario guardó este cliente mientras lo editabas'));
    }

    public function test_copiar_precarga_como_el_diseno(): void
    {
        $c = $this->makeCustomer(['company' => 'Lácteos del Bajío']);
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.create', ['copiar' => $c->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Lácteos del Bajío (copia)', $html);
        $this->assertStringNotContainsString('value="LBA110823QX1"', $html);
        $this->assertStringNotContainsString('value="' . $c->email . '"', $html);
    }

    public function test_ver_editar_pestanas_y_vista_previa(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $html = $this->actingAs($admin)->get(route('admin.clients-v2.show', $c->id))->assertOk()
            ->assertSee('Modo ver')->assertSee('CLIENTE · PERSONA MORAL')->assertSee('COTIZACIONES')->assertSee('VENTAS')
            ->assertSee('Ventas y CRM')->getContent();
        foreach (['general', 'direcciones', 'contactos', 'cotizaciones', 'pedidos', 'servicios', 'negocios', 'cobranza', 'analisis', 'portal', 'historial'] as $slug) {
            $this->assertStringContainsString('data-sap-tab="' . $slug . '"', $html);
        }
        $this->assertStringContainsString('data-sap-action="save"', $html);

        $this->actingAs($admin)->get(route('admin.clients-v2.show', ['customer' => $c->id, 'modo' => 'editar']))
            ->assertOk()->assertSee('Editando: Lácteos del Bajío')->assertSee('Sin cambios todavía');
        $this->actingAs($admin)->get(route('admin.clients-v2.show', ['customer' => $c->id, 'vista' => 'portal', 'tab' => 'portal']))
            ->assertOk()->assertSee('"openPreview":true', false)->assertSee('Hola, Gabriela Ortiz Ramírez');
    }

    public function test_sin_clients_edit_no_hay_guardar_y_put_da_403(): void
    {
        $u = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $c = $this->makeCustomer();
        $html = $this->actingAs($u)->get(route('admin.clients-v2.show', ['customer' => $c->id, 'modo' => 'editar']))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-sap-action="save"', $html);
        $this->assertStringContainsString('Modo ver', $html);
        $this->actingAs($u)->putJson(route('admin.clients-v2.update', $c->id), $this->payload())->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.clients-v2.store'), $this->payload())->assertForbidden();
        // La ruta la cuida el middleware permission (redirige con aviso en peticiones HTML).
        $this->assertContains($this->actingAs($u)->get(route('admin.clients-v2.create'))->status(), [302, 403]);
    }

    public function test_la_actualizacion_clasica_sigue_funcionando(): void
    {
        $c = $this->makeCustomer();
        $this->actingAs($this->makeAdmin())->putJson(route('admin.clients.update', $c->id), [
            'full_name' => 'Gabriela Ortiz', 'company' => 'Lacteos del Bajio', 'email' => $c->email, 'phone' => '4771234567',
            'source' => 'referido', 'status' => 'active', 'address_line1' => 'Av Universidad 1020', 'city' => 'Leon', 'same_as_fiscal' => true,
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertSame('Lacteos del Bajio', $c->fresh()->company);
    }

    public function test_sitio_web_del_cliente(): void
    {
        $this->actingAs($this->makeAdmin());
        $form = ['name' => 'Ana López', 'src' => 'web', 'status' => 'active', 'same' => true];
        $id = $this->postJson(route('admin.clients-v2.store'), $form + ['web' => 'www.empresa.com'])->assertCreated()->json('id');
        $this->assertSame('https://www.empresa.com', Customer::find($id)->website);
        $this->get(route('admin.clients-v2.show', $id))->assertOk()->assertSee('href="https://www.empresa.com"', false);

        $this->putJson(route('admin.clients-v2.update', $id), $form + ['web' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors('web');
        $this->putJson(route('admin.clients-v2.update', $id), $form)->assertOk(); // una pantalla vieja no lo manda: no se borra
        $this->assertSame('https://www.empresa.com', Customer::find($id)->website);
        $this->putJson(route('admin.clients-v2.update', $id), $form + ['web' => ''])->assertOk();
        $this->assertNull(Customer::find($id)->website);
    }
}

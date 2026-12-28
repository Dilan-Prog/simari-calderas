<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Clientes v2 — Vista general «Índice de clientes»: página, datos de la hoja, edición en celda, lote, Excel y permisos. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function data($user, array $params = [])
    {
        return $this->actingAs($user)->getJson(route('admin.clients-v2.data', $params));
    }

    public function test_la_pagina_responde_404_con_el_interruptor_apagado(): void
    {
        \App\Models\Setting::set('ui.sap_clients', '0'); // la caché estática de Setting vive entre pruebas
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.index'))->assertNotFound();
        $this->actingAs($this->makeAdmin())->getJson(route('admin.clients-v2.data'))->assertNotFound();
    }

    public function test_la_pagina_se_pinta_con_el_diseno(): void
    {
        $this->enableClientsV2();
        Tag::create(['name' => 'Calderas']);

        $res = $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.index'))->assertOk();
        $res->assertSee('Índice de clientes')
            ->assertSee('Mostrar:')
            ->assertSee('Leer constancia SAT')
            ->assertSee('constancia=1', false)
            ->assertSee('data-clients-list', false)
            ->assertSee('Clientes de calderas')
            ->assertSee('Flujo de documentos')
            ->assertSee('data-clients-delete', false)
            ->assertSee('clients-list.js', false)
            ->assertSee('clients-delete.js', false)
            ->assertDontSee('data-sap-action="export"', false)
            ->assertDontSee('data-sap-action="import"', false)
            ->assertDontSee('data-alv="chart"', false);
    }

    public function test_un_rol_de_solo_lectura_no_ve_crear_ni_eliminar(): void
    {
        $this->enableClientsV2();
        $u = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->actingAs($u)->get(route('admin.clients-v2.index'))->assertOk()
            ->assertDontSee('data-sap-action="create"', false)
            ->assertDontSee('data-sap-action="delete"', false)
            ->assertDontSee('Leer constancia SAT')
            ->assertSee('Solo lectura');
    }

    public function test_datos_con_columnas_del_diseno(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer(['email' => 'compras@lacteos.mx', 'phone' => '4771234567']);
        $c->customer_addresses()->create(['label' => 'envio', 'address_line1' => 'X', 'city' => 'Silao', 'state' => 'Gto.', 'country' => 'México', 'is_default' => false]);
        $c->customer_addresses()->create(['label' => 'fiscal', 'address_line1' => 'Y', 'city' => 'León', 'state' => 'Gto.', 'country' => 'México', 'is_default' => true]);
        $tag = Tag::create(['name' => 'Calderas']);
        $c->tags()->attach($tag->id);

        $row = $this->data($this->makeAdmin())->assertOk()->json('rows.0');
        $this->assertSame('Lácteos del Bajío', $row['company']);
        $this->assertSame('Gabriela Ortiz Ramírez', $row['name']);
        $this->assertSame('compras@lacteos.mx · 4771234567', $row['contact']);
        $this->assertSame('LBA110823QX1', $row['rfc']);
        $this->assertSame('Calderas', $row['tags']);
        $this->assertSame('Moral', $row['tipo_label']);
        $this->assertSame('León, Gto.', $row['city']);
        $this->assertSame('active', $row['status']);
        $this->assertSame(['Activo', 'ok'], [$row['status_label'], $row['status_tone']]);
        $this->assertStringEndsWith('/clientes-v2/' . $c->id, $row['url']);
    }

    public function test_busqueda_sin_acentos_y_cada_palabra(): void
    {
        $this->enableClientsV2();
        $this->makeCustomer(['company' => 'Lácteos del Bajío', 'rfc' => 'LBA110823QX1']);
        $this->makeCustomer(['company' => 'Hotel Sierra Azul', 'first_name' => 'Rodrigo', 'last_name' => 'Medina', 'rfc' => 'HSA0904152K7']);
        $admin = $this->makeAdmin();

        $this->assertSame(['Lácteos del Bajío'], array_column($this->data($admin, ['q' => 'lacteos bajio'])->json('rows'), 'company'));
        $this->assertSame(['Hotel Sierra Azul'], array_column($this->data($admin, ['q' => 'rodrigo azul'])->json('rows'), 'company'));
        $this->assertSame(['Hotel Sierra Azul'], array_column($this->data($admin, ['q' => 'hsa0904'])->json('rows'), 'company'));
        $this->assertSame(0, $this->data($admin, ['q' => 'lacteos rodrigo'])->json('total'));
    }

    public function test_filtros_estado_etiqueta_origen_y_por_columna(): void
    {
        $this->enableClientsV2();
        $a = $this->makeCustomer(['company' => 'A Activo', 'status' => 'active', 'source' => 'web']);
        $b = $this->makeCustomer(['company' => 'B Suspendido', 'status' => 'suspended', 'channel' => 'campana']);
        $this->makeCustomer(['company' => 'C Inactivo', 'status' => 'inactive', 'source' => 'referido', 'tipo_persona' => 'fisica']);
        $tag = Tag::create(['name' => 'Albercas']);
        $b->tags()->attach($tag->id);
        $admin = $this->makeAdmin();

        $this->assertSame(['B Suspendido'], array_column($this->data($admin, ['status' => 'suspended'])->json('rows'), 'company'));
        $this->assertSame(['B Suspendido'], array_column($this->data($admin, ['tag' => $tag->id])->json('rows'), 'company'));
        $this->assertSame(['B Suspendido'], array_column($this->data($admin, ['channel' => 'campana'])->json('rows'), 'company'));
        $this->assertSame(['A Activo'], array_column($this->data($admin, ['cf' => ['company' => 'a activo']])->json('rows'), 'company'));
        $this->assertSame(['C Inactivo'], array_column($this->data($admin, ['cf' => ['tipo' => 'fisica']])->json('rows'), 'company'));
        $this->assertSame(['B Suspendido'], array_column($this->data($admin, ['cf' => ['tags' => 'alber']])->json('rows'), 'company'));
        $this->assertSame(3, $this->data($admin, ['status' => 'bogus'])->json('total'));
    }

    public function test_orden_y_paginacion(): void
    {
        $this->enableClientsV2();
        foreach (['Delta', 'Alfa', 'Charlie', 'Bravo', 'Eco'] as $i => $n) {
            $this->makeCustomer(['company' => $n, 'rfc' => 'ABC01010' . $i . 'AA' . $i]);
        }
        $admin = $this->makeAdmin();

        $res = $this->data($admin, ['per_page' => 2, 'page' => 2])->assertOk();
        $this->assertSame(['Charlie', 'Delta'], array_column($res->json('rows'), 'company'));
        $this->assertSame([5, 2, 3], [$res->json('total'), $res->json('page'), $res->json('last_page')]);

        $desc = $this->data($admin, ['sort_col' => 'company', 'sort_dir' => 'desc', 'per_page' => 'all']);
        $this->assertSame(['Eco', 'Delta', 'Charlie', 'Bravo', 'Alfa'], array_column($desc->json('rows'), 'company'));
        // Página fuera de rango y columna de orden desconocida: responde sin error.
        $this->data($admin, ['per_page' => 2, 'page' => 99, 'sort_col' => 'drop table'])->assertOk();
    }

    public function test_guardar_celdas_nombre_rfc_y_estado(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.cells'), ['changes' => [
            ['id' => $c->id, 'field' => 'name', 'value' => 'Rodrigo Medina Salas'],
            ['id' => $c->id, 'field' => 'rfc', 'value' => 'hsa0904152k7'],
            ['id' => $c->id, 'field' => 'status', 'value' => 'suspended'],
        ]])->assertOk();

        $this->assertTrue($res->json('ok'));
        $c->refresh();
        $this->assertSame(['Rodrigo', 'Medina Salas', 'HSA0904152K7', 'suspended'], [$c->first_name, $c->last_name, $c->rfc, $c->status]);
        // El contacto principal se sincroniza al guardar el cliente.
        $this->assertDatabaseHas('customer_contacts', ['customer_id' => $c->id, 'is_primary' => true, 'name' => 'Rodrigo Medina Salas']);
    }

    public function test_guardar_celdas_devuelve_errores_por_celda(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.cells'), ['changes' => [
            ['id' => $c->id, 'field' => 'rfc', 'value' => 'LBA1108'],
            ['id' => $c->id, 'field' => 'name', 'value' => '  '],
            ['id' => $c->id, 'field' => 'status', 'value' => 'borrador'],
            ['id' => $c->id, 'field' => 'company', 'value' => 'X'],
            ['id' => 999999, 'field' => 'rfc', 'value' => 'LBA110823QX1'],
        ]])->assertOk();

        $this->assertFalse($res->json('ok'));
        $errors = collect($res->json('results'))->pluck('error', 'field');
        $this->assertSame('El RFC debe tener 12 (moral) o 13 (física) caracteres.', $res->json('results.0.error'));
        $this->assertSame('El nombre completo es obligatorio.', $errors['name']);
        $this->assertSame('Elige Activo, Inactivo o Suspendido.', $errors['status']);
        $this->assertSame('Esta columna no se edita en la hoja.', $errors['company']);
        $this->assertSame('El cliente ya no existe.', $res->json('results.4.error'));
        $this->assertSame('LBA110823QX1', $c->fresh()->rfc);
    }

    public function test_guardar_celda_sitio_web_igual_que_la_ficha(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $admin = $this->makeAdmin();
        $save = fn ($v) => $this->actingAs($admin)->postJson(route('admin.clients-v2.cells'), ['changes' => [['id' => $c->id, 'field' => 'website', 'value' => $v]]])->assertOk();

        $this->assertTrue($save('www.empresa.com')->json('ok'));
        $this->assertSame('https://www.empresa.com', $c->fresh()->website);
        $this->assertSame('El sitio web no parece una dirección válida (ej. www.empresa.com).', $save('no es un sitio')->json('results.0.error'));
        $this->assertSame('https://www.empresa.com', $c->fresh()->website);
        $this->assertTrue($save('')->json('ok'));
        $this->assertNull($c->fresh()->website);
    }

    public function test_etiquetas_se_editan_en_la_hoja(): void
    {
        $c = $this->makeCustomer();
        [$cal, $alb, $otra] = array_map(fn ($n) => Tag::create(['name' => $n]), ['Calderas', 'Albercas', 'Otra']);
        $c->tags()->attach([$cal->id, $otra->id]);
        $admin = $this->makeAdmin();
        $row = fn () => $this->data($admin)->json('rows.0');
        $save = fn ($value, $from) => $this->actingAs($admin)->postJson(route('admin.clients-v2.cells'), ['changes' => [['id' => $c->id, 'field' => 'tags', 'value' => $value, 'from' => $from]]])->assertOk();

        $this->assertSame("{$cal->id},{$otra->id}", $row()['tag_ids']);
        // Agrega una y quita otra; «Otra» no se veía al editar (la puso otra persona) y se respeta.
        $save((string) $alb->id, (string) $cal->id)->assertJsonPath('ok', true);
        $this->assertSame('Albercas, Otra', $row()['tags']);
        $save('999999', '')->assertJsonPath('ok', false);
        $save(null, "{$alb->id},{$otra->id}")->assertJsonPath('ok', true);
        $this->assertSame(['', ''], [$row()['tags'], $row()['tag_ids']]);
    }

    public function test_un_rol_sin_editar_no_puede_guardar_ni_usar_el_lote(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $u = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);

        $this->data($u)->assertOk();
        $this->actingAs($u)->postJson(route('admin.clients-v2.cells'), ['changes' => [['id' => $c->id, 'field' => 'status', 'value' => 'inactive']]])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.clients-v2.bulk.status'), ['ids' => [$c->id], 'status' => 'inactive'])->assertForbidden();
        $this->assertSame('active', $c->fresh()->status);
    }

    public function test_lote_cambiar_estado_y_asignar_etiqueta(): void
    {
        $this->enableClientsV2();
        $a = $this->makeCustomer(['company' => 'A']);
        $b = $this->makeCustomer(['company' => 'B']);
        $t1 = Tag::create(['name' => 'Calderas']);
        $t2 = Tag::create(['name' => 'Albercas']);
        $b->tags()->attach($t1->id);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.clients-v2.bulk.status'), ['ids' => [$a->id, $b->id], 'status' => 'suspended'])
            ->assertOk()->assertJson(['updated' => 2, 'label' => 'Suspendido']);
        $this->assertSame(['suspended', 'suspended'], [$a->fresh()->status, $b->fresh()->status]);
        $this->actingAs($admin)->postJson(route('admin.clients-v2.bulk.status'), ['ids' => [$a->id], 'status' => 'borrador'])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('admin.clients-v2.bulk.tags'), ['ids' => [$a->id, $b->id], 'tag_ids' => [$t1->id, $t2->id]])
            ->assertOk()->assertJson(['updated' => 2, 'tags' => ['Albercas', 'Calderas']]);
        $this->assertSame(4, DB::table('customer_tag')->whereIn('customer_id', [$a->id, $b->id])->count());
    }

    public function test_exportar_xlsx_con_filtros_y_columnas_visibles(): void
    {
        $this->enableClientsV2();
        $this->makeCustomer(['company' => 'Activo SA', 'status' => 'active']);
        $this->makeCustomer(['company' => 'Suspendido SA', 'status' => 'suspended']);

        $res = $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.export', ['status' => 'suspended', 'cols' => ['company', 'status']]));
        $res->assertOk();
        $this->assertStringContainsString('clientes_hoja_', $res->headers->get('content-disposition'));

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertSame([['Empresa', 'Estado'], ['Suspendido SA', 'Suspendido']], $sheet);
    }

    public function test_variantes_se_guardan_con_su_propia_clave_de_hoja(): void
    {
        $this->enableClientsV2();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.clients-v2.layouts.store'), [
            'grid' => 'clients-v2', 'name' => 'De León', 'config' => ['columns' => [['key' => 'company', 'visible' => true, 'width' => 200]], 'query' => ['q' => 'leon']],
        ])->assertOk();

        $this->assertDatabaseHas('sap_grid_layouts', ['grid_key' => 'clients-v2', 'name' => 'De León']);
        $this->actingAs($admin)->getJson(route('admin.clients-v2.layouts.index', ['grid' => 'clients-v2']))->assertOk()->assertJsonPath('layouts.0.name', 'De León');
    }
}

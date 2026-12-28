<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Clientes v2 — Ayuda de búsqueda F4: listas fijas (tipo, documento, origen, estado) y etiquetas con alta. */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    private function f4($user, string $entity)
    {
        return $this->actingAs($user)->getJson(route('admin.clients-v2.f4', $entity));
    }

    public function test_listas_fijas_con_su_titulo(): void
    {
        $this->enableClientsV2();
        $admin = $this->makeAdmin();

        $this->f4($admin, 'tipo')->assertOk()
            ->assertJsonPath('meta.title', 'Seleccionar tipo de persona')
            ->assertJsonFragment(['id' => 'moral', 'code' => 'moral']);
        $this->f4($admin, 'doc')->assertOk()->assertJsonPath('meta.title', 'Seleccionar tipo de documento')->assertJsonFragment(['id' => 'cfdi']);
        $this->f4($admin, 'channel')->assertOk()->assertJsonPath('meta.title', 'Seleccionar «Llegó por»')->assertJsonFragment(['id' => 'recomendacion']);

        $st = $this->f4($admin, 'status')->assertOk()->assertJsonPath('meta.title', 'Seleccionar estado del cliente');
        $this->assertSame(['active', 'inactive', 'suspended'], array_column($st->json('rows'), 'id'));
        $this->assertSame('Suspendido', $st->json('rows.2.label'));
        $this->assertSame('bad', $st->json('rows.2.tone'));
    }

    public function test_etiquetas_con_conteo_de_clientes_y_alta(): void
    {
        $this->enableClientsV2();
        $admin = $this->makeAdmin();
        $t = Tag::create(['name' => 'Calderas']);
        $this->makeCustomer()->tags()->attach($t->id);

        $res = $this->f4($admin, 'tags')->assertOk()->assertJsonPath('meta.title', 'Seleccionar etiquetas');
        $this->assertSame([['id' => $t->id, 'label' => 'Calderas', 'name' => 'Calderas', 'customers' => 1]], $res->json('rows'));
        $this->assertNotEmpty($res->json('createFields'));

        $this->actingAs($admin)->postJson(route('admin.clients-v2.f4.store', 'tags'), ['name' => '  Albercas  '])
            ->assertCreated()->assertJsonPath('row.label', 'Albercas');
        // Ya existe (sin distinguir mayúsculas): la devuelve en vez de duplicarla.
        $this->actingAs($admin)->postJson(route('admin.clients-v2.f4.store', 'tags'), ['name' => 'calderas'])
            ->assertOk()->assertJsonPath('row.id', $t->id);
        $this->assertSame(2, Tag::count());
        $this->actingAs($admin)->postJson(route('admin.clients-v2.f4.store', 'tags'), ['name' => ''])->assertStatus(422);
    }

    public function test_entidad_desconocida_o_sin_alta(): void
    {
        $this->enableClientsV2();
        $admin = $this->makeAdmin();
        $this->f4($admin, 'bancos')->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.clients-v2.f4.store', 'status'), ['name' => 'X'])->assertStatus(405);
    }

    public function test_permisos_y_interruptor(): void
    {
        \App\Models\Setting::set('ui.sap_clients', '0'); // la caché estática de Setting vive entre pruebas
        $this->f4($this->makeAdmin(), 'tipo')->assertNotFound();

        $this->enableClientsV2();
        $ro = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->f4($ro, 'tags')->assertOk();
        $this->actingAs($ro)->postJson(route('admin.clients-v2.f4.store', 'tags'), ['name' => 'Nueva'])->assertForbidden();
        $this->assertSame(0, Tag::count());
    }
}

<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F4 «Proyecto» de Cotizaciones v2: Crear / Editar proyecto con la forma completa en ventana (popup=1). */
class ProjectPopupTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_la_f4_de_proyectos_ofrece_paginas_de_alta_y_edicion_en_ventana(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'projects'))->assertOk();

        $this->assertStringContainsString('/admin/proyectos/crear?embed=1&popup=1', $r->json('meta.createPage'));
        $this->assertStringContainsString('/admin/proyectos/__ID__/editar?embed=1&popup=1', $r->json('meta.editPage'));
    }

    public function test_crear_y_editar_en_ventana_avisan_a_la_cotizacion_en_lugar_de_redirigir(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.projects.create', ['embed' => 1, 'popup' => 1]))
            ->assertOk()->assertSee('name="popup" value="1"', false);

        $this->actingAs($admin)->post(route('admin.projects.store'), ['name' => 'Planta norte', 'status' => 'levantamiento', 'popup' => 1, 'embed' => 1])
            ->assertOk()->assertSee('sap:record-saved', false)->assertSee('Planta norte');
        $p = Project::where('name', 'Planta norte')->firstOrFail();

        $this->actingAs($admin)->put(route('admin.projects.update', $p), ['name' => 'Planta norte 2', 'status' => 'levantamiento', 'popup' => 1, 'embed' => 1])
            ->assertOk()->assertSee('sap:record-saved', false);
        $this->assertSame('Planta norte 2', $p->fresh()->name);

        // Sin popup sigue igual: redirige a la ficha del proyecto.
        $this->actingAs($admin)->post(route('admin.projects.store'), ['name' => 'Planta sur', 'status' => 'levantamiento'])
            ->assertRedirect();
    }
}

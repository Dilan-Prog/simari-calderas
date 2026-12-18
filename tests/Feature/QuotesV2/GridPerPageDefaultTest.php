<?php

namespace Tests\Feature\QuotesV2;

use App\Models\UserPreference;
use App\Support\SapGridPrefs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Casilla «Por defecto» junto a «Mostrar:»: filas por página guardadas por usuario y por hoja. */
class GridPerPageDefaultTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_guardar_usar_y_quitar_las_filas_por_defecto(): void
    {
        $admin = $this->makeAdmin();
        $url = route('admin.sap-grid.per-page', ['grid' => 'quotes-v2']);

        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()
            ->assertViewHas('config', fn ($c) => $c['perPageDefault'] === 20 && $c['perPageSaved'] === null && $c['perPagePrefUrl'] === $url);

        $this->actingAs($admin)->putJson($url, ['per_page' => 50])->assertOk()->assertJsonPath('per_page', 50);
        $this->assertSame(50, UserPreference::get($admin->id, SapGridPrefs::key('quotes-v2')));
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()
            ->assertViewHas('config', fn ($c) => $c['perPageDefault'] === 50 && $c['perPageSaved'] === 50);

        $this->actingAs($admin)->putJson($url, ['per_page' => 'all'])->assertOk()->assertJsonPath('per_page', 'all');
        $this->actingAs($admin)->putJson($url, ['per_page' => 0])->assertStatus(422);
        $this->actingAs($admin)->putJson($url, ['per_page' => 'abc'])->assertStatus(422);
        $this->assertSame('all', UserPreference::get($admin->id, SapGridPrefs::key('quotes-v2')));

        $this->actingAs($admin)->putJson($url, ['per_page' => null])->assertOk()->assertJsonPath('per_page', null);
        $this->assertNull(UserPreference::get($admin->id, SapGridPrefs::key('quotes-v2')));
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()
            ->assertViewHas('config', fn ($c) => $c['perPageDefault'] === 20);
    }

    public function test_cada_usuario_tiene_su_preferencia_y_la_hoja_debe_ser_valida(): void
    {
        $a = $this->makeAdmin();
        $b = $this->makeAdmin();
        $this->actingAs($a)->putJson(route('admin.sap-grid.per-page', ['grid' => 'quotes-v2']), ['per_page' => 100])->assertOk();
        $this->assertNull(UserPreference::get($b->id, SapGridPrefs::key('quotes-v2')));
        $this->assertContains($this->actingAs($a)->putJson('/admin/hojas/NO_VALIDA/filas-por-defecto', ['per_page' => 10])->status(), [404, 405]);
    }
}

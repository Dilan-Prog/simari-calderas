<?php

namespace Tests\Feature\BrandsV2;

use App\Models\Brand;
use App\Models\Role;
use App\Models\ShippingRule;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Marcas (26 dic 2026): hoja, ficha (crear, editar, copiar), lote y eliminar. */
class BrandsV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function brand(string $name, array $extra = []): Brand
    {
        return Brand::create($extra + ['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'is_active' => true, 'show_on_site' => true]);
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'Honeywell', 'slug' => 'honeywell', 'description' => 'Controles', 'redirect_url' => '', 'show_on_site' => '1', 'is_active' => '1',
            'logo_url' => 'https://ejemplo.test/h.webp', 'logo_alt' => 'Logotipo de Honeywell', 'seo_title' => 'Honeywell', 'seo_description' => 'Controles de flama'];
    }

    public function test_hoja_filtra_y_la_ficha_se_muestra(): void
    {
        $this->actingAs($this->admin());
        $a = $this->brand('Rinnai', ['logo_url' => 'https://ejemplo.test/r.webp']);
        $this->brand('Hach', ['show_on_site' => false, 'logo_alt' => 'Logotipo de Hach']);
        $p = $this->makeProduct(['name' => 'Calentador Rinnai']);
        $p->update(['brand_id' => $a->id]);

        $this->get(route('admin.brands-v2.index'))->assertOk()->assertSee('Índice de marcas');
        $rows = $this->getJson(route('admin.brands-v2.data', ['q' => 'rinnai']))->assertOk()->json('rows');
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['prods']);
        $this->assertSame('Sin ALT', $rows[0]['alt_label']);
        $this->assertSame(['Hach'], array_column($this->getJson(route('admin.brands-v2.data', ['site' => 'no']))->json('rows'), 'name'));

        $this->get(route('admin.brands-v2.show', $a->id))->assertOk()->assertSee('Calentador Rinnai');
        $this->get(route('admin.brands-v2.edit', $a->id))->assertOk()->assertSee('openImagePicker', false);
        $this->get(route('admin.brands-v2.create', ['copy' => $a->id]))->assertOk()->assertSee('Rinnai (copia)')->assertSee('rinnai-copia');
    }

    public function test_crear_y_editar_guardan_todo_en_un_solo_movimiento(): void
    {
        $this->actingAs($this->admin());
        $this->postJson(route('admin.brands-v2.store'), $this->form(['slug' => 'Honey Well']))->assertOk();
        $b = Brand::where('slug', 'honey-well')->firstOrFail();
        $this->assertSame('Controles de flama', $b->seo_description);

        \DB::table('brands')->where('id', $b->id)->update(['logo_url' => 'storage/marcas/h.webp']);
        $b->refresh();
        $logs = SystemLog::where('entity_type', 'brand')->where('entity_id', $b->id)->count();
        $this->putJson(route('admin.brands-v2.update', $b->id), $this->form(['name' => 'Honeywell MX', 'logo_url' => $b->logo_url, 'seo_title' => 'Nuevo', 'is_active' => '0']))->assertOk();
        $b->refresh();
        $this->assertSame('storage/marcas/h.webp', $b->getRawOriginal('logo_url'), 'Sin tocar el logo se conserva el valor guardado');
        $this->assertSame('Nuevo', $b->seo_title);
        $this->assertFalse($b->is_active);
        $this->assertSame($logs + 1, SystemLog::where('entity_type', 'brand')->where('entity_id', $b->id)->count());
    }

    public function test_validaciones(): void
    {
        $this->actingAs($this->admin());
        $this->brand('Simari');
        $post = fn (array $o) => $this->postJson(route('admin.brands-v2.store'), $this->form($o))->assertStatus(422);

        $post(['name' => ''])->assertJsonValidationErrors('name');
        $post(['name' => 'Simari'])->assertJsonValidationErrors('name');
        $post(['slug' => 'SIMARI'])->assertJsonValidationErrors('slug');
        $post(['redirect_url' => 'catalogo/rinnai'])->assertJsonValidationErrors('redirect_url');
        $post(['redirect_url' => 'javascript:alert(1)'])->assertJsonValidationErrors('redirect_url');
        $post(['logo_alt' => ''])->assertJsonValidationErrors('logo_alt');
        $post(['seo_title' => str_repeat('a', 61)])->assertJsonValidationErrors('seo_title');
        // Oculta en el sitio no exige ALT.
        $this->postJson(route('admin.brands-v2.store'), $this->form(['logo_alt' => '', 'show_on_site' => '0']))->assertOk();
    }

    public function test_lote_activa_y_rellena_el_alt_sin_pisar(): void
    {
        $this->actingAs($this->admin());
        $a = $this->brand('Uno', ['logo_url' => 'https://ejemplo.test/1.webp']);
        $b = $this->brand('Dos', ['logo_url' => 'https://ejemplo.test/2.webp', 'logo_alt' => 'Propio']);
        $c = $this->brand('Tres');
        $d = $this->brand('Cuatro', ['logo_url' => 'https://ejemplo.test/4.webp']);
        $ids = [$a->id, $b->id, $c->id];

        $this->postJson(route('admin.brands-v2.bulk'), ['action' => 'fill-alt', 'ids' => $ids])->assertOk()->assertJson(['done' => 1]);
        $this->assertSame('Logotipo de Uno', $a->fresh()->logo_alt);
        $this->assertSame('Propio', $b->fresh()->logo_alt);
        $this->assertNull($c->fresh()->logo_alt);
        $this->assertNull($d->fresh()->logo_alt, 'Solo las seleccionadas');

        $this->postJson(route('admin.brands-v2.bulk'), ['action' => 'deactivate', 'ids' => $ids])->assertOk()->assertJson(['done' => 3]);
        $this->assertFalse($a->fresh()->is_active);
        $this->assertTrue($d->fresh()->is_active);
    }

    public function test_eliminar_bloquea_con_productos_avisa_y_pide_el_slug(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Pentair');
        $p = $this->makeProduct(['name' => 'Bomba']);
        $p->update(['brand_id' => $b->id]);
        ShippingRule::create(['brand_id' => $b->id, 'shipping_cost' => 100, 'is_active' => true]);

        $deps = $this->postJson(route('admin.brands-v2.dependencies'), ['ids' => [$b->id]])->assertOk();
        $this->assertCount(1, $deps->json('items.0.blockers'));
        $this->assertSame('pentair', $deps->json('confirm'));
        $this->assertStringContainsString('regla de envío', implode(' ', $deps->json('items.0.warnings')));
        $this->deleteJson(route('admin.brands-v2.destroy'), ['ids' => [$b->id], 'confirm' => 'pentair'])->assertStatus(422);
        $this->assertNotNull($b->fresh());

        $p->delete(); // a la papelera: ya no bloquea, solo avisa
        $deps = $this->postJson(route('admin.brands-v2.dependencies'), ['ids' => [$b->id]]);
        $this->assertSame([], $deps->json('items.0.blockers'));
        $this->assertStringContainsString('papelera', implode(' ', $deps->json('items.0.warnings')));
        $this->deleteJson(route('admin.brands-v2.destroy'), ['ids' => [$b->id], 'confirm' => 'otra'])->assertStatus(422);
        $this->deleteJson(route('admin.brands-v2.destroy'), ['ids' => [$b->id], 'confirm' => 'pentair'])->assertOk();
        $this->assertNull($b->fresh());
    }

    public function test_sin_permiso_no_entra(): void
    {
        $role = Role::create(['name_role' => 'Vendedor', 'name_role_es' => 'Vendedor']);
        $u = $this->admin();
        $u->update(['role_id' => $role->id]);
        $this->actingAs($u->fresh())->getJson(route('admin.brands-v2.data'))->assertForbidden();
    }
}

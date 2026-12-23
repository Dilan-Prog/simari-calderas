<?php

namespace Tests\Feature\Collections;

use App\Models\Collection;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos de una colección: tipo real (manual / automática) y lupa F4 de etiquetas de las condiciones. */
class CollectionProductsPageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->actingAs(User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]));
    }

    private function product(string $name, array $tags, bool $visible = true): void
    {
        $this->makeProduct(['name' => $name, 'sku' => 'T-' . uniqid(), 'tags' => $tags, 'is_active' => true, 'publish_on_website' => $visible]);
    }

    public function test_la_automatica_dice_automatica_y_lista_lo_que_cumple_sus_reglas(): void
    {
        $this->product('Bomba Rinnai', ['Rinnai']);
        $this->product('Caldera ajena', ['Otra']);
        $c = Collection::create(['name' => 'Rinnai', 'slug' => 'rinnai', 'type' => 'automatic', 'match_type' => 'all', 'is_active' => true]);
        $c->rules()->create(['field' => 'tag', 'operator' => 'equals', 'value' => 'Rinnai']);

        $this->get(route('admin.collections.show', $c->id))->assertOk()
            ->assertSee('collection-type-badge automatic', false)->assertSee('Automática')
            ->assertDontSee('collection-type-badge manual', false)
            ->assertSee('Bomba Rinnai')->assertDontSee('Caldera ajena')
            ->assertSee('1 producto cumple')
            ->assertDontSee('collectionProductInput', false);
    }

    public function test_la_manual_conserva_buscador_y_quitar(): void
    {
        $c = Collection::create(['name' => 'Manual', 'slug' => 'manual', 'type' => 'manual', 'is_active' => true]);
        $this->get(route('admin.collections.show', $c->id))->assertOk()
            ->assertSee('collection-type-badge manual', false)->assertSee('collectionProductInput', false);
    }

    public function test_lupa_de_etiquetas_y_editor_con_f4(): void
    {
        $this->product('A', ['Rinnai', 'Bomba']);
        $this->product('B', ['Rinnai', 'Ánodo'], false);
        $res = $this->getJson(route('admin.collections.tags.f4'))->assertOk();
        $this->assertSame(['Ánodo' => 0, 'Bomba' => 1, 'Rinnai' => 1], array_column($res->json('rows'), 'products', 'id'));

        $c = Collection::create(['name' => 'X', 'slug' => 'x', 'type' => 'automatic', 'match_type' => 'all', 'is_active' => true]);
        $this->get(route('admin.collections.live-editor', $c->id))->assertOk()
            ->assertSee('sap-f4.js', false)->assertSee('tagsF4Url', false);
    }
}

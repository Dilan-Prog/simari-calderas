<?php

namespace Tests\Feature\Collections;

use App\Models\Collection;
use App\Models\CollectionRule;
use App\Models\CollectionRuleGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Conteo en vivo del panel «Tipo y reglas» del editor en vivo: cuenta lo que coincide con el
 * borrador (grupos + incluidos − excluidos) sin guardar nada.
 */
class CollectionPreviewCountTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        Collection::setSchemaSupport(null, null);
    }

    protected function tearDown(): void
    {
        Collection::setSchemaSupport(null, null);
        parent::tearDown();
    }

    private function adminUser(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX010101000',
            'role_id' => $role->id,
        ]);
    }

    private function catalog(): array
    {
        $cat = $this->makeCategory('Calentadores');
        $mk = fn (string $name, array $tags, array $over = []) => $this->makeProduct($cat, array_merge(['name' => $name, 'tags' => $tags], $over));

        return [
            'paso'     => $mk('Rinnai RSB', ['Rinnai', 'Boiler de paso']),
            'electric' => $mk('Rinnai EPI', ['Rinnai', 'Boiler eléctrico']),
            'ruido'    => $mk('Arrocera Rinnai', ['Rinnai']),
            'bosch'    => $mk('Bosch de paso', ['Bosch', 'Boiler de paso']),
            'oculto'   => $mk('Rinnai oculto', ['Rinnai', 'Boiler de paso'], ['publish_on_website' => false]),
        ];
    }

    private function collection(): Collection
    {
        return Collection::create([
            'name' => 'Calentador Rinnai', 'slug' => 'calentador-rinnai-' . uniqid(),
            'type' => 'automatic', 'match_type' => 'all', 'is_active' => true,
        ]);
    }

    private function rinnaiGroups(): array
    {
        return [
            ['match' => 'all', 'rules' => [['field' => 'tag', 'operator' => 'equals', 'value' => 'Rinnai']]],
            ['match' => 'any', 'rules' => [
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler de paso'],
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler eléctrico'],
                ['field' => 'tag', 'operator' => 'equals', 'value' => ''], // se omite
            ]],
        ];
    }

    public function test_cuenta_grupos_incluidos_y_excluidos_sin_guardar(): void
    {
        $p = $this->catalog();
        $c = $this->collection();
        $admin = $this->adminUser();
        $url = route('admin.collections.live-editor.preview-count', $c->id);

        // Rinnai Y (paso O eléctrico): RSB + EPI (el oculto no cuenta).
        $this->actingAs($admin)->postJson($url, ['match_type' => 'all', 'groups' => $this->rinnaiGroups()])
            ->assertOk()->assertJson(['success' => true, 'has_rules' => true, 'rules_count' => 2, 'count' => 2]);

        // Cualquier grupo: Rinnai O (paso O eléctrico) → + arrocera + Bosch.
        $this->actingAs($admin)->postJson($url, ['match_type' => 'any', 'groups' => $this->rinnaiGroups()])
            ->assertOk()->assertJson(['rules_count' => 4, 'count' => 4]);

        // + Bosch incluido, − EPI excluido; el oculto incluido no cuenta (no es visible).
        $this->actingAs($admin)->postJson($url, [
            'match_type' => 'all', 'groups' => $this->rinnaiGroups(),
            'include_ids' => [$p['bosch']->id, $p['oculto']->id],
            'exclude_ids' => [$p['electric']->id],
        ])->assertOk()->assertJson(['rules_count' => 2, 'count' => 2]);

        // No guardó nada.
        $this->assertSame(0, CollectionRule::where('collection_id', $c->id)->count());
        $this->assertSame(0, CollectionRuleGroup::where('collection_id', $c->id)->count());
    }

    public function test_sin_condiciones_cuenta_todo_el_catalogo_visible(): void
    {
        $this->catalog();
        $c = $this->collection();

        $this->actingAs($this->adminUser())
            ->postJson(route('admin.collections.live-editor.preview-count', $c->id), ['groups' => [['match' => 'all', 'rules' => []]]])
            ->assertOk()->assertJson(['has_rules' => false, 'rules_count' => 4, 'count' => 4]);
    }

    public function test_sin_migracion_un_grupo_usa_su_coincidencia_y_varios_se_rechazan(): void
    {
        $this->catalog();
        $c = $this->collection();
        $admin = $this->adminUser();
        $url = route('admin.collections.live-editor.preview-count', $c->id);
        Collection::setSchemaSupport(false, false);

        $this->actingAs($admin)->postJson($url, ['match_type' => 'all', 'groups' => [['match' => 'any', 'rules' => [
            ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler eléctrico'],
            ['field' => 'tag', 'operator' => 'equals', 'value' => 'Bosch'],
        ]]]])->assertOk()->assertJson(['count' => 2]);

        $this->actingAs($admin)->postJson($url, ['groups' => $this->rinnaiGroups()])
            ->assertStatus(422)->assertJsonValidationErrors('groups');
    }

    public function test_valida_y_requiere_sesion(): void
    {
        $p = $this->catalog();
        $c = $this->collection();
        $url = route('admin.collections.live-editor.preview-count', $c->id);

        $this->postJson($url, ['groups' => []])->assertStatus(401);

        $this->actingAs($this->adminUser())->postJson($url, [
            'groups' => [['match' => 'todas', 'rules' => []]],
            'include_ids' => [$p['bosch']->id], 'exclude_ids' => [$p['bosch']->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['groups.0.match']);
    }
}

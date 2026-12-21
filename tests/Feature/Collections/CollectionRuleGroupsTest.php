<?php

namespace Tests\Feature\Collections;

use App\Models\Collection;
use App\Models\CollectionRule;
use App\Models\CollectionRuleGroup;
use App\Models\Products;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Colecciones automáticas: grupos de condiciones (match_type combina grupos, cada grupo su `match`)
 * y excepciones manuales (incluir/excluir). Resultado = (reglas ∪ incluidos) − excluidos, con
 * is_active + publish_on_website.
 */
class CollectionRuleGroupsTest extends TestCase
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

    private function auto(string $match = 'all', ?string $slug = null): Collection
    {
        return Collection::create([
            'name' => 'Col ' . ($slug ?? uniqid()), 'slug' => $slug ?? 'col-' . uniqid(),
            'type' => 'automatic', 'match_type' => $match, 'is_active' => true,
        ]);
    }

    private function rule(Collection $c, string $field, string $value, string $op = 'equals', ?int $groupId = null): void
    {
        $attrs = ['collection_id' => $c->id, 'field' => $field, 'operator' => $op, 'value' => $value];
        if ($groupId) {
            $attrs['group_id'] = $groupId;
        }
        CollectionRule::create($attrs);
    }

    /** @return int[] */
    private function ids(Collection $c): array
    {
        $ids = Collection::find($c->id)->productsQuery()->pluck('products.id')->map(fn ($i) => (int) $i)->all();
        sort($ids);

        return $ids;
    }

    /** @param Products[] $products @return int[] */
    private function idsOf(array $products): array
    {
        $ids = array_map(fn ($p) => (int) $p->id, $products);
        sort($ids);

        return $ids;
    }

    /** productsQuery() tal como estaba antes de los grupos (copia literal), para comparar. */
    private function legacyQuery(Collection $c)
    {
        $query = Products::query()
            ->where('is_active', true)
            ->where('publish_on_website', true)
            ->with(['images' => fn ($q) => $q->orderBy('sort_order')]);

        $rules = $c->rules;
        $apply = function ($query, CollectionRule $rule) {
            match ($rule->field) {
                'tag' => $query->whereJsonContains('tags', $rule->value),
                'category_id' => $query->inCategories([(int) $rule->value]),
                'brand_id' => $query->where('brand_id', (int) $rule->value),
                'price' => match ($rule->operator) {
                    'greater_than' => $query->where('price', '>', (float) $rule->value),
                    'less_than' => $query->where('price', '<', (float) $rule->value),
                    default => $query->where('price', '=', (float) $rule->value),
                },
                default => null,
            };
        };

        if ($rules->isNotEmpty()) {
            if ($c->match_type === 'any') {
                $query->where(function ($q) use ($rules, $apply) {
                    foreach ($rules as $rule) {
                        $q->orWhere(fn ($q2) => $apply($q2, $rule));
                    }
                });
            } else {
                foreach ($rules as $rule) {
                    $query->where(fn ($q) => $apply($q, $rule));
                }
            }
        }

        return $query;
    }

    /**
     * Catálogo del caso real: calentadores Rinnai de paso, eléctricos EPI/EPT y de depósito, más los
     * que se colaban al quitar la 2a condición (arrocera, combos solares, híbridos MD, RER).
     */
    private function rinnaiCatalog(): array
    {
        $cat = $this->makeCategory('Calentadores');
        $mk = fn (string $name, array $tags, array $over = []) => $this->makeProduct($cat, array_merge(['name' => $name, 'tags' => $tags], $over));

        return [
            'paso'     => [$mk('Rinnai RSB', ['Rinnai', 'Boiler de paso']), $mk('Rinnai V53', ['Rinnai', 'Boiler de paso'])],
            'electric' => [$mk('Rinnai EPI-1', ['Rinnai', 'Boiler eléctrico']), $mk('Rinnai EPT-2', ['Rinnai', 'Boiler eléctrico'])],
            'deposito' => [$mk('Rinnai Depósito 40', ['Rinnai', 'Depósito'])],
            'ruido'    => [
                $mk('Arrocera Rinnai', ['Rinnai']),
                $mk('Combo solar Rinnai', ['Rinnai', 'Solar']),
                $mk('Híbrido MD Rinnai', ['Rinnai', 'Híbrido']),
                $mk('RER Rinnai', ['Rinnai', 'RER']),
            ],
            'otra'     => [$mk('Bosch de paso', ['Bosch', 'Boiler de paso'])],
            'oculto'   => [$mk('Rinnai paso oculto', ['Rinnai', 'Boiler de paso'], ['publish_on_website' => false])],
        ];
    }

    // ── Compatibilidad ────────────────────────────────────────────────────

    public function test_colecciones_sin_grupos_devuelven_exactamente_lo_mismo_que_antes(): void
    {
        $catA = $this->makeCategory('A');
        $catB = $this->makeCategory('B');
        $brand = $this->makeBrand('Rinnai');
        $products = [
            $this->makeProduct($catA, ['tags' => ['Rinnai', 'Boiler de paso'], 'price' => 5000, 'brand_id' => $brand->id]),
            $this->makeProduct($catA, ['tags' => ['Rinnai'], 'price' => 1500]),
            $this->makeProduct($catB, ['tags' => ['Bosch', 'Boiler de paso'], 'price' => 8000, 'brand_id' => $brand->id]),
            $this->makeProduct($catB, ['tags' => ['Rinnai'], 'price' => 300, 'is_active' => false]),
            $this->makeProduct($catB, ['tags' => [], 'price' => 12000]),
        ];

        $cases = [
            ['all', [['tag', 'Rinnai'], ['tag', 'Boiler de paso']]],
            ['any', [['tag', 'Rinnai'], ['tag', 'Boiler de paso']]],
            ['all', [['category_id', (string) $catB->id], ['price', '1000', 'greater_than']]],
            ['any', [['brand_id', (string) $brand->id], ['price', '2000', 'less_than']]],
            ['all', [['price', '1500']]],
            ['any', []],
            ['all', []],
        ];

        foreach ($cases as $i => [$match, $rules]) {
            $c = $this->auto($match, "compat-$i");
            foreach ($rules as $r) {
                $this->rule($c, $r[0], $r[1], $r[2] ?? 'equals');
            }
            $fresh = Collection::with('rules')->find($c->id);
            $legacy = $this->legacyQuery($fresh);

            $this->assertSame($legacy->toSql(), $fresh->productsQuery()->toSql(), "SQL distinto en el caso $i");
            $this->assertSame($legacy->getBindings(), $fresh->productsQuery()->getBindings(), "Bindings distintos en el caso $i");
            $legacyIds = $legacy->pluck('id')->map(fn ($x) => (int) $x)->sort()->values()->all();
            $this->assertSame($legacyIds, $this->ids($c), "Productos distintos en el caso $i");
        }

        $this->assertNotEmpty($products);
    }

    public function test_sin_la_migracion_las_reglas_planas_siguen_funcionando(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $this->rule($c, 'tag', 'Rinnai');
        $this->rule($c, 'tag', 'Boiler de paso');

        Collection::setSchemaSupport(false, false);

        $this->assertSame($this->idsOf($cat['paso']), $this->ids($c));
        $state = Collection::find($c->id)->editorConditionsState();
        $this->assertFalse($state['supports_groups']);
        $this->assertCount(1, $state['groups']);
        $this->assertSame([], $state['include']);
    }

    // ── Grupos ─────────────────────────────────────────────────────────────

    public function test_caso_rinnai_con_grupos_y_and_or(): void
    {
        $cat = $this->rinnaiCatalog();

        // Antes: Rinnai Y Boiler de paso → faltan los eléctricos.
        $flat = $this->auto('all', 'flat');
        $this->rule($flat, 'tag', 'Rinnai');
        $this->rule($flat, 'tag', 'Boiler de paso');
        $this->assertSame($this->idsOf($cat['paso']), $this->ids($flat));

        // Ahora: Rinnai Y (Boiler de paso O Boiler eléctrico O Depósito).
        $c = $this->auto('all', 'calentador-rinnai');
        $g1 = CollectionRuleGroup::create(['collection_id' => $c->id, 'match' => 'all', 'sort_order' => 0]);
        $g2 = CollectionRuleGroup::create(['collection_id' => $c->id, 'match' => 'any', 'sort_order' => 1]);
        $this->rule($c, 'tag', 'Rinnai', 'equals', $g1->id);
        $this->rule($c, 'tag', 'Boiler de paso', 'equals', $g2->id);
        $this->rule($c, 'tag', 'Boiler eléctrico', 'equals', $g2->id);
        $this->rule($c, 'tag', 'Depósito', 'equals', $g2->id);

        $expected = $this->idsOf(array_merge($cat['paso'], $cat['electric'], $cat['deposito']));
        $this->assertSame($expected, $this->ids($c));

        // match_type = any entre grupos: Rinnai O (paso O eléctrico O depósito) → entra el ruido y Bosch.
        $c->update(['match_type' => 'any']);
        $expectedAny = $this->idsOf(array_merge($cat['paso'], $cat['electric'], $cat['deposito'], $cat['ruido'], $cat['otra']));
        $this->assertSame($expectedAny, $this->ids($c));
    }

    public function test_reglas_sin_grupo_mas_grupos_forman_grupo_implicito(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $this->rule($c, 'tag', 'Rinnai'); // implícito
        $g = CollectionRuleGroup::create(['collection_id' => $c->id, 'match' => 'any']);
        $this->rule($c, 'tag', 'Boiler eléctrico', 'equals', $g->id);
        $this->rule($c, 'tag', 'Depósito', 'equals', $g->id);
        CollectionRuleGroup::create(['collection_id' => $c->id, 'match' => 'all']); // vacío: no cuenta

        $this->assertSame($this->idsOf(array_merge($cat['electric'], $cat['deposito'])), $this->ids($c));
    }

    public function test_api_guarda_grupos_y_devuelve_estado(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $admin = $this->adminUser();

        $res = $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [
                ['match' => 'all', 'rules' => [['field' => 'tag', 'operator' => 'equals', 'value' => 'Rinnai']]],
                ['match' => 'any', 'rules' => [
                    ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler de paso'],
                    ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler eléctrico'],
                    ['field' => 'tag', 'operator' => 'equals', 'value' => ''], // se omite
                ]],
                ['match' => 'any', 'rules' => []], // vacío: se omite
            ],
        ])->assertOk()->assertJsonPath('conditions.grouped', true);

        $this->assertCount(2, $res->json('conditions.groups'));
        $this->assertSame('any', $res->json('conditions.groups.1.match'));
        $this->assertCount(2, $res->json('conditions.groups.1.rules'));
        $this->assertSame(2, CollectionRuleGroup::where('collection_id', $c->id)->count());
        $this->assertSame(0, CollectionRule::where('collection_id', $c->id)->whereNull('group_id')->count());
        $this->assertSame($this->idsOf(array_merge($cat['paso'], $cat['electric'])), $this->ids($c));

        // El editor actual reenvía la misma lista plana (solo cambió coincidencia): los grupos se conservan.
        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'rules' => [
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler eléctrico'],
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Rinnai'],
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler de paso'],
            ],
        ])->assertOk()->assertJsonPath('conditions.grouped', true);
        $this->assertSame(2, CollectionRuleGroup::where('collection_id', $c->id)->count());

        // Lista plana distinta: reemplaza todo y vuelve al grupo implícito.
        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'rules' => [['field' => 'tag', 'operator' => 'equals', 'value' => 'Rinnai'], ['field' => 'tag', 'operator' => 'equals', 'value' => 'Depósito']],
        ])->assertOk()->assertJsonPath('conditions.grouped', false);
        $this->assertSame(0, CollectionRuleGroup::where('collection_id', $c->id)->count());
        $this->assertSame($this->idsOf($cat['deposito']), $this->ids($c));
    }

    public function test_un_grupo_sin_migracion_se_guarda_plano_y_varios_se_rechazan(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $admin = $this->adminUser();
        Collection::setSchemaSupport(false, false);

        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'any', 'rules' => [
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Boiler eléctrico'],
                ['field' => 'tag', 'operator' => 'equals', 'value' => 'Depósito'],
            ]]],
        ])->assertOk();
        $this->assertSame('any', $c->fresh()->match_type);
        $this->assertSame($this->idsOf(array_merge($cat['electric'], $cat['deposito'])), $this->ids($c));

        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [
                ['match' => 'all', 'rules' => [['field' => 'tag', 'value' => 'Rinnai']]],
                ['match' => 'any', 'rules' => [['field' => 'tag', 'value' => 'Depósito']]],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('groups');

        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all', 'include_ids' => [$cat['ruido'][0]->id],
        ])->assertStatus(422)->assertJsonValidationErrors('include_ids');
    }

    // ── Incluir / excluir ─────────────────────────────────────────────────

    public function test_incluir_y_excluir_productos_a_mano(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $admin = $this->adminUser();
        $hidden = $this->makeProduct(null, ['tags' => ['Otro'], 'is_active' => false]);

        $res = $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'all', 'rules' => [
                ['field' => 'tag', 'value' => 'Rinnai'], ['field' => 'tag', 'value' => 'Boiler de paso'],
            ]]],
            'include_ids' => [$cat['electric'][0]->id, $cat['electric'][1]->id, $cat['otra'][0]->id, $hidden->id],
            'exclude_ids' => [$cat['paso'][1]->id],
        ])->assertOk();

        $this->assertCount(4, $res->json('conditions.include'));
        $this->assertSame([$cat['paso'][1]->id], array_column($res->json('conditions.exclude'), 'id'));
        $this->assertFalse(collect($res->json('conditions.include'))->firstWhere('id', $hidden->id)['visible']);

        // (reglas ∪ incluidos) − excluidos; el inactivo incluido no sale.
        $expected = $this->idsOf([$cat['paso'][0], $cat['electric'][0], $cat['electric'][1], $cat['otra'][0]]);
        $this->assertSame($expected, $this->ids($c));
        $page = collect($this->get('/coleccion/' . $c->slug)->assertOk()->viewData('products')->items())->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame($expected, $page);

        // Sin llaves de excepciones: no se tocan.
        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'all', 'rules' => [['field' => 'tag', 'value' => 'Rinnai'], ['field' => 'tag', 'value' => 'Boiler de paso']]]],
        ])->assertOk();
        $this->assertSame($expected, $this->ids($c));

        // Endpoints individuales: mover un incluido a excluido y quitar una excepción.
        $this->actingAs($admin)->postJson(route('admin.collections.overrides.store', $c->id), [
            'product_id' => $cat['otra'][0]->id, 'mode' => 'exclude',
        ])->assertOk();
        $this->actingAs($admin)->deleteJson(route('admin.collections.overrides.destroy', [$c->id, $cat['paso'][1]->id]))->assertOk();
        $this->assertSame($this->idsOf([$cat['paso'][0], $cat['paso'][1], $cat['electric'][0], $cat['electric'][1]]), $this->ids($c));

        // Vaciar incluidos con lista vacía.
        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.settings', $c->id), [
            'type' => 'automatic', 'match_type' => 'all', 'include_ids' => [],
            'groups' => [['match' => 'all', 'rules' => [['field' => 'tag', 'value' => 'Rinnai'], ['field' => 'tag', 'value' => 'Boiler de paso']]]],
        ])->assertOk();
        $this->assertSame($this->idsOf($cat['paso']), $this->ids($c));
    }

    public function test_excepciones_no_aplican_a_manuales_ni_cambian_automatica_sin_reglas(): void
    {
        $cat = $this->rinnaiCatalog();
        $admin = $this->adminUser();

        $manual = Collection::create(['name' => 'Manual', 'slug' => 'manual', 'type' => 'manual', 'is_active' => true]);
        $this->actingAs($admin)->postJson(route('admin.collections.overrides.store', $manual->id), [
            'product_id' => $cat['paso'][0]->id, 'mode' => 'include',
        ])->assertStatus(422);

        // Automática sin reglas = todo el catálogo visible (como antes); el excluido sale.
        $c = $this->auto('all');
        $all = Products::where('is_active', true)->where('publish_on_website', true)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame($all, $this->ids($c));
        $c->setOverride($cat['ruido'][0]->id, 'exclude');
        $this->assertSame(array_values(array_diff($all, [$cat['ruido'][0]->id])), $this->ids($c));
    }

    // ── Validación ────────────────────────────────────────────────────────

    public function test_validacion_de_grupos_y_excepciones(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $admin = $this->adminUser();
        $url = route('admin.collections.live-editor.settings', $c->id);

        $this->actingAs($admin)->putJson($url, [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'some', 'rules' => [['field' => 'color', 'value' => 'x']]]],
        ])->assertStatus(422)->assertJsonValidationErrors(['groups.0.match', 'groups.0.rules.0.field']);

        $this->actingAs($admin)->putJson($url, [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'all', 'rules' => [['field' => 'price', 'operator' => 'greater_than', 'value' => 'mucho']]]],
        ])->assertStatus(422)->assertJsonValidationErrors('groups.0.rules.0.value');

        // Precio numérico en JSON se acepta.
        $this->actingAs($admin)->putJson($url, [
            'type' => 'automatic', 'match_type' => 'all',
            'groups' => [['match' => 'all', 'rules' => [['field' => 'price', 'operator' => 'greater_than', 'value' => 50]]]],
        ])->assertOk();

        $p = $cat['paso'][0]->id;
        $this->actingAs($admin)->putJson($url, [
            'type' => 'automatic', 'match_type' => 'all', 'include_ids' => [$p], 'exclude_ids' => [$p],
        ])->assertStatus(422)->assertJsonValidationErrors('exclude_ids');

        $this->actingAs($admin)->putJson($url, [
            'type' => 'automatic', 'match_type' => 'all', 'include_ids' => [999999, 'abc'],
        ])->assertStatus(422)->assertJsonValidationErrors(['include_ids.0', 'include_ids.1']);

        $this->actingAs($admin)->postJson(route('admin.collections.overrides.store', $c->id), [
            'product_id' => $p, 'mode' => 'maybe',
        ])->assertStatus(422)->assertJsonValidationErrors('mode');

        $this->assertSame(0, $c->productOverrides()->count());
    }

    public function test_editor_en_vivo_expone_condiciones_en_collection_state(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $c->replaceRuleGroups([
            ['match' => 'all', 'rules' => [['field' => 'tag', 'value' => 'Rinnai']]],
            ['match' => 'any', 'rules' => [['field' => 'tag', 'value' => 'Boiler de paso'], ['field' => 'tag', 'value' => 'Depósito']]],
        ]);
        $c->setOverride($cat['electric'][0]->id, 'include');

        $html = $this->actingAs($this->adminUser())->get(route('admin.collections.live-editor', $c->id))->assertOk()->getContent();

        // window.__LIVE_EDITOR__ = JSON.parse('...') con comillas como \u0022.
        $this->assertSame(1, preg_match("/__LIVE_EDITOR__ = JSON\\.parse\\('(.*)'\\);/", $html, $m));
        $data = json_decode(json_decode('"' . $m[1] . '"'), true);
        $conditions = $data['collectionState']['conditions'];

        $this->assertTrue($conditions['grouped']);
        $this->assertSame(['all', 'any'], array_column($conditions['groups'], 'match'));
        $this->assertSame([$cat['electric'][0]->id], array_column($conditions['include'], 'id'));
        $this->assertSame([], $conditions['exclude']);
    }

    public function test_ficha_de_producto_y_api_cuentan_incluidos(): void
    {
        $cat = $this->rinnaiCatalog();
        $c = $this->auto('all');
        $c->replaceRuleGroups([['match' => 'all', 'rules' => [['field' => 'tag', 'value' => 'Boiler de paso']]]]);
        $c->setOverride($cat['electric'][0]->id, 'include');
        $c->setOverride($cat['otra'][0]->id, 'exclude');

        $fresh = Collection::find($c->id);
        $this->assertTrue($fresh->containsProduct($cat['electric'][0]->id));
        $this->assertFalse($fresh->containsProduct($cat['otra'][0]->id));
        $this->assertTrue($fresh->containsProduct($cat['paso'][0]->id));
        $this->assertSame(3, $fresh->productsQuery()->count()); // 2 de paso + 1 incluido (Bosch excluido, oculto fuera)
    }
}

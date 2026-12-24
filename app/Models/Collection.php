<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Collection extends Model
{
    use LogsActivity;

    protected static function logEntityType(): string
    {
        return 'collection';
    }

    protected $fillable = [
        'name', 'slug', 'description', 'type', 'match_type',
        'image_url', 'image_alt', 'sort_order', 'is_active', 'show_products',
        'seo_title', 'seo_description', 'og_image_url', 'og_image_alt', 'faqs',
    ];

    protected $casts = [
        'is_active'     => 'boolean',
        'show_products' => 'boolean',
        'faqs'          => 'array',
    ];

    /**
     * «Redirigir la URL anterior (301)» del editor: propiedad pública, no columna.
     * null = no se especificó → se redirige (igual que en productos).
     */
    public ?bool $redirectOldSlug = null;

    /**
     * Si el slug de una colección YA existente cambia, la URL vieja
     * /coleccion/{viejo} queda con un 301 a la nueva (Redirect::record colapsa
     * cadenas). Se omite solo si el editor desmarcó la casilla.
     */
    protected static function booted(): void
    {
        static::saved(function (Collection $collection) {
            if ($collection->wasRecentlyCreated || !$collection->wasChanged('slug')) {
                return;
            }
            $oldSlug = $collection->getOriginal('slug');
            if (!$oldSlug || $collection->redirectOldSlug === false) {
                return;
            }
            Redirect::record('/coleccion/' . $oldSlug, '/coleccion/' . $collection->slug);
        });
    }

    /** @var bool|null memo por petición de supportsShowProducts() */
    private static ?bool $hasShowProducts = null;

    /**
     * ¿Ya existe la columna show_products? Hostinger no corre migraciones solo: entre subir el código y
     * migrar, ni la tienda ni el admin deben romperse. Se cachea 10 min (igual que Brand::supportsSiteVisibility).
     */
    public static function supportsShowProducts(): bool
    {
        return self::$hasShowProducts ??= (bool) Cache::remember(
            'collections.has_show_products',
            600,
            fn () => Schema::hasColumn('collections', 'show_products')
        );
    }

    /** @var bool|null memo por petición de supportsRuleGroups() */
    private static ?bool $hasRuleGroups = null;

    /** @var bool|null memo por petición de supportsProductOverrides() */
    private static ?bool $hasProductOverrides = null;

    /**
     * ¿Ya corrieron las migraciones de grupos de condiciones (tabla + collection_rules.group_id)?
     * Mientras no, todo sigue con la lista plana de reglas. Mismo patrón que supportsShowProducts().
     */
    public static function supportsRuleGroups(): bool
    {
        return self::$hasRuleGroups ??= (bool) Cache::remember(
            'collections.has_rule_groups',
            600,
            fn () => Schema::hasTable('collection_rule_groups') && Schema::hasColumn('collection_rules', 'group_id')
        );
    }

    /** ¿Ya existe collection_product_overrides (incluir/excluir a mano)? */
    public static function supportsProductOverrides(): bool
    {
        return self::$hasProductOverrides ??= (bool) Cache::remember(
            'collections.has_product_overrides',
            600,
            fn () => Schema::hasTable('collection_product_overrides')
        );
    }

    /** Fija u olvida (null) los memos de esquema. Para pruebas del modo «migración pendiente». */
    public static function setSchemaSupport(?bool $ruleGroups, ?bool $productOverrides): void
    {
        self::$hasRuleGroups = $ruleGroups;
        self::$hasProductOverrides = $productOverrides;
    }

    /** ¿La página pública muestra contador y cuadrícula de productos? (true si la columna aún no existe) */
    public function showsProducts(): bool
    {
        return $this->show_products ?? true;
    }

    public function rules()
    {
        return $this->hasMany(CollectionRule::class);
    }

    /** Grupos de condiciones (solo si la migración ya corrió: supportsRuleGroups()). */
    public function ruleGroups()
    {
        return $this->hasMany(CollectionRuleGroup::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Excepciones manuales de una automática (supportsProductOverrides()). */
    public function productOverrides()
    {
        return $this->hasMany(CollectionProductOverride::class);
    }

    /** @return int[] productos agregados a mano a una automática */
    public function includedProductIds(): array
    {
        return $this->overrideIds('include');
    }

    /** @return int[] productos quitados a mano de una automática */
    public function excludedProductIds(): array
    {
        return $this->overrideIds('exclude');
    }

    /** @return int[] */
    protected function overrideIds(string $mode): array
    {
        if ($this->type !== 'automatic' || !$this->exists || !static::supportsProductOverrides()) {
            return [];
        }

        return $this->productOverrides
            ->where('mode', $mode)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * ¿El producto está en esta colección? (ficha del producto). Una automática sin reglas trae todo el
     * catálogo: ahí solo cuentan los incluidos a mano (antes no contaba ninguna).
     */
    public function containsProduct(int $productId): bool
    {
        if ($this->type === 'manual') {
            return $this->manualProducts()->where('products.id', $productId)->exists();
        }

        if ($this->rules->isEmpty()) {
            return in_array($productId, $this->includedProductIds(), true);
        }

        return $this->productsQuery()->whereKey($productId)->exists();
    }

    /**
     * Reemplaza TODAS las reglas por grupos: [['match' => all|any, 'rules' => [[field, operator, value], ...]], ...].
     * Omite reglas sin campo o sin valor y los grupos que quedan vacíos.
     * Sin la migración de grupos solo se admite UN grupo: sus reglas se guardan planas y su `match` pasa a
     * match_type (mismo resultado). Devuelve false si no se pudo (varios grupos sin migración).
     */
    public function replaceRuleGroups(array $groups): bool
    {
        $clean = [];
        foreach (array_values($groups) as $group) {
            $rules = [];
            foreach (array_values((array) ($group['rules'] ?? [])) as $rule) {
                $field = $rule['field'] ?? null;
                $value = trim((string) ($rule['value'] ?? ''));
                if (empty($field) || $value === '') {
                    continue;
                }
                $rules[] = ['field' => $field, 'operator' => ($rule['operator'] ?? null) ?: 'equals', 'value' => $value];
            }
            if ($rules) {
                $clean[] = ['match' => ($group['match'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => $rules];
            }
        }

        if (!static::supportsRuleGroups()) {
            if (count($clean) > 1) {
                return false;
            }
            $this->rules()->delete();
            if ($clean) {
                $this->match_type = $clean[0]['match'];
                $this->save();
                foreach ($clean[0]['rules'] as $rule) {
                    $this->rules()->create($rule);
                }
            }
            $this->unsetRelation('rules');

            return true;
        }

        $this->rules()->delete();
        $this->ruleGroups()->delete();

        foreach ($clean as $i => $group) {
            $model = $this->ruleGroups()->create(['match' => $group['match'], 'sort_order' => $i]);
            foreach ($group['rules'] as $rule) {
                $this->rules()->create($rule + ['group_id' => $model->id]);
            }
        }

        $this->unsetRelation('rules');
        $this->unsetRelation('ruleGroups');

        return true;
    }

    /** ¿Tiene grupos guardados? (false sin la migración) */
    public function hasRuleGroups(): bool
    {
        return static::supportsRuleGroups() && $this->ruleGroups->isNotEmpty();
    }

    /** Borra los grupos guardados (la lista plana vuelve a ser el grupo implícito). */
    public function clearRuleGroups(): void
    {
        if (static::supportsRuleGroups()) {
            $this->ruleGroups()->delete();
            $this->unsetRelation('ruleGroups');
        }
    }

    /**
     * Reemplaza las excepciones de un modo. Un id que estaba en el otro modo pasa a este
     * (único collection_id + product_id).
     *
     * @param int[] $productIds
     */
    public function replaceOverrides(string $mode, array $productIds): void
    {
        if (!static::supportsProductOverrides() || !in_array($mode, CollectionProductOverride::MODES, true)) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        $this->productOverrides()->where('mode', $mode)->delete();
        if ($ids) {
            $this->productOverrides()->whereIn('product_id', $ids)->delete();
            foreach ($ids as $id) {
                $this->productOverrides()->create(['product_id' => $id, 'mode' => $mode]);
            }
        }

        $this->unsetRelation('productOverrides');
    }

    /** Agrega una excepción o la cambia de modo. */
    public function setOverride(int $productId, string $mode): void
    {
        $this->productOverrides()->updateOrCreate(['product_id' => $productId], ['mode' => $mode]);
        $this->unsetRelation('productOverrides');
    }

    public function removeOverride(int $productId): void
    {
        $this->productOverrides()->where('product_id', $productId)->delete();
        $this->unsetRelation('productOverrides');
    }

    /**
     * Condiciones y excepciones para el editor en vivo (collectionState) y la respuesta de «ajustes».
     * `groups` trae el grupo implícito (id null) si hay reglas sin grupo; `grouped` = hay grupos guardados.
     */
    public function editorConditionsState(): array
    {
        $ruleRow = fn (CollectionRule $r) => ['field' => $r->field, 'operator' => $r->operator, 'value' => $r->value];
        $implicitMatch = $this->match_type === 'any' ? 'any' : 'all';
        $rules = $this->rules->sortBy('id');
        $groups = [];
        $grouped = false;

        if (static::supportsRuleGroups()) {
            $ungrouped = $rules->whereNull('group_id');
            if ($ungrouped->isNotEmpty()) {
                $groups[] = ['id' => null, 'match' => $implicitMatch, 'rules' => $ungrouped->map($ruleRow)->values()->all()];
            }
            foreach ($this->ruleGroups as $group) {
                $grouped = true;
                $groups[] = [
                    'id'    => $group->id,
                    'match' => $group->match === 'any' ? 'any' : 'all',
                    'rules' => $rules->where('group_id', $group->id)->map($ruleRow)->values()->all(),
                ];
            }
        } elseif ($rules->isNotEmpty()) {
            $groups[] = ['id' => null, 'match' => $implicitMatch, 'rules' => $rules->map($ruleRow)->values()->all()];
        }

        $include = [];
        $exclude = [];
        if (static::supportsProductOverrides() && $this->exists) {
            $this->loadMissing('productOverrides.product:id,name,sku,cover_image_url,is_active,publish_on_website');
            foreach ($this->productOverrides->sortBy('id') as $o) {
                $p = $o->product;
                $row = [
                    'id'      => (int) $o->product_id,
                    'name'    => $p?->name,
                    'sku'     => $p?->sku,
                    'thumb'   => $p?->cover_image_url,
                    // false = no sale en la tienda aunque esté incluido (inactivo o sin publicar).
                    'visible' => (bool) ($p?->is_active && $p?->publish_on_website),
                ];
                if ($o->mode === 'exclude') {
                    $exclude[] = $row;
                } else {
                    $include[] = $row;
                }
            }
        }

        return [
            'match_type'         => $implicitMatch,
            'grouped'            => $grouped,
            'groups'             => $groups,
            'include'            => $include,
            'exclude'            => $exclude,
            'supports_groups'    => static::supportsRuleGroups(),
            'supports_overrides' => static::supportsProductOverrides(),
        ];
    }

    /** Bloques propios de la página pública (editor en vivo). */
    public function sections()
    {
        return $this->hasMany(CollectionSection::class)->orderBy('sort_order');
    }

    public function manualProducts()
    {
        return $this->belongsToMany(Products::class, 'collection_products', 'collection_id', 'product_id')
            ->withPivot('sort_order')
            ->orderBy('collection_products.sort_order');
    }

    /**
     * Builder (sin ejecutar) de los productos de la colección — selección
     * manual (orden del pivote) o reglas de una colección automática.
     * Siempre respeta is_active + publish_on_website (visibilidad pública).
     * Devolver el builder permite paginar en la página pública.
     *
     * Automática: (reglas ∪ incluidos) − excluidos. Las reglas se agrupan
     * (conditionGroups()): match_type combina los grupos y cada grupo combina
     * sus reglas con su propio `match`. Sin grupos guardados el SQL es el
     * mismo de siempre (un grupo implícito con el match_type de la colección).
     */
    /**
     * productsQuery() con el orden de la tienda: en las automáticas (sin orden
     * propio) los descontinuados van al final; la manual respeta el del admin.
     */
    public function shopQuery()
    {
        $query = $this->productsQuery();

        return $this->type === 'manual' ? $query : $query->discontinuedLast()->orderBy('products.id');
    }

    public function productsQuery()
    {
        if ($this->type === 'manual') {
            return $this->manualProducts()
                ->where('is_active', true)
                ->where('publish_on_website', true)
                ->with(['images' => fn ($q) => $q->orderBy('sort_order')]);
        }

        $query = Products::query()
            ->where('is_active', true)
            ->where('publish_on_website', true)
            ->with(['images' => fn ($q) => $q->orderBy('sort_order')]);

        $include = $this->includedProductIds();
        $exclude = $this->excludedProductIds();

        if ($include) {
            // Sin condiciones efectivas la automática ya trae todo el catálogo
            // visible (comportamiento previo): la unión no cambia nada.
            $probe = Products::query();
            $this->applyConditions($probe);
            if (!empty($probe->getQuery()->wheres)) {
                $query->where(function ($q) use ($include) {
                    $q->where(fn ($rules) => $this->applyConditions($rules))
                      ->orWhereIn('products.id', $include);
                });
            }
        } else {
            $this->applyConditions($query);
        }

        if ($exclude) {
            $query->whereNotIn('products.id', $exclude);
        }

        return $query;
    }

    /**
     * Grupos efectivos de condiciones: [['match' => all|any, 'rules' => Collection<CollectionRule>], ...].
     * Las reglas sin grupo (todas las previas a esta función, o todas si la migración no ha corrido)
     * forman un grupo implícito, primero, con el match_type de la colección. Grupos vacíos no cuentan.
     *
     * @return array<int, array{match: string, rules: \Illuminate\Support\Collection}>
     */
    public function conditionGroups(): array
    {
        $rules = $this->rules;
        $implicitMatch = $this->match_type === 'any' ? 'any' : 'all';

        if (!static::supportsRuleGroups()) {
            return $rules->isNotEmpty() ? [['match' => $implicitMatch, 'rules' => $rules->values()]] : [];
        }

        $groups = [];
        $ungrouped = $rules->whereNull('group_id')->values();
        if ($ungrouped->isNotEmpty()) {
            $groups[] = ['match' => $implicitMatch, 'rules' => $ungrouped];
        }

        foreach ($this->ruleGroups as $group) {
            $groupRules = $rules->where('group_id', $group->id)->values();
            if ($groupRules->isNotEmpty()) {
                $groups[] = ['match' => $group->match === 'any' ? 'any' : 'all', 'rules' => $groupRules];
            }
        }

        return $groups;
    }

    /** Aplica los grupos de condiciones al builder (sin visibilidad ni excepciones). */
    protected function applyConditions($query): void
    {
        $groups = $this->conditionGroups();

        if (count($groups) === 1) {
            static::applyGroup($query, $groups[0]['match'], $groups[0]['rules']);

            return;
        }

        if ($this->match_type === 'any') {
            $query->where(function ($q) use ($groups) {
                foreach ($groups as $group) {
                    $q->orWhere(fn ($q2) => static::applyGroup($q2, $group['match'], $group['rules']));
                }
            });
        } else {
            foreach ($groups as $group) {
                $query->where(fn ($q) => static::applyGroup($q, $group['match'], $group['rules']));
            }
        }
    }

    /** Mismo SQL que la lista plana original: any = OR de reglas anidado; all = un where por regla. */
    protected static function applyGroup($query, string $match, $rules): void
    {
        if ($match === 'any') {
            $query->where(function ($q) use ($rules) {
                foreach ($rules as $rule) {
                    $q->orWhere(fn ($q2) => static::applyRule($q2, $rule));
                }
            });
        } else {
            foreach ($rules as $rule) {
                $query->where(fn ($q) => static::applyRule($q, $rule));
            }
        }
    }

    /**
     * Colección ejecutada (con límite opcional) — la usan los carruseles
     * de secciones. La página pública usa shopQuery()->paginate().
     */
    public function resolveProducts(?int $limit = null)
    {
        $query = $this->shopQuery();

        return $limit ? $query->limit($limit)->get() : $query->get();
    }

    protected static function applyRule($query, CollectionRule $rule): void
    {
        match ($rule->field) {
            'tag' => $query->whereJsonContains('tags', $rule->value),
            // Principal o adicional (product_category_map), sin descendientes.
            'category_id' => $query->inCategories([(int) $rule->value]),
            'brand_id' => $query->where('brand_id', (int) $rule->value),
            'price' => match ($rule->operator) {
                'greater_than' => $query->where('price', '>', (float) $rule->value),
                'less_than' => $query->where('price', '<', (float) $rule->value),
                default => $query->where('price', '=', (float) $rule->value),
            },
            default => null,
        };
    }
}

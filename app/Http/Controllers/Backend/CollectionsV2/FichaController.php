<?php

namespace App\Http\Controllers\Backend\CollectionsV2;

use App\Http\Controllers\Backend\CategoriesV2\FichaController as CategoryFicha;
use App\Http\Controllers\Backend\CollectionController;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Products;
use App\Support\InternalLinks;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Colecciones v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-collections.dc.html: General, Condiciones (grupos:
 * Ecommerce-collections-grupos.dc.html), Productos, Bloques, SEO y FAQ e Historial. Guarda con los mismos métodos del
 * CollectionController que usa el editor en vivo: los datos generales nunca tocan las reglas, y las reglas o los productos
 * solo se mandan si se cambiaron en la ficha. «Ir a editor en vivo» al crear guarda la colección inactiva y abre su editor.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'name' => 'el nombre', 'slug' => 'el slug (URL)', 'description' => 'la descripción', 'type' => 'el tipo', 'match_type' => 'la coincidencia entre grupos',
        'image_url' => 'la imagen', 'image_alt' => 'el ALT de la imagen', 'sort_order' => 'el orden', 'is_active' => 'el estado', 'show_products' => 'el contenido de la página',
        'seo_title' => 'el título SEO', 'seo_description' => 'la descripción SEO', 'og_image_url' => 'la imagen para redes', 'og_image_alt' => 'el ALT de la imagen para redes', 'faqs' => 'las preguntas frecuentes',
    ];

    private const PRODUCTS_SHOWN = 100;

    public function create(Request $request)
    {
        $c = new Collection(['is_active' => true, 'type' => 'manual', 'show_products' => true]);
        $src = $request->filled('copy') ? Collection::find($request->copy) : null;
        if ($src) {
            $c->fill($src->only(['description', 'type', 'match_type', 'image_url', 'image_alt', 'show_products', 'seo_title', 'seo_description', 'og_image_url', 'og_image_alt', 'faqs']));
            $c->name = mb_substr($src->name, 0, 141) . ' (copia)';
            $c->slug = mb_substr($src->slug, 0, 174) . '-copia';
            $c->is_active = false;
        }
        $c->sort_order = 1 + (int) Collection::max('sort_order');

        return $this->render($c, 'crear', $src);
    }

    public function store(Request $request): JsonResponse
    {
        $this->check($request, null);
        $toEditor = $request->input('then') === 'editor';
        if ($toEditor) {
            $request->merge(['is_active' => false]);
        }
        $auto = $request->input('type') === 'automatic';
        if (! $auto) {
            $request->request->remove('groups');
            $request->merge(['match_type' => null]);
        }
        $id = DB::transaction(function () use ($request, $auto) {
            $id = app(CollectionController::class)->store($request)->getData(true)['collection']['id'];
            if (! $auto) {
                self::syncProducts(Collection::find($id), $request);
            }

            return $id;
        });

        return response()->json([
            'ok' => true, 'id' => $id,
            'message' => $toEditor ? 'Colección guardada como inactiva.' : 'Colección creada.',
            'redirect' => $toEditor ? route('admin.collections.live-editor', $id) : route('admin.collections-v2.show', $id),
        ]);
    }

    public function show(Collection $collection)
    {
        return $this->render($collection, 'ver');
    }

    public function edit(Collection $collection)
    {
        return $this->render($collection, 'editar');
    }

    public function update(Request $request, Collection $collection): JsonResponse
    {
        $this->check($request, $collection);
        $old = $collection->slug;
        $links = DB::transaction(function () use ($request, $collection) {
            $classic = app(CollectionController::class);
            $links = $classic->liveEditorGeneral($request, $collection)->getData(true)['internal_links'];
            $groups = $request->boolean('conditions_touched');
            if ($groups || $request->input('type') !== $collection->type) {
                if (! $groups) {
                    $request->request->remove('groups');
                    $request->request->remove('match_type');
                }
                $classic->liveEditorSettings($request, $collection);
            }
            if ($collection->type === 'manual') {
                self::syncProducts($collection, $request);
            }

            return $links;
        });
        $n = (int) ($links['links'] ?? 0);

        return response()->json([
            'ok' => true,
            'message' => 'Colección actualizada.' . ($old !== $collection->slug ? ' La URL anterior redirige a la nueva.' : ''),
            'redirect' => route('admin.collections-v2.show', ['collection' => $collection->id] + ($n ? ['enlaces' => $old] : [])),
        ]);
    }

    /** Productos en vivo de las condiciones que se están capturando (sin guardar): el mismo conteo del editor en vivo. */
    public function count(Request $request): JsonResponse
    {
        return app(CollectionController::class)->liveEditorPreviewCount($request, new Collection());
    }

    /**
     * Lista de productos de una manual (product_ids en el orden elegido), solo si se tocó en la ficha. Los que están en la
     * papelera no se ven en la ficha: se conservan.
     */
    private static function syncProducts(Collection $c, Request $request): void
    {
        if (! $request->boolean('products_touched')) {
            return;
        }
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('product_ids', []))));
        $ids = array_values(array_intersect($ids, Products::whereIn('id', $ids)->pluck('id')->all()));
        $now = $c->manualProducts()->pluck('products.id')->map(fn ($i) => (int) $i)->all();
        if ($gone = array_diff($now, $ids)) {
            $c->manualProducts()->detach($gone);
        }
        $c->manualProducts()->syncWithoutDetaching(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
    }

    private function check(Request $request, ?Collection $c): void
    {
        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);
        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:180', 'unique:collections,slug' . ($c ? ',' . $c->id : '')],
            'type' => ['required', 'in:manual,automatic'],
            'show_products' => ['nullable', 'in:0,1'],
            'match_type' => ['nullable', 'in:all,any'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65000'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'og_image_url' => ['nullable', 'string', 'max:255'],
            'og_image_alt' => ['nullable', 'required_with:og_image_url', 'string', 'max:255'],
            'product_ids' => ['nullable', 'array', 'max:2000'],
            'product_ids.*' => ['integer'],
            'faq_items.*.question' => ['nullable', 'string', 'max:300'],
            'faq_items.*.answer' => ['nullable', 'string', 'max:5000'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite máximo 150 caracteres.',
            'slug.required' => 'El slug es obligatorio.',
            'slug.max' => 'El slug admite máximo 180 caracteres.',
            'slug.unique' => 'Este slug ya lo usa otra colección.',
            'image_url.max' => 'La URL de la imagen admite máximo 255 caracteres.',
            'og_image_url.max' => 'La URL de la imagen para redes admite máximo 255 caracteres.',
            'og_image_alt.required_with' => 'Describe la imagen OG.',
            'sort_order.required' => 'El orden es obligatorio.',
            'sort_order.integer' => 'El orden es un número entero.',
            'sort_order.min' => 'El orden no puede ser negativo.',
            'seo_title.max' => 'El título SEO pasa de 160 caracteres.',
            'seo_description.max' => 'La descripción SEO pasa de 500 caracteres.',
            'faq_items.*.question.max' => 'Una pregunta admite máximo 300 caracteres.',
            'faq_items.*.answer.max' => 'Una respuesta admite máximo 5,000 caracteres.',
        ]);

        foreach ((array) $request->input('faq_items', []) as $f) {
            if ((trim((string) ($f['question'] ?? '')) === '') !== (trim((string) ($f['answer'] ?? '')) === '')) {
                throw ValidationException::withMessages(['faq_items' => 'Cada pregunta frecuente necesita su pregunta y su respuesta.']);
            }
        }

        if ($request->input('type') !== 'automatic') {
            return;
        }
        $request->merge(['match_type' => $request->input('match_type') ?: 'all']);
        $touched = ! $c || $request->boolean('conditions_touched');
        // Sin condiciones una automática mostraría todo el catálogo: se piden al crearla o al cambiarla de manual a automática.
        if (! $touched) {
            if ($c->type === 'manual' && $c->rules()->doesntExist()) {
                throw ValidationException::withMessages(['groups' => 'Agrega al menos una condición: sin condiciones entraría todo el catálogo.']);
            }

            return;
        }
        $names = ['tag' => 'Etiqueta', 'category_id' => 'Categoría', 'brand_id' => 'Marca', 'price' => 'Precio'];
        $total = 0;
        foreach (array_values((array) $request->input('groups', [])) as $g => $group) {
            foreach (array_values((array) ($group['rules'] ?? [])) as $i => $rule) {
                $total++;
                $field = (string) ($rule['field'] ?? '');
                $value = trim((string) ($rule['value'] ?? ''));
                $who = 'La condición ' . ($i + 1) . ' del grupo ' . ($g + 1) . ' (' . ($names[$field] ?? 'sin campo') . ')';
                if ($value === '') {
                    throw ValidationException::withMessages(['groups' => $who . ' no tiene valor.']);
                }
                if ($field === 'price' && ! is_numeric($value)) {
                    throw ValidationException::withMessages(['groups' => $who . ': el precio debe ser un número.']);
                }
            }
        }
        if (! $total) {
            throw ValidationException::withMessages(['groups' => 'Agrega al menos una condición: sin condiciones entraría todo el catálogo.']);
        }
    }

    private function render(Collection $c, string $mode, ?Collection $src = null)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.collections-v2.show', $c->id);
        $index = route('admin.collections-v2.index');
        $editor = $create ? null : route('admin.collections.live-editor', $c->id);
        $canEdit = Grid::can('collections', 'edit');
        $auto = $c->type !== 'manual';
        $shows = $c->showsProducts();
        $from = $create ? $src : $c; // de dónde salen condiciones y productos

        $cond = $from ? $from->editorConditionsState() : ['match_type' => 'all', 'groups' => [], 'include' => [], 'exclude' => [], 'supports_groups' => Collection::supportsRuleGroups()];
        $prodCount = $from ? ProductCount::for([$from])[$from->id] : 0;
        $manual = $from ? $from->manualProducts()->with('brand:id,name')->get()->map(fn ($p) => self::product($p)) : collect();
        $matching = $from && $auto ? $from->shopQuery()->without('images')->with('brand:id,name')->limit(self::PRODUCTS_SHOWN)->get()->map(fn ($p) => self::product($p)) : collect();
        $blocks = $create ? collect() : $c->sections->map(fn ($s) => [
            'type' => (CategoryFicha::BLOCKS + ['faq' => 'Preguntas frecuentes', 'pool_calculator' => 'Calculadora de alberca'])[$s->type] ?? $s->type,
            'title' => trim(strip_tags((string) $s->title)), 'on' => (bool) $s->is_active,
        ]);
        $rulesCount = array_sum(array_map(fn ($g) => count($g['rules']), $cond['groups']));

        $live = ['id' => $create ? 'live-create' : 'live-editor', 'label' => 'Ir a editor en vivo', 'icon' => 'layout', 'group' => 2, 'permission' => ['collections', 'edit'],
            'tooltip' => $create ? 'Guarda la colección como inactiva y abre su editor en vivo' : 'Abrir los bloques de /coleccion/' . $c->slug];
        if ($editor) {
            $live['href'] = $editor;
        }
        $actions = ! $ro ? [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            $live,
        ] : [
            ['id' => 'create', 'label' => 'Nueva colección', 'icon' => 'create', 'group' => 0, 'href' => route('admin.collections-v2.create'), 'permission' => ['collections', 'create'], 'tooltip' => 'Nueva colección'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['collections', 'edit'], 'tooltip' => 'Editar la colección'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.collections-v2.create', ['copy' => $c->id]), 'permission' => ['collections', 'create'], 'tooltip' => 'Nueva colección a partir de esta (queda inactiva)'],
            $live,
            ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $c->is_active, 'tooltip' => $c->is_active ? 'Abrir /coleccion/' . $c->slug : 'Está inactiva: su página no es pública'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['collections', 'delete'], 'tooltip' => 'Eliminar (los productos no se borran)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ];

        $history = $create ? [] : History::timeline('collection', $c->id, self::LABELS, 'la colección');
        $tabs = [
            ['key' => 'general', 'label' => 'General'],
            ['key' => 'condiciones', 'label' => 'Condiciones', 'count' => $rulesCount],
            ['key' => 'productos', 'label' => 'Productos', 'count' => $prodCount],
            ['key' => 'bloques', 'label' => 'Bloques', 'count' => $blocks->count()],
            ['key' => 'seo', 'label' => 'SEO y FAQ'],
        ];
        if ($ro) {
            // En Ver solo las pestañas que aplican; al crear o editar aparecen y se ocultan al cambiar tipo o contenido.
            $tabs = array_values(array_filter($tabs, fn ($t) => ($t['key'] !== 'condiciones' || $auto) && ($t['key'] !== 'productos' || $shows)));
        }
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        // Tras cambiar el slug: enlaces del sitio que siguen en la URL anterior (la ficha ofrece actualizarlos).
        $oldLinks = null;
        $old = (string) request()->query('enlaces', '');
        if ($ro && $canEdit && preg_match('/^[a-z0-9-]{1,180}$/', $old) && $old !== $c->slug && Collection::where('slug', $old)->doesntExist()) {
            $found = InternalLinks::find('/coleccion/' . $old);
            $oldLinks = $found['links'] ? ['n' => $found['links'], 'old' => $old, 'url' => route('admin.collections.internal-links.update', ['collection' => $c->id, 'old' => $old]), 'done' => $base] : null;
        }

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva colección' : 'Colección ' . $c->name,
            'crumb' => 'Colecciones',
            'indexUrl' => $index,
            'classic' => route('admin.collections.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'collections-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83zM2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17',
                'eyebrow' => 'COLECCIÓN ' . ($auto ? 'AUTOMÁTICA' : 'MANUAL'),
                'name' => $c->name ?: 'Nueva colección',
                'status' => $c->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Slug', 'id' => $create ? '—' : $c->slug,
                'keys' => [['Contenido', $shows ? 'Con productos' : 'Solo texto'], ['Orden', (string) $c->sort_order], ['URL', '/coleccion/' . ($create ? '…' : $c->slug)]],
                'chips' => [['PRODUCTOS', (string) $prodCount], ['CONDICIONES', $auto ? (string) $rulesCount : '—'], ['BLOQUES', (string) $blocks->count()]],
            ],
            'panels' => 'admin.collections-v2.panels',
            'data' => [
                'c' => $c, 'ro' => $ro, 'create' => $create, 'auto' => $auto, 'shows' => $shows, 'supportsShow' => Collection::supportsShowProducts(),
                'cond' => $cond, 'copyFrom' => $create ? $src : null, 'manual' => $manual, 'matching' => $matching, 'prodCount' => $prodCount, 'shown' => self::PRODUCTS_SHOWN,
                'blocks' => $blocks, 'editorUrl' => $canEdit ? $editor : null, 'canEdit' => $canEdit, 'history' => $history, 'host' => parse_url(url('/'), PHP_URL_HOST), 'oldLinks' => $oldLinks,
                'colData' => [
                    'groups' => array_map(fn ($g) => ['match' => $g['match'], 'rules' => $g['rules']], $cond['groups']),
                    'supportsGroups' => (bool) $cond['supports_groups'],
                    'include' => array_column($cond['include'], 'id'), 'exclude' => array_column($cond['exclude'], 'id'),
                    'categories' => self::options(Category::orderBy('name')->get(['id', 'name', 'is_active']), $cond, 'category_id'),
                    'brands' => self::options(Brand::orderBy('name')->get(['id', 'name', 'is_active']), $cond, 'brand_id'),
                    'products' => $manual->values()->all(),
                    'countUrl' => route('admin.collections-v2.count'), 'searchUrl' => route('admin.collections.products.search'), 'tagsUrl' => route('admin.collections.tags.f4'),
                ],
            ],
            'config' => [
                'mode' => $mode, 'id' => $c->id, 'label' => $c->name ?: 'Nueva colección',
                'noun' => ['one' => 'colección', 'many' => 'colecciones'],
                'saveUrl' => $create ? route('admin.collections-v2.store') : route('admin.collections-v2.update', $c->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.collections-v2.dependencies'), 'destroy' => route('admin.collections-v2.destroy'),
                'testTrackUrl' => $create ? null : url('/coleccion/' . $c->slug),
                'tabLabels' => ['general' => 'General', 'condiciones' => 'Condiciones', 'seo' => 'SEO y FAQ'],
                'urlBase' => 'coleccion', 'seoMax' => [160, 500],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Opciones activas, más las inactivas que alguna condición ya usa. */
    private static function options($all, array $cond, string $field): array
    {
        $used = collect($cond['groups'])->flatMap(fn ($g) => $g['rules'])->where('field', $field)->pluck('value')->map(fn ($v) => (int) $v)->all();

        return $all->filter(fn ($o) => $o->is_active || in_array($o->id, $used, true))
            ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name . ($o->is_active ? '' : ' (inactiva)')])->values()->all();
    }

    private static function product(Products $p): array
    {
        return [
            'id' => $p->id, 'sku' => $p->sku ?: '—', 'name' => $p->name, 'brand' => $p->brand?->name ?? '—',
            'price' => Grid::money($p->price) . ($p->currency === 'USD' ? ' USD' : ''),
            'st' => ! $p->is_active ? ['Inactivo', 'neu'] : ($p->publish_on_website ? ['Activo', 'ok'] : ['No publicado', 'warn']),
            'url' => route('admin.products-v2.show', $p->id),
        ];
    }

    /** Texto de una condición para Ver. */
    public static function ruleText(array $r, array $data): string
    {
        $name = fn (array $list) => collect($list)->firstWhere('id', (int) $r['value'])['name'] ?? '#' . $r['value'];

        return match ($r['field']) {
            'category_id' => 'Categoría · es igual a · ' . $name($data['categories']),
            'brand_id' => 'Marca · es igual a · ' . $name($data['brands']),
            'price' => 'Precio · ' . (['greater_than' => 'mayor que', 'less_than' => 'menor que'][$r['operator']] ?? 'es igual a') . ' · ' . Grid::money($r['value']),
            default => 'Etiqueta · es igual a · ' . $r['value'],
        };
    }
}

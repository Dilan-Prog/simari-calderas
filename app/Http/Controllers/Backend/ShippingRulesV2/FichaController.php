<?php

namespace App\Http\Controllers\Backend\ShippingRulesV2;

use App\Http\Controllers\Backend\CategoriesV2\CategoryTree;
use App\Http\Controllers\Backend\ShippingRuleController;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Products;
use App\Models\ShippingRule;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de Envío v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-shipping-rules.dc.html: General e Historial,
 * sobre la ficha compartida de Logística v2. Guarda con ShippingRuleController (pantalla clásica), así las dos
 * pantallas y la app comparten las mismas reglas; aquí solo se revisa antes para dar el mensaje en su campo.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'brand_id' => 'la marca', 'category_id' => 'la categoría', 'shipping_cost' => 'el costo de envío',
        'free_shipping_threshold' => 'el umbral de envío gratis', 'quote_separately' => '«Envío se cotiza aparte»', 'is_active' => 'el estado',
    ];

    /** Tope de las columnas decimal(10,2). */
    private const MAX = 99999999.99;

    public function create(Request $request)
    {
        $r = new ShippingRule(['is_active' => true, 'quote_separately' => false]);
        $scope = 'brand';
        if ($request->filled('copy') && ($src = ShippingRule::find((int) $request->query('copy')))) {
            $r->fill($src->only(['shipping_cost', 'free_shipping_threshold', 'quote_separately']));
            $r->is_active = false;
            $scope = $src->brand_id ? 'brand' : 'category';
        }

        return $this->render($r, 'crear', $scope);
    }

    public function store(Request $request): JsonResponse
    {
        $this->check($request, null);
        $id = app(ShippingRuleController::class)->store($request)->getData(true)['shippingRule']['id'];

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Regla de envío creada.', 'redirect' => route('admin.shipping-rules-v2.show', $id)]);
    }

    public function show(ShippingRule $rule)
    {
        return $this->render($rule, 'ver', $rule->brand_id ? 'brand' : 'category');
    }

    public function edit(ShippingRule $rule)
    {
        return $this->render($rule, 'editar', $rule->brand_id ? 'brand' : 'category');
    }

    public function update(Request $request, ShippingRule $rule): JsonResponse
    {
        $this->check($request, $rule);
        app(ShippingRuleController::class)->update($request, $rule->id);

        return response()->json(['ok' => true, 'message' => 'Regla de envío actualizada.', 'redirect' => route('admin.shipping-rules-v2.show', $rule->id)]);
    }

    /** Validaciones del diseño con el mensaje en su campo; limpia «$» y las comas de miles de los montos. */
    private function check(Request $request, ?ShippingRule $current): void
    {
        $e = [];
        $scope = $request->input('scope_type');
        if (! in_array($scope, ['brand', 'category'], true)) {
            $e['scope_type'] = 'Elige si la regla aplica a una marca o a una categoría.';
        } else {
            [$field, $model, $pick, $this_] = $scope === 'brand'
                ? ['brand_id', Brand::class, 'Selecciona una marca.', 'Esta marca']
                : ['category_id', Category::class, 'Selecciona una categoría.', 'Esta categoría'];
            $id = $request->input($field);
            if (! is_scalar($id) || ! ctype_digit((string) $id) || ! $model::whereKey((int) $id)->exists()) {
                $e[$field] = $pick;
            } elseif (ShippingRule::where($field, (int) $id)->when($current, fn ($q) => $q->where('id', '!=', $current->id))->exists()) {
                $e[$field] = $this_ . ' ya tiene una regla de envío configurada.';
            }
        }
        foreach (['shipping_cost' => 'El costo de envío', 'free_shipping_threshold' => 'El umbral de envío gratis'] as $k => $label) {
            $raw = $request->input($k);
            $v = is_scalar($raw) ? trim(ltrim(trim((string) $raw), '$')) : ($raw === null ? '' : 'x');
            if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) {
                $v = str_replace(',', '', $v);
            }
            $request->merge([$k => $v === '' ? null : $v]);
            if ($v === '') {
                continue;
            }
            if (! preg_match('/^\d*\.?\d+$|^\d+\.$/', $v)) {
                $e[$k] = $label . ' debe ser un número mayor o igual a 0.';
            } elseif ((float) $v > self::MAX) {
                $e[$k] = $label . ' es demasiado grande (máximo ' . Grid::money(self::MAX) . ').';
            }
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }
    }

    /** Opciones como en la pantalla clásica: solo activas (más la actual), señalando las que ya tienen regla. Las categorías van con su ruta: la regla solo cubre esa categoría exacta. */
    private function options(string $model, string $field, ?int $current, string $empty): array
    {
        $used = ShippingRule::whereNotNull($field)->pluck($field)->flip();
        $tree = $model === Category::class ? CategoryTree::all() : collect();
        $rows = $model::where(fn ($q) => $q->where('is_active', true)->when($current, fn ($w) => $w->orWhere('id', $current)))->get(['id', 'name', 'is_active'])
            ->each(fn ($x) => $x->name = $tree->get($x->id)->path ?? $x->name)
            ->sortBy(fn ($x) => Grid::norm($x->name));
        $out = ['' => $empty];
        foreach ($rows as $x) {
            $out[$x->id] = $x->name . ($x->id === $current ? ($x->is_active ? '' : ' (inactiva)') : ($used->has($x->id) ? ' · ya tiene regla' : ''));
        }

        return $out;
    }

    private function render(ShippingRule $r, string $mode, string $scope)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $brand = $scope === 'brand';
        $base = $create ? null : route('admin.shipping-rules-v2.show', $r->id);
        $index = route('admin.shipping-rules-v2.index');
        $target = $create ? '' : ListController::target($r);
        $prods = $create ? 0 : Products::where($brand ? 'brand_id' : 'category_id', $brand ? $r->brand_id : $r->category_id)->count();

        // «Vista previa»: la ficha pública de un producto que hoy toma la regla; ahí sale el aviso de envío de verdad.
        $sample = $ro && $r->is_active
            ? ListController::affected($r)->where('is_active', true)->where('publish_on_website', true)->orderBy('name')->first(['id', 'slug', 'name'])
            : null;

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva regla de envío', 'icon' => 'create', 'group' => 0, 'href' => route('admin.shipping-rules-v2.create'), 'permission' => ['shipping-rules', 'create'], 'tooltip' => 'Nueva regla de envío'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['shipping-rules', 'edit'], 'tooltip' => 'Editar la regla'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.shipping-rules-v2.create', ['copy' => $r->id]), 'permission' => ['shipping-rules', 'create'], 'tooltip' => 'Nueva regla con los mismos costos (queda inactiva y sin marca ni categoría)'],
                ['id' => 'test-track', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 2, 'enabled' => (bool) $sample,
                    'tooltip' => $sample ? 'Ver el aviso de envío en la tienda: ' . $sample->name : ($r->is_active ? 'Ningún producto publicado toma esta regla' : 'Está inactiva: la tienda no la aplica')],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['shipping-rules', 'delete'], 'tooltip' => 'Eliminar (pide confirmación)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $history = $create ? [] : History::timeline('shipping_rule', $r->id, self::LABELS, 'la regla');
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva regla de envío' : ListController::label($r),
            'crumb' => 'Reglas de Envío',
            'indexUrl' => $index,
            'classic' => route('admin.shipping-rules.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'shipping-rules-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => $brand ? '#ffedd5' : '#e8effd', 'tileColor' => $brand ? '#c2410c' : '#1d4ed8',
                'svg' => 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
                'eyebrow' => $create ? 'REGLA DE ENVÍO' : 'REGLA DE ENVÍO · ' . ($brand ? 'MARCA' : 'CATEGORÍA'),
                'name' => $target ?: 'Nueva regla de envío',
                'status' => $r->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Aplica a', 'id' => $create ? '—' : ($brand ? 'Marca' : 'Categoría'),
                'keys' => $create ? [] : [
                    ['Costo de envío', $r->quote_separately ? 'Se cotiza aparte' : ($r->shipping_cost !== null ? Grid::money($r->shipping_cost) : 'Sin cargo especial')],
                    ['Envío gratis desde', $r->free_shipping_threshold !== null ? Grid::money($r->free_shipping_threshold) : 'Sin umbral'],
                ],
                'chips' => [['PRODUCTOS', (string) $prods], ['COTIZA APARTE', $r->quote_separately ? 'Sí' : 'No']],
            ],
            'panels' => 'admin.shipping-rules-v2.panels',
            'data' => [
                'r' => $r, 'ro' => $ro, 'create' => $create, 'scope' => $scope, 'target' => $target, 'history' => $history,
                'brands' => $ro ? [] : $this->options(Brand::class, 'brand_id', $r->brand_id, 'Selecciona una marca...'),
                'categories' => $ro ? [] : $this->options(Category::class, 'category_id', $r->category_id, 'Selecciona una categoría...'),
            ],
            'config' => [
                'mode' => $mode, 'id' => $r->id, 'label' => $create ? 'Nueva regla de envío' : ListController::label($r),
                'noun' => ['one' => 'regla de envío', 'many' => 'reglas de envío'],
                'saveUrl' => $create ? route('admin.shipping-rules-v2.store') : route('admin.shipping-rules-v2.update', $r->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.shipping-rules-v2.dependencies'), 'destroy' => route('admin.shipping-rules-v2.destroy'),
                'testTrackUrl' => $sample ? route('product.show', $sample->slug) : null,
                'tabLabels' => ['general' => 'General'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}

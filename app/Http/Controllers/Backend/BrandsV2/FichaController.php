<?php

namespace App\Http\Controllers\Backend\BrandsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Products;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Marcas v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-brands.dc.html: General, Logotipo, Productos, SEO e
 * Historial, sobre la ficha compartida de Logística v2.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'name' => 'el nombre', 'slug' => 'el slug', 'description' => 'la descripción', 'redirect_url' => 'la URL de redirección', 'logo_url' => 'el logotipo',
        'logo_alt' => 'el ALT del logotipo', 'show_on_site' => '«Mostrar en el sitio»', 'is_active' => 'el estado', 'seo_title' => 'el título SEO', 'seo_description' => 'la descripción SEO',
    ];

    private const PRODUCTS_SHOWN = 100;

    public function create(Request $request)
    {
        $b = new Brand(['is_active' => true, 'show_on_site' => true]);
        if ($request->filled('copy') && ($src = Brand::find($request->copy))) {
            $b->fill($src->only(['description', 'redirect_url', 'logo_url', 'logo_alt', 'seo_title', 'seo_description']));
            $b->show_on_site = ListController::onSite($src);
            $b->name = mb_substr($src->name, 0, 112) . ' (copia)';
            $b->slug = mb_substr($src->slug, 0, 144) . '-copia';
            $b->is_active = false;
        }

        return $this->render($b, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $b = Brand::create($this->validated($request, null));

        return response()->json(['ok' => true, 'id' => $b->id, 'message' => 'Marca creada.', 'redirect' => route('admin.brands-v2.show', $b->id)]);
    }

    public function show(Brand $brand)
    {
        return $this->render($brand, 'ver');
    }

    public function edit(Brand $brand)
    {
        return $this->render($brand, 'editar');
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $brand->update($this->validated($request, $brand));

        return response()->json(['ok' => true, 'message' => 'Marca actualizada.', 'redirect' => route('admin.brands-v2.show', $brand->id)]);
    }

    private function validated(Request $request, ?Brand $b): array
    {
        // El slug se normaliza ANTES de validar: si no, dos textos distintos con el mismo slug tronarían en la base.
        $request->merge(['name' => trim((string) $request->input('name')), 'slug' => Str::slug((string) $request->input('slug'))]);
        foreach (['description', 'redirect_url', 'logo_url', 'logo_alt', 'seo_title', 'seo_description'] as $k) {
            $request->merge([$k => trim((string) $request->input($k)) ?: null]);
        }
        $site = Brand::supportsSiteVisibility() ? $request->boolean('show_on_site') : true;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($b?->id)],
            'slug' => ['required', 'string', 'max:150', Rule::unique('brands', 'slug')->ignore($b?->id)],
            'description' => ['nullable', 'string'],
            // Solo http(s) o ruta del sitio: nunca javascript: ni otros esquemas.
            'redirect_url' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/)#i'],
            'logo_url' => ['nullable', 'string', 'max:255'],
            'logo_alt' => [Rule::requiredIf($site && $request->filled('logo_url')), 'nullable', 'string', 'max:255'],
            'seo_title' => ['nullable', 'string', 'max:60'],
            'seo_description' => ['nullable', 'string', 'max:160'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite máximo 120 caracteres.',
            'name.unique' => 'Ya existe una marca con ese nombre.',
            'slug.required' => 'El slug es obligatorio.',
            'slug.max' => 'El slug admite máximo 150 caracteres.',
            'slug.unique' => 'El slug «' . $request->input('slug') . '» ya lo usa otra marca.',
            'redirect_url.regex' => 'La URL debe empezar con https:// o con /',
            'redirect_url.max' => 'La URL de redirección admite máximo 500 caracteres.',
            'logo_url.max' => 'La URL del logo admite máximo 255 caracteres.',
            'logo_alt.required' => 'Si la marca se muestra en el sitio, su logotipo necesita texto ALT.',
            'logo_alt.max' => 'El ALT admite máximo 255 caracteres.',
            'seo_title.max' => 'El título SEO tiene ' . mb_strlen((string) $request->seo_title) . ' caracteres; el máximo es 60.',
            'seo_description.max' => 'La descripción SEO tiene ' . mb_strlen((string) $request->seo_description) . ' caracteres; el máximo es 160.',
        ]);

        // El logo se muestra ya resuelto a URL; si no se tocó, se conserva el valor guardado tal cual.
        if ($b && $data['logo_url'] === $b->logo_url) {
            $data['logo_url'] = $b->getRawOriginal('logo_url');
        }
        if (! $data['logo_url']) {
            $data['logo_alt'] = null; // sin logotipo no hay ALT que conservar
        }
        $data['is_active'] = $request->boolean('is_active');
        if (Brand::supportsSiteVisibility()) {
            $data['show_on_site'] = $site;
        }

        return $data;
    }

    private function render(Brand $b, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.brands-v2.show', $b->id);
        $index = route('admin.brands-v2.index');
        $site = ListController::onSite($b);
        $public = $create ? null : ListController::publicUrl($b);
        $prodCount = $create ? 0 : $b->products()->count();

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva marca', 'icon' => 'create', 'group' => 0, 'href' => route('admin.brands-v2.create'), 'permission' => ['brands', 'create'], 'tooltip' => 'Nueva marca'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['brands', 'edit'], 'tooltip' => 'Editar la marca'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.brands-v2.create', ['copy' => $b->id]), 'permission' => ['brands', 'create'], 'tooltip' => 'Nueva marca a partir de esta (queda inactiva)'],
                ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $b->is_active, 'tooltip' => $b->is_active ? 'Abrir la página de la marca' : 'Está inactiva: no se ve en la tienda'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['brands', 'delete'], 'tooltip' => 'Eliminar (no si tiene productos)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $history = $create ? [] : History::timeline('brand', $b->id, self::LABELS, 'la marca');
        $tabs = [['key' => 'general', 'label' => 'General'], ['key' => 'logo', 'label' => 'Logotipo']];
        if (! $create) {
            $tabs[] = ['key' => 'productos', 'label' => 'Productos', 'count' => $prodCount];
        }
        $tabs[] = ['key' => 'seo', 'label' => 'SEO'];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva marca' : 'Marca ' . $b->name,
            'crumb' => 'Marcas',
            'indexUrl' => $index,
            'classic' => route('admin.brands.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'brands-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42zM7.5 7.5h.01',
                'eyebrow' => 'MARCA',
                'name' => $b->name ?: 'Nueva marca',
                'status' => $b->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Slug', 'id' => $b->slug ?: '—',
                'keys' => [['Sitio web', $site ? 'Se muestra' : 'Oculta'], ['Redirige a', $b->redirect_url ?: 'Catálogo filtrado por la marca']],
                'chips' => [['PRODUCTOS', (string) $prodCount], ['ALT', $b->logo_alt ? 'Listo' : 'Falta', $b->logo_alt ? '#15803d' : '#a16207']],
            ],
            'panels' => 'admin.brands-v2.panels',
            'data' => [
                'b' => $b, 'ro' => $ro, 'create' => $create, 'site' => $site, 'siteField' => Brand::supportsSiteVisibility(),
                'products' => $create ? collect() : $this->products($b), 'prodCount' => $prodCount, 'history' => $history,
                'host' => parse_url(url('/'), PHP_URL_HOST),
            ],
            'config' => [
                'mode' => $mode, 'id' => $b->id, 'label' => $b->name ?: 'Nueva marca',
                'noun' => ['one' => 'marca', 'many' => 'marcas'],
                'saveUrl' => $create ? route('admin.brands-v2.store') : route('admin.brands-v2.update', $b->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.brands-v2.dependencies'), 'destroy' => route('admin.brands-v2.destroy'),
                'testTrackUrl' => $public,
                'tabLabels' => ['general' => 'General', 'logo' => 'Logotipo', 'seo' => 'SEO'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Productos de la marca, los primeros cien. */
    private function products(Brand $b)
    {
        return Products::with('category:id,name')->where('brand_id', $b->id)->orderBy('name')->limit(self::PRODUCTS_SHOWN)
            ->get(['id', 'sku', 'name', 'category_id', 'price', 'currency', 'is_active', 'publish_on_website'])
            ->map(fn ($p) => [
                'sku' => $p->sku ?: '—', 'name' => $p->name, 'cat' => $p->category?->name ?? '—',
                'price' => Grid::money($p->price) . ($p->currency === 'USD' ? ' USD' : ''),
                'st' => ! $p->is_active ? ['Inactivo', 'neu'] : ($p->publish_on_website ? ['Activo', 'ok'] : ['No publicado', 'warn']),
                'url' => route('admin.products-v2.show', $p->id),
            ]);
    }
}

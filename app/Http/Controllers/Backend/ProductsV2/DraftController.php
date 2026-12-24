<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Backend\ProductController;
use App\Http\Controllers\Controller;
use App\Models\ProductDraft;
use App\Models\Products;
use App\Support\ActivityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Borrador como versión aparte (ficha v2, fase 6).
 *
 * «Guardar borrador» en Editar guarda lo capturado sin tocar lo publicado. «Publicar borrador» lo aplica
 * con ProductController::update (misma validación que la ficha, la vista clásica y la app) usando la
 * versión en la que se basó: si lo publicado cambió después, responde 409 y no pisa nada.
 */
class DraftController extends Controller
{
    /** Campos que se comparan en la tabla «Publicado / En borrador», con su pestaña. */
    public const FIELDS = [
        'name' => ['Nombre', 'informacion'], 'model' => ['Modelo', 'informacion'], 'sku' => ['SKU', 'informacion'],
        'slug' => ['Slug (URL)', 'informacion'], 'brand_id' => ['Marca', 'informacion'], 'category_id' => ['Categoría principal', 'informacion'],
        'material_type_id' => ['Tipo de material', 'informacion'], 'short_description' => ['Descripción corta', 'informacion'],
        'description' => ['Descripción completa', 'informacion'], 'availability' => ['Disponibilidad', 'informacion'],
        'warranty_text' => ['Garantía', 'precio'], 'price' => ['Precio de venta', 'precio'], 'cost' => ['Costo', 'precio'],
        'compare_price' => ['Precio de comparación', 'precio'], 'currency' => ['Moneda', 'precio'], 'price_includes_tax' => ['Precio incluye IVA', 'precio'],
        'stock' => ['Existencia', 'precio'], 'stock_unit' => ['Unidad de medida', 'precio'], 'reorder_point' => ['Punto de reorden', 'precio'],
        'lead_time_text' => ['Tiempo de entrega', 'precio'], 'shipping_cost' => ['Envío adicional', 'precio'],
        'free_shipping_threshold' => ['Envío gratis desde', 'precio'], 'weight' => ['Peso', 'precio'], 'height' => ['Alto', 'precio'],
        'width' => ['Ancho', 'precio'], 'length' => ['Largo', 'precio'],
        'is_active' => ['Activo', 'organizacion'], 'publish_on_website' => ['Sitio web', 'organizacion'],
        'show_in_merchant_center' => ['Merchant Center', 'organizacion'], 'is_recommended' => ['Recomendado', 'organizacion'],
        'seo_title' => ['Título SEO', 'organizacion'], 'seo_description' => ['Meta descripción', 'organizacion'],
        'seo_keywords' => ['Palabras clave', 'organizacion'], 'og_title' => ['Título OG', 'organizacion'],
        'og_description' => ['Descripción OG', 'organizacion'], 'canonical_url' => ['URL canónica', 'organizacion'],
    ];

    public function store(Request $request, string $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $data = $request->validate([
            'entries'         => 'required|array|max:2000',
            'entries.*'       => 'array|size:2',
            'entries.*.0'     => 'required|string|max:120',
            'entries.*.1'     => 'nullable|string|max:65000',
            'state'           => 'nullable|array',
            'base_updated_at' => 'nullable|string|max:40',
        ]);

        $draft = ProductDraft::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => auth()->id()],
            [
                'payload'         => ['entries' => array_values($data['entries']), 'state' => $data['state'] ?? null],
                'base_updated_at' => $this->parseDate($data['base_updated_at'] ?? null) ?? $product->updated_at,
            ]
        );

        return response()->json([
            'ok'      => true,
            'draft'   => $this->summary($draft->fresh('user'), $product),
            'message' => 'Borrador guardado a las ' . $draft->updated_at->format('H:i') . ' · lo publicado no cambió',
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $draft = ProductDraft::with('user')->where('product_id', $product->id)->where('user_id', auth()->id())->first();

        return response()->json(['draft' => $draft ? $this->summary($draft, $product) + ['state' => $draft->payload['state'] ?? null] : null]);
    }

    public function destroy(string $id): JsonResponse
    {
        ProductDraft::where('product_id', (int) $id)->where('user_id', auth()->id())->delete();

        return response()->json(['ok' => true, 'message' => 'Borrador descartado: queda lo publicado']);
    }

    public function publish(Request $request, string $id)
    {
        abort_unless(auth()->user()?->hasPermission('products', 'edit'), 403);
        $product = Products::findOrFail($id);
        $draft = ProductDraft::where('product_id', $product->id)->where('user_id', auth()->id())->first();
        if (!$draft) {
            return response()->json(['message' => 'No tienes un borrador de este producto.'], 404);
        }

        $input = $draft->requestInput();
        $input['_method'] = 'PUT';
        $input['expected_updated_at'] = optional($draft->base_updated_at)->toIso8601String();
        $input['additional_categories_present'] = $input['additional_categories_present'] ?? '1';

        $sub = Request::create(route('admin.products.update', $product->id), 'POST', $input, [], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        $sub->setUserResolver(fn () => auth()->user());
        if ($request->hasSession()) {
            $sub->setLaravelSession($request->session());
        }

        try {
            $response = ActivityContext::run('borrador', fn () => app()->call([app(ProductController::class), 'update'], [
                'request' => $sub, 'id' => (string) $product->id,
            ]));
        } catch (ValidationException $e) {
            return response()->json(['message' => 'El borrador tiene datos que no pasan la validación. Ábrelo en Editar, corrígelos y publica.', 'errors' => $e->errors()], 422);
        }

        $status = $response instanceof Response ? $response->getStatusCode() : 200;
        if ($status >= 400) {
            $body = method_exists($response, 'getData') ? (array) $response->getData(true) : [];
            if ($status === 409) {
                $body['message'] = 'Lo publicado cambió después de que guardaste el borrador' . (!empty($body['updated_by']) ? ' (' . $body['updated_by'] . ')' : '')
                    . '. Abre el borrador en Editar, revisa y publica de nuevo.';
            }

            return response()->json($body, $status);
        }

        $draft->delete();
        $fresh = $product->fresh();

        return response()->json([
            'ok'         => true,
            'message'    => 'Borrador publicado · ' . $fresh->sku . ' · ' . now()->format('H:i'),
            'updated_at' => optional($fresh->updated_at)->toIso8601String(),
            'redirect'   => route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'ver']),
        ]);
    }

    /** Resumen para la pestaña Borrador: quién, cuándo, si lo publicado cambió y la tabla de cambios. */
    public static function summary(ProductDraft $draft, Products $product): array
    {
        return [
            'id'           => $draft->id,
            'by'           => $draft->userName(),
            'at'           => $draft->updated_at->format('d/m/Y H:i'),
            'at_time'      => $draft->updated_at->format('H:i'),
            'at_iso'       => $draft->updated_at->toIso8601String(),
            'stale'        => $product->updated_at && $draft->base_updated_at
                && $product->updated_at->getTimestamp() > $draft->base_updated_at->getTimestamp(),
            'rows'         => self::diffRows($draft, $product),
        ];
    }

    /** @return array<int, array{field:string,label:string,tab:string,published:string,draft:string}> */
    public static function diffRows(ProductDraft $draft, Products $product): array
    {
        $input = $draft->requestInput();
        $rows = [];
        foreach (self::FIELDS as $field => [$label, $tab]) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $a = self::norm($product->getAttribute($field));
            $b = self::norm($input[$field]);
            if ($a === $b) {
                continue;
            }
            $rows[] = ['field' => $field, 'label' => $label, 'tab' => $tab, 'published' => self::display($field, $a), 'draft' => self::display($field, $b)];
        }

        // Especificaciones y preguntas frecuentes: se comparan como lista.
        $specsNow = collect(is_string($product->specifications) ? json_decode($product->specifications, true) : (array) $product->specifications)
            ->map(fn ($s) => trim(($s['key'] ?? '') . ': ' . ($s['value'] ?? '')))->filter()->implode(' · ');
        if (array_key_exists('spec_key', $input)) {
            $keys = (array) ($input['spec_key'] ?? []);
            $vals = (array) ($input['spec_value'] ?? []);
            $specsDraft = collect($keys)->map(fn ($k, $i) => trim($k . ': ' . ($vals[$i] ?? '')))->filter(fn ($s) => $s !== ':')->implode(' · ');
            if ($specsDraft !== $specsNow) {
                $rows[] = ['field' => 'specifications', 'label' => 'Especificaciones', 'tab' => 'especificaciones',
                    'published' => self::cut($specsNow ?: '—'), 'draft' => self::cut($specsDraft ?: '—')];
            }
        }

        return $rows;
    }

    private static function norm($v): string
    {
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_array($v)) {
            return json_encode($v);
        }
        $s = trim((string) $v);
        if (is_numeric($s)) {
            return rtrim(rtrim(number_format((float) $s, 4, '.', ''), '0'), '.');
        }

        return $s;
    }

    private static function display(string $field, string $v): string
    {
        if ($v === '') {
            return '—';
        }
        if (in_array($field, ['is_active', 'publish_on_website', 'show_in_merchant_center', 'is_recommended', 'price_includes_tax'], true)) {
            return $v === '1' ? 'Sí' : 'No';
        }
        if ($field === 'brand_id') {
            return \App\Models\Brand::whereKey((int) $v)->value('name') ?? $v;
        }
        if ($field === 'category_id') {
            return \App\Models\Category::whereKey((int) $v)->value('name') ?? $v;
        }
        if ($field === 'material_type_id' && \Illuminate\Support\Facades\Schema::hasTable('material_types')) {
            $t = \Illuminate\Support\Facades\DB::table('material_types')->where('id', (int) $v)->first(['code', 'name']);

            return $t ? $t->code . ' · ' . $t->name : $v;
        }
        if ($field === 'availability') {
            return ['draft' => 'Borrador', 'available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado', 'discontinued' => 'Descontinuado'][$v] ?? $v;
        }

        return self::cut(strip_tags($v));
    }

    private static function cut(string $s): string
    {
        return mb_strlen($s) > 90 ? mb_substr($s, 0, 90) . '…' : $s;
    }

    private function parseDate(?string $v): ?\Carbon\Carbon
    {
        if (!$v) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($v);
        } catch (\Throwable $e) {
            return null;
        }
    }
}

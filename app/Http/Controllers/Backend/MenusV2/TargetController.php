<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Menús v2 — ayuda F4 del destino de un elemento: categorías, colecciones, marcas, productos o páginas de servicio
 * activas (como los selectores de la pantalla clásica). Los productos se buscan en el servidor (?q=).
 */
class TargetController extends Controller
{
    private const MAX_PRODUCTS = 50;

    private const NOUNS = [
        'category' => ['categoría', 'categorías'], 'collection' => ['colección', 'colecciones'], 'brand' => ['marca', 'marcas'],
        'product' => ['producto', 'productos'], 'service_page' => ['página de servicio', 'páginas de servicio'],
    ];

    public function __invoke(Request $request, string $type): JsonResponse
    {
        abort_unless(isset(MenuCatalog::ENTITIES[$type]), 404);
        $product = $type === 'product';
        $tree = $type === 'category' ? MenuCatalog::categoryTree() : null;

        if ($product) {
            $q = Products::where('is_active', true);
            foreach (array_slice(preg_split('/\s+/', trim((string) $request->string('q'))) ?: [], 0, 6) as $w) {
                if ($w !== '') {
                    $like = '%' . addcslashes($w, '%_\\') . '%';
                    $q->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                }
            }
            $rows = $q->orderBy('name')->limit(self::MAX_PRODUCTS)->get(['id', 'name', 'sku', 'slug', 'is_active', 'publish_on_website']);
        } else {
            $rows = MenuCatalog::ENTITIES[$type]::where('is_active', true)->when($type === 'service_page', fn ($q) => $q->with('parent'))->orderBy('name')->get();
        }
        $rows = $rows->toBase()->map(fn ($m) => MenuCatalog::targetRow($type, $m, $tree));
        if (! $product) {
            $rows = $rows->sortBy(fn ($r) => \App\Support\LogisticsV2\Grid::norm($r['label']))->values();
        }

        $columns = [['key' => 'label', 'label' => 'Nombre'], ['key' => 'url', 'label' => 'URL', 'width' => '260px']];
        if ($product) {
            array_unshift($columns, ['key' => 'sku', 'label' => 'SKU', 'width' => '130px']);
            $columns[] = ['key' => 'live', 'label' => 'En la tienda', 'width' => '90px'];
        }
        $why = 'Se administra en su propia pantalla.';

        return response()->json([
            'columns' => $columns,
            'rows' => $rows,
            'serverSearch' => $product,
            'meta' => array_filter(['width' => $product ? '860px' : null]) + [
                'noun' => self::NOUNS[$type], 'server_search' => $product,
                'placeholder' => $product ? 'Buscar por nombre o SKU (se muestran hasta ' . self::MAX_PRODUCTS . ')…' : 'Buscar ' . self::NOUNS[$type][0] . '…',
                'locked' => ['new' => $why, 'edit' => $why, 'toggle' => $why],
            ],
        ]);
    }
}

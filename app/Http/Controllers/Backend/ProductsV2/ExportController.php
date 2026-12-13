<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Exports\ProductsV2\ProductsColumnsExport;
use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Services\Products\ProductExportColumns;
use App\Services\Products\ProductFilters;
use App\Support\SapUi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Panel «Exportar productos» de la vista SAP. La lista de columnas, el
 * permiso de Costo y la regla del archivo re-subible se deciden aquí (no se
 * confía en el navegador).
 */
class ExportController extends Controller
{
    /** Catálogo de columnas permitido para este usuario + conteos de alcance. */
    public function columns(Request $request): JsonResponse
    {
        $canSeeCosts = self::canSeeCosts();
        $columns = [];
        foreach (ProductExportColumns::all() as $id => $col) {
            $columns[] = [
                'id' => $id,
                'es' => $col['es'],
                'en' => $col['en'],
                'group' => $col['group'],
                'resubible' => !empty($col['resubible']),
                'sensitive' => !empty($col['sensitive']),
                'new' => !empty($col['new']),
                'key' => !empty($col['key']),
                'allowed' => $canSeeCosts || empty($col['sensitive']),
            ];
        }

        $filters = $this->filtersRequest($request);

        return response()->json([
            'groups' => ProductExportColumns::GROUPS,
            'columns' => $columns,
            'can_see_costs' => $canSeeCosts,
            'counts' => [
                'all' => Products::count(),
                'filtered' => $this->hasFilters($filters) ? $this->filteredQuery($filters)->count() : null,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'scope' => 'required|in:all,filtered,selected',
            'ids' => 'nullable',
            'filters' => 'nullable|string|max:4000',
            'format' => 'required|in:xlsx,csv,pdf',
            'resubible' => 'nullable|boolean',
            'columns' => 'required|array|min:1',
            'columns.*' => 'string|max:60',
            'filename' => 'nullable|string|max:120',
            'headings' => 'nullable|boolean',
            'lang' => 'nullable|in:es,en',
            'split_additional' => 'nullable|boolean',
        ], [
            'columns.required' => 'Elige al menos una columna.',
            'columns.min' => 'Elige al menos una columna.',
        ]);

        $canSeeCosts = self::canSeeCosts();
        if (!$canSeeCosts && in_array('costo', $data['columns'], true)) {
            return response()->json(['message' => 'Costo no se exporta: tu rol no tiene el permiso «Ver costos».'], 403);
        }

        $format = $data['format'];
        $resubible = $format !== 'pdf' && $request->boolean('resubible');
        $columns = ProductExportColumns::sanitize($data['columns'], $canSeeCosts, $resubible);
        if (!$columns) {
            return response()->json(['message' => 'Elige al menos una columna.'], 422);
        }
        $headings = $resubible ? true : $request->boolean('headings', true);
        $lang = $resubible ? 'es' : ($data['lang'] ?? 'es');
        $split = !$resubible && $request->boolean('split_additional');

        $filters = $this->filtersRequest($request);
        $ids = match ($data['scope']) {
            'selected' => $this->parseIds($data['ids'] ?? null),
            'filtered' => $this->filteredQuery($filters)->pluck('products.id')->all(),
            default => null,
        };
        if ($data['scope'] === 'selected' && !$ids) {
            return response()->json(['message' => 'No hay productos seleccionados.'], 422);
        }
        $sort = ProductFilters::sortKey($filters);

        $name = $this->filename($data['filename'] ?? '') . '.' . $format;

        if ($format === 'pdf') {
            $slots = $split ? $this->additionalSlots($ids) : 0;
            $export = new ProductsColumnsExport($columns, $ids, $headings, $lang, $split, max(1, $slots), $sort);
            $products = $export->query()->get();
            $rows = $products->map(fn ($p) => $export->map($p))->all();

            return Pdf::loadView('admin.products-v2.partials.export-pdf', [
                'headings' => $export->headings(),
                'rows' => $rows,
            ])->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait')->download($name);
        }

        $slots = $split ? max(1, $this->additionalSlots($ids)) : 3;
        $export = new ProductsColumnsExport($columns, $ids, $headings, $lang, $split, $slots, $sort);

        return Excel::download($export, $name, $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }

    // ── auxiliares ──────────────────────────────────────────────────

    public static function canSeeCosts(): bool
    {
        if (class_exists(SapUi::class)) {
            return SapUi::canSeeCosts();
        }
        $user = auth()->user();

        return $user && method_exists($user, 'hasPermission') && $user->hasPermission('products-costs', 'view');
    }

    /** Los filtros vienen como la query string del listado («Solo los filtrados»). */
    private function filtersRequest(Request $request): Request
    {
        parse_str((string) $request->input('filters', ''), $params);

        return Request::create('/', 'GET', is_array($params) ? $params : []);
    }

    private function hasFilters(Request $filters): bool
    {
        return collect($filters->except(['ids', 'format', 'page', 'per_page', 'view', 'sort', '_token', 'variant', 'layout']))
            ->filter(fn ($v) => is_array($v) ? count(array_filter($v, fn ($x) => $x !== null && $x !== '')) > 0 : ($v !== null && $v !== ''))
            ->isNotEmpty();
    }

    private function filteredQuery(Request $filters)
    {
        $query = Products::query()->select('products.id')->orderBy('products.id');
        ProductFilters::apply($query, $filters);

        return $query;
    }

    /** @return int[] */
    private function parseIds($raw): array
    {
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(array_map('intval', $list), fn ($id) => $id > 0)));
    }

    private function filename(string $name): string
    {
        $name = preg_replace('/\.(xlsx|csv|pdf)$/i', '', trim($name));
        $name = Str::slug($name, '_');

        return $name !== '' ? $name : 'productos_' . now()->format('Y-m-d');
    }

    /** Cuántas columnas «Adicional n» hacen falta (el máximo de categorías adicionales de un producto). */
    private function additionalSlots(?array $ids): int
    {
        if (!Schema::hasTable('product_category_product') && !method_exists(Products::class, 'additionalCategories')) {
            return 0;
        }
        $query = Products::query()->withCount('additionalCategories')
            ->when($ids !== null, fn ($q) => $q->whereIn('products.id', $ids));

        return (int) $query->get(['products.id'])->max('additional_categories_count');
    }
}

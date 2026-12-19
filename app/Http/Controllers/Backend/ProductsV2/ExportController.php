<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Exports\ProductsV2\ProductsColumnsExport;
use App\Http\Controllers\Controller;
use App\Models\ExportRun;
use App\Models\ExportTemplate;
use App\Models\Products;
use App\Services\Products\ProductExportColumns;
use App\Services\Products\ProductFilters;
use App\Support\SapUi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
            'template_id' => 'nullable|integer',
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

            $pdf = Pdf::loadView('admin.products-v2.partials.export-pdf', [
                'headings' => $export->headings(),
                'rows' => $rows,
            ])->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait');

            if ($run = $this->recordRun($request, $data, $columns, $name, count($rows))) {
                Storage::disk('local')->put($run->file_path, $pdf->output());

                return $this->downloadRun($run);
            }

            return $pdf->download($name);
        }

        $slots = $split ? max(1, $this->additionalSlots($ids)) : 3;
        $export = new ProductsColumnsExport($columns, $ids, $headings, $lang, $split, $slots, $sort, $resubible && $format === 'xlsx');
        $type = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;

        $rowCount = $ids !== null ? count($ids) : Products::count();
        if ($run = $this->recordRun($request, $data, $columns, $name, $rowCount)) {
            Excel::store($export, $run->file_path, 'local', $type);

            return $this->downloadRun($run);
        }

        return Excel::download($export, $name, $type);
    }

    // ── Historial (7 días) ──────────────────────────────────────────

    /** Mis exportaciones de los últimos 7 días. */
    public function history(): JsonResponse
    {
        if (!Schema::hasTable('export_runs')) {
            return response()->json(['runs' => [], 'keep_days' => ExportRun::KEEP_DAYS]);
        }
        $runs = ExportRun::with('template:id,name')
            ->where('user_id', auth()->id())
            ->where('created_at', '>=', now()->subDays(ExportRun::KEEP_DAYS))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(100)->get();

        return response()->json([
            'keep_days' => ExportRun::KEEP_DAYS,
            'runs' => $runs->map(fn (ExportRun $r) => [
                'id' => $r->id,
                'file_name' => $r->file_name,
                'format' => $r->format,
                'rows' => $r->rows,
                'columns' => $r->columns,
                'options' => $r->filters,
                'template' => $r->template?->name,
                'confidential' => in_array('costo', (array) $r->columns, true),
                'created_at' => $r->created_at?->toIso8601String(),
                'expires_at' => $r->created_at?->copy()->addDays(ExportRun::KEEP_DAYS)->toIso8601String(),
                'available' => $r->file_path && Storage::disk('local')->exists($r->file_path),
                'download_url' => route('admin.products-v2.export.history.download', $r->id),
            ])->values(),
        ]);
    }

    /** Volver a descargar un archivo del historial (solo el dueño, dentro de 7 días). */
    public function downloadHistory(int $id)
    {
        abort_unless(Schema::hasTable('export_runs'), 404);
        $run = ExportRun::where('user_id', auth()->id())->findOrFail($id);
        if (in_array('costo', (array) $run->columns, true) && !self::canSeeCosts()) {
            abort(403, 'Este archivo trae Costo y tu rol ya no tiene el permiso «Ver costos».');
        }
        if (!$run->file_path || !Storage::disk('local')->exists($run->file_path) || $run->created_at < now()->subDays(ExportRun::KEEP_DAYS)) {
            return response()->json(['message' => 'El archivo ya se borró (se guardan 7 días). Usa «Exportar otra vez».'], 410);
        }

        return $this->downloadRun($run);
    }

    // ── Plantillas ──────────────────────────────────────────────────

    /** Plantillas propias y compartidas. */
    public function templates(): JsonResponse
    {
        if (!Schema::hasTable('export_templates')) {
            return response()->json(['templates' => []]);
        }
        $uid = (int) auth()->id();
        $list = ExportTemplate::with('user:id,first_name,last_name')->visibleTo($uid)->orderBy('name')->get();

        return response()->json(['templates' => $list->map(fn ($t) => $this->templatePayload($t, $uid))->values()]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        abort_unless(Schema::hasTable('export_templates'), 404);
        $data = $this->validateTemplate($request);
        $uid = (int) auth()->id();
        if (ExportTemplate::where('user_id', $uid)->where('name', $data['name'])->exists()) {
            return response()->json(['message' => 'Ya tienes una plantilla con ese nombre.', 'errors' => ['name' => ['Ya tienes una plantilla con ese nombre.']]], 422);
        }
        $t = ExportTemplate::create($data + ['user_id' => $uid]);

        return response()->json(['ok' => true, 'message' => 'Plantilla «' . $t->name . '» guardada.', 'template' => $this->templatePayload($t->load('user:id,first_name,last_name'), $uid)]);
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        abort_unless(Schema::hasTable('export_templates'), 404);
        $t = ExportTemplate::findOrFail($id);
        if (!$this->ownsTemplate($t)) {
            return response()->json(['message' => 'Solo quien creó la plantilla puede cambiarla.'], 403);
        }
        $data = $this->validateTemplate($request);
        $t->update($data);

        return response()->json(['ok' => true, 'message' => 'Plantilla «' . $t->name . '» actualizada.', 'template' => $this->templatePayload($t->load('user:id,first_name,last_name'), (int) auth()->id())]);
    }

    public function destroyTemplate(int $id): JsonResponse
    {
        abort_unless(Schema::hasTable('export_templates'), 404);
        $t = ExportTemplate::findOrFail($id);
        if (!$this->ownsTemplate($t)) {
            return response()->json(['message' => 'Solo quien creó la plantilla puede eliminarla.'], 403);
        }
        $name = $t->name;
        $t->delete();

        return response()->json(['ok' => true, 'message' => 'Plantilla «' . $name . '» eliminada.']);
    }

    private function validateTemplate(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'shared' => 'nullable|boolean',
            'columns' => 'required|array|min:1',
            'columns.*' => 'string|max:60',
            'format' => 'required|in:xlsx,csv,pdf',
            'options' => 'nullable|array',
            'options.resubible' => 'nullable|boolean',
            'options.headings' => 'nullable|boolean',
            'options.lang' => 'nullable|in:es,en',
            'options.split_additional' => 'nullable|boolean',
        ], [
            'name.required' => 'Escribe un nombre para la plantilla.',
            'columns.required' => 'Elige al menos una columna.',
        ]);
        $known = array_keys(ProductExportColumns::all());
        $data['columns'] = array_values(array_unique(array_filter($data['columns'], fn ($c) => in_array($c, $known, true))));
        if (!$data['columns']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['columns' => 'Elige al menos una columna.']);
        }
        $data['name'] = trim($data['name']);
        $data['shared'] = $request->boolean('shared');
        $data['options'] = array_intersect_key((array) ($data['options'] ?? []), array_flip(['resubible', 'headings', 'lang', 'split_additional']));

        return $data;
    }

    private function ownsTemplate(ExportTemplate $t): bool
    {
        $user = auth()->user();

        return (int) $t->user_id === (int) $user->id || $user->isAdmin();
    }

    private function templatePayload(ExportTemplate $t, int $uid): array
    {
        $owner = $t->user ? trim(($t->user->first_name ?? '') . ' ' . ($t->user->last_name ?? '')) : null;

        return [
            'id' => $t->id,
            'name' => $t->name,
            'shared' => (bool) $t->shared,
            'mine' => (int) $t->user_id === $uid,
            'can_edit' => $this->ownsTemplate($t),
            'owner' => $owner,
            'columns' => $t->columns,
            'format' => $t->format,
            'options' => (object) ($t->options ?? []),
        ];
    }

    /** Guarda la fila del historial; null si la tabla no existe (se descarga directo, como antes). */
    private function recordRun(Request $request, array $data, array $columns, string $name, int $rows): ?ExportRun
    {
        if (!Schema::hasTable('export_runs')) {
            return null;
        }
        $templateId = isset($data['template_id']) && Schema::hasTable('export_templates')
            && ExportTemplate::visibleTo((int) auth()->id())->whereKey($data['template_id'])->exists()
            ? (int) $data['template_id'] : null;

        return ExportRun::create([
            'user_id' => auth()->id(),
            'template_id' => $templateId,
            'format' => $data['format'],
            'file_name' => $name,
            'columns' => array_values($columns),
            'filters' => [
                'scope' => $data['scope'],
                'filters' => $data['filters'] ?? '',
                'ids' => $data['scope'] === 'selected' ? $this->parseIds($data['ids'] ?? null) : null,
                'resubible' => $request->boolean('resubible'),
                'headings' => $request->boolean('headings', true),
                'lang' => $data['lang'] ?? 'es',
                'split_additional' => $request->boolean('split_additional'),
            ],
            'rows' => $rows,
            'file_path' => 'exports/' . Str::uuid() . '.' . $data['format'],
            'created_at' => now(),
        ]);
    }

    private function downloadRun(ExportRun $run)
    {
        return response()->download(Storage::disk('local')->path($run->file_path), $run->file_name);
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
        // Filtros por columna de la hoja (p. ej. varias marcas): mismos que la Vista general.
        app(ListController::class)->applyColumnFilters($query, $filters);
        self::applyEmptyFilter($query, (string) $filters->input('vacios', ''));

        return $query;
    }

    /** Campos de «Con algún campo vacío o en 0» (Importar › Descargar para crear y actualizar). */
    public const EMPTY_FIELDS = [
        'price' => 'Precio', 'cost' => 'Costo', 'stock' => 'Existencia', 'model' => 'Modelo', 'brand_id' => 'Marca',
        'category_id' => 'Categoría', 'supplier' => 'Proveedor', 'supplier_sku' => 'SKU de proveedor',
        'short_description' => 'Descripción corta', 'description' => 'Descripción larga', 'image' => 'Imagen',
        'warranty_text' => 'Garantía', 'seo_title' => 'Meta título', 'seo_description' => 'Meta descripción',
    ];

    /**
     * ?vacios=price,cost,…  → productos con CUALQUIERA de esos campos vacío o en 0 (18 dic 2026).
     * «supplier» = sin proveedor; «supplier_sku» = sin SKU en su proveedor principal; «image» = sin imágenes.
     */
    public static function applyEmptyFilter($query, string $list): void
    {
        $keys = array_values(array_intersect(array_map('trim', explode(',', $list)), array_keys(self::EMPTY_FIELDS)));
        if (!$keys) {
            return;
        }
        $query->where(function ($q) use ($keys) {
            foreach ($keys as $k) {
                switch ($k) {
                    case 'price': case 'cost': case 'stock':
                        $q->orWhere(fn ($w) => $w->whereNull('products.' . $k)->orWhere('products.' . $k, 0));
                        break;
                    case 'brand_id': case 'category_id':
                        $q->orWhereNull('products.' . $k);
                        break;
                    case 'supplier':
                        if (Schema::hasTable('suppliers_products')) {
                            $q->orWhereNotIn('products.id', DB::table('suppliers_products')->select('product_id'));
                        }
                        break;
                    case 'supplier_sku':
                        if (Schema::hasTable('suppliers_products')) {
                            $q->orWhereNotIn('products.id', DB::table('suppliers_products')->whereNotNull('sku')->where('sku', '<>', '')->select('product_id'));
                        }
                        break;
                    case 'image':
                        if (Schema::hasTable('product_images')) {
                            $q->orWhereNotIn('products.id', DB::table('product_images')->select('product_id'));
                        }
                        break;
                    default:
                        if (Schema::hasColumn('products', $k)) {
                            $q->orWhere(fn ($w) => $w->whereNull('products.' . $k)->orWhere('products.' . $k, ''));
                        }
                }
            }
        });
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

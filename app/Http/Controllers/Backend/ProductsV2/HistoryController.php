<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Models\SystemLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Productos v2 (vista SAP) — «Historial de cambios» de un producto.
 *
 * Lee `system_logs` (entity_type 'product', escrito por el trait LogsActivity y por la
 * bitácora de pivotes/imágenes/documentos/bloques) y lo convierte en una lista de cambios
 * por campo: pestaña de la Ficha, etiqueta, antes → después, usuario, origen y guardado.
 * Solo lectura: «Restaurar» queda para una fase posterior.
 */
class HistoryController extends Controller
{
    /** Filas de bitácora como máximo por producto (las más recientes). */
    private const MAX_LOG_ROWS = 2000;

    /** Pestañas de la Ficha, en orden. */
    public const TABS = [
        'informacion'      => 'Información básica',
        'imagenes'         => 'Imágenes',
        'precio'           => 'Precio e inventario',
        'organizacion'     => 'Organización',
        'especificaciones' => 'Especificaciones y documentación',
        'bloques'          => 'Bloques',
        'otros'            => 'Otros',
    ];

    /** Columna (o seudo-columna de la bitácora) → [pestaña, etiqueta, tipo]. */
    public const FIELDS = [
        'name'                    => ['informacion', 'Nombre', 'text'],
        'sku'                     => ['informacion', 'SKU', 'text'],
        'slug'                    => ['informacion', 'Slug (URL)', 'text'],
        'model'                   => ['informacion', 'Modelo', 'text'],
        'material_type_id'        => ['informacion', 'Tipo de material', 'material_type'],
        'brand_id'                => ['informacion', 'Marca', 'brand'],
        'category_id'             => ['informacion', 'Categoría principal', 'category'],
        'supplier_sku'            => ['informacion', 'SKU del proveedor (legado)', 'text'],
        'short_description'       => ['informacion', 'Descripción corta', 'text'],
        'description'             => ['informacion', 'Descripción completa', 'html'],
        'availability'            => ['informacion', 'Disponibilidad', 'availability'],

        'cover_image_url'         => ['imagenes', 'Imagen de portada', 'text'],
        'cover_image_alt'         => ['imagenes', 'ALT de la portada', 'text'],
        'images'                  => ['imagenes', 'Galería', 'list'],

        'price'                   => ['precio', 'Precio de venta', 'money'],
        'compare_price'           => ['precio', 'Precio de comparación', 'money'],
        'cost'                    => ['precio', 'Costo del artículo', 'money'],
        'currency'                => ['precio', 'Moneda', 'text'],
        'price_includes_tax'      => ['precio', 'El precio incluye IVA', 'bool'],
        'stock'                   => ['precio', 'Existencia', 'number'],
        'stock_unit'              => ['precio', 'Unidad de medida', 'text'],
        'reorder_point'           => ['precio', 'Punto de reorden', 'number'],
        'lead_time_text'          => ['precio', 'Tiempo de entrega', 'text'],
        'shipping_cost'           => ['precio', 'Costo de envío adicional', 'money'],
        'free_shipping_threshold' => ['precio', 'Envío gratis a partir de', 'money'],
        'weight'                  => ['precio', 'Peso', 'number'],
        'height'                  => ['precio', 'Alto', 'number'],
        'width'                   => ['precio', 'Ancho', 'number'],
        'length'                  => ['precio', 'Largo', 'number'],
        'warranty_text'           => ['precio', 'Garantía', 'text'],

        'additional_categories'   => ['organizacion', 'Categorías adicionales', 'list'],
        'tags'                    => ['organizacion', 'Etiquetas', 'list'],
        'suppliers'               => ['organizacion', 'Proveedores', 'list'],
        'is_active'               => ['organizacion', 'Activo', 'bool'],
        'publish_on_website'      => ['organizacion', 'Publicar en sitio web', 'bool'],
        'show_in_merchant_center' => ['organizacion', 'Google Merchant Center', 'bool'],
        'is_featured'             => ['organizacion', 'Destacado', 'bool'],
        'is_new'                  => ['organizacion', 'Nuevo', 'bool'],
        'is_recommended'          => ['organizacion', 'Recomendado', 'bool'],
        'accepts_msi'             => ['organizacion', 'Meses sin intereses', 'bool'],
        'seo_title'               => ['organizacion', 'Título SEO', 'text'],
        'seo_description'         => ['organizacion', 'Meta descripción', 'text'],
        'seo_keywords'            => ['organizacion', 'Palabras clave SEO', 'text'],
        'og_title'                => ['organizacion', 'Título OG', 'text'],
        'og_description'          => ['organizacion', 'Descripción OG', 'text'],
        'og_image'                => ['organizacion', 'Imagen OG', 'text'],
        'og_image_alt'            => ['organizacion', 'ALT de la imagen OG', 'text'],
        'canonical_url'           => ['organizacion', 'URL canónica', 'text'],
        'canonical_product_id'    => ['organizacion', 'Producto canónico', 'product'],
        'faqs'                    => ['organizacion', 'Preguntas frecuentes', 'list'],

        'specifications'          => ['especificaciones', 'Especificaciones técnicas', 'specs'],
        'documents'               => ['especificaciones', 'Documentación', 'list'],

        'blocks'                  => ['bloques', 'Bloques', 'list'],
    ];

    public const SOURCES = [
        'ficha'       => 'Ficha',
        'lote'        => 'Edición en lote',
        'importacion' => 'Importación',
        'inventario'  => 'Inventario',
        'restaurado'  => 'Restaurado',
        'app'         => 'App móvil',
        'api'         => 'API',
        'sistema'     => 'Sistema',
    ];

    private const AVAILABILITY = [
        'available'    => 'Disponible',
        'on_order'     => 'Sobre pedido',
        'out_of_stock' => 'Agotado',
    ];

    public function page(int $id)
    {
        $product = Products::with(['brand:id,name', 'category:id,name'])->findOrFail($id);

        return view('admin.products-v2.history', [
            'product' => $product,
            'tabs'    => self::TABS,
            'sources' => self::SOURCES,
        ]);
    }

    public function data(Request $request, int $id): JsonResponse
    {
        $product = Products::findOrFail($id);
        $entries = $this->entriesFor($product, $request);
        $all = $entries['all'];
        $filtered = $entries['filtered'];

        // Conteo por pestaña respetando los demás filtros (no el de pestaña).
        $tabCounts = array_fill_keys(array_keys(self::TABS), 0);
        foreach ($this->applyFilters($all, $request, false) as $e) {
            $tabCounts[$e['tab']] = ($tabCounts[$e['tab']] ?? 0) + 1;
        }

        $users = collect($all)->filter(fn ($e) => $e['user_id'])->unique('user_id')
            ->map(fn ($e) => ['id' => $e['user_id'], 'name' => $e['user_name']])->values();
        $sources = collect($all)->pluck('source')->unique()->values()
            ->map(fn ($s) => ['key' => $s, 'label' => $this->sourceLabel($s)]);

        $last = $all[0] ?? null;

        return response()->json([
            'product' => [
                'id'   => $product->id,
                'sku'  => $product->sku,
                'name' => $product->name,
            ],
            'summary' => [
                'total'       => count($all),
                'users'       => $users->count(),
                'first_at'    => $all ? end($all)['performed_at'] : null,
                'last_at'     => $last['performed_at'] ?? null,
                'last_by'     => $last['user_name'] ?? null,
                'truncated'   => $entries['truncated'],
            ],
            'tabs'      => collect(self::TABS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => $tabCounts[$key] ?? 0])->values(),
            'users'     => $users,
            'sources'   => $sources,
            'entries'   => array_values($filtered),
            'audit_url' => $this->auditUrl(),
            'restore'   => ['available' => false, 'reason' => 'Disponible en una fase posterior.'],
        ]);
    }

    public function csv(Request $request, int $id): StreamedResponse
    {
        $product = Products::findOrFail($id);
        $entries = $this->entriesFor($product, $request)['filtered'];
        $showIp = $this->canSeeIp();
        $filename = 'historial_' . Str::slug($product->sku ?: ('producto-' . $product->id)) . '_' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($entries, $showIp) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $head = ['Fecha', 'Usuario', 'Pestaña', 'Campo', 'Columna', 'Antes', 'Después', 'Origen', 'Acción'];
            if ($showIp) {
                $head[] = 'IP';
            }
            fputcsv($out, $head);
            foreach ($entries as $e) {
                $row = [
                    Carbon::parse($e['performed_at'])->format('d/m/Y H:i'),
                    $e['user_name'] ?? 'Sistema',
                    $e['tab_label'],
                    $e['label'],
                    $e['column'],
                    $e['old_display'],
                    $e['new_display'],
                    $e['source_label'],
                    $e['action_label'],
                ];
                if ($showIp) {
                    $row[] = $e['ip'] ?? '';
                }
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------------------------------------------------------------------

    /** @return array{all: array<int, array>, filtered: array<int, array>, truncated: bool} */
    private function entriesFor(Products $product, Request $request): array
    {
        $hasSource = Schema::hasColumn('system_logs', 'source');
        $hasBatch = Schema::hasColumn('system_logs', 'batch_id');

        $logs = SystemLog::query()
            ->with('performedBy:id,first_name,last_name')
            ->where('entity_type', 'product')
            ->where('entity_id', $product->id)
            ->orderByDesc('performed_at')
            ->orderByDesc('id')
            ->limit(self::MAX_LOG_ROWS + 1)
            ->get();

        $truncated = $logs->count() > self::MAX_LOG_ROWS;
        $logs = $logs->take(self::MAX_LOG_ROWS);
        $lookups = $this->lookups($logs);
        $showIp = $this->canSeeIp();

        $all = [];
        foreach ($logs as $log) {
            $source = $hasSource ? ($log->getAttribute('source') ?: null) : null;
            $batch = $hasBatch ? ($log->getAttribute('batch_id') ?: null) : null;
            $group = $batch ?: ('log-' . $log->id);
            $user = $log->performedBy;
            $base = [
                'log_id'       => $log->id,
                'performed_at' => optional($log->performed_at)->toIso8601String(),
                'user_id'      => $user?->id,
                'user_name'    => $user ? trim($user->first_name . ' ' . $user->last_name) : null,
                'user_initials'=> $user ? mb_strtoupper(mb_substr((string) $user->first_name, 0, 1) . mb_substr((string) $user->last_name, 0, 1)) : 'SI',
                'source'       => $source ?: 'sin_registrar',
                'source_label' => $this->sourceLabel($source ?: 'sin_registrar'),
                'group'        => $group,
                'action'       => $log->action,
                'action_label' => $this->actionLabel($log->action, $source),
                'ip'           => $showIp ? $log->ip_address : null,
                'note'         => $log->description,
                'restorable'   => false,
                'restore_reason' => 'Disponible en una fase posterior.',
            ];

            if ($log->action === 'created') {
                $all[] = $base + [
                    'id'          => $log->id . ':created',
                    'column'      => 'products',
                    'field'       => '__created',
                    'label'       => 'Creación del producto',
                    'tab'         => 'informacion',
                    'tab_label'   => self::TABS['informacion'],
                    'type'        => 'event',
                    'old_display' => '',
                    'new_display' => 'Producto creado',
                    'old_raw'     => null,
                    'new_raw'     => null,
                    'delta'       => null,
                    'restore_reason' => 'La creación del producto no se restaura.',
                ];
                continue;
            }
            if ($log->action === 'deleted') {
                continue;
            }

            $old = is_array($log->old_value) ? $log->old_value : [];
            $new = is_array($log->new_value) ? $log->new_value : [];
            $fields = array_values(array_unique(array_merge(array_keys($new), array_keys($old))));

            foreach ($fields as $field) {
                if ($field === 'updated_at' || $field === 'created_at' || $field === 'id') {
                    continue;
                }
                [$tab, $label, $type] = self::FIELDS[$field] ?? ['otros', Str::headline($field), 'text'];
                $oldRaw = $old[$field] ?? null;
                $newRaw = $new[$field] ?? null;
                $all[] = $base + [
                    'id'          => $log->id . ':' . $field,
                    'column'      => $this->columnLabel($field),
                    'field'       => $field,
                    'label'       => $label,
                    'tab'         => $tab,
                    'tab_label'   => self::TABS[$tab],
                    'type'        => $type,
                    'old_display' => $this->display($type, $oldRaw, $lookups),
                    'new_display' => $this->display($type, $newRaw, $lookups),
                    'old_raw'     => $type === 'money' || $type === 'number' ? $this->num($oldRaw) : null,
                    'new_raw'     => $type === 'money' || $type === 'number' ? $this->num($newRaw) : null,
                    'delta'       => $type === 'money' ? $this->moneyDelta($oldRaw, $newRaw) : null,
                ];
            }
        }

        return [
            'all'       => $all,
            'filtered'  => $this->applyFilters($all, $request, true),
            'truncated' => $truncated,
        ];
    }

    private function applyFilters(array $entries, Request $request, bool $withTab): array
    {
        $tab = (string) $request->query('tab', '');
        $user = $request->query('user');
        $source = (string) $request->query('source', '');
        $q = $this->fold((string) $request->query('q', ''));

        return array_values(array_filter($entries, function ($e) use ($tab, $user, $source, $q, $withTab) {
            if ($withTab && $tab !== '' && $tab !== 'todas' && $e['tab'] !== $tab) {
                return false;
            }
            if ($user !== null && $user !== '' && (string) $e['user_id'] !== (string) $user) {
                return false;
            }
            if ($source !== '' && $e['source'] !== $source) {
                return false;
            }
            if ($q !== '') {
                $hay = $this->fold(implode(' ', [$e['label'], $e['column'], $e['old_display'], $e['new_display'], (string) $e['note'], (string) $e['user_name']]));
                if (!str_contains($hay, $q)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** Nombres para los ids que aparecen en la bitácora (marca, categoría, tipo, producto). */
    private function lookups($logs): array
    {
        $ids = ['brand' => [], 'category' => [], 'material_type' => [], 'product' => []];
        $map = ['brand_id' => 'brand', 'category_id' => 'category', 'material_type_id' => 'material_type', 'canonical_product_id' => 'product'];
        foreach ($logs as $log) {
            foreach ([(array) $log->old_value, (array) $log->new_value] as $vals) {
                foreach ($map as $col => $kind) {
                    if (isset($vals[$col]) && is_numeric($vals[$col])) {
                        $ids[$kind][] = (int) $vals[$col];
                    }
                }
            }
        }

        $out = [];
        $out['brand'] = $ids['brand'] ? DB::table('brands')->whereIn('id', array_unique($ids['brand']))->pluck('name', 'id')->all() : [];
        $out['category'] = $ids['category'] ? DB::table('product_categories')->whereIn('id', array_unique($ids['category']))->pluck('name', 'id')->all() : [];
        $out['material_type'] = $ids['material_type'] && Schema::hasTable('material_types')
            ? DB::table('material_types')->whereIn('id', array_unique($ids['material_type']))->get(['id', 'code', 'name'])
                ->mapWithKeys(fn ($r) => [$r->id => $r->code . ' · ' . $r->name])->all()
            : [];
        $out['product'] = $ids['product'] ? DB::table('products')->whereIn('id', array_unique($ids['product']))->get(['id', 'sku', 'name'])
            ->mapWithKeys(fn ($r) => [$r->id => $r->sku . ' · ' . $r->name])->all() : [];

        return $out;
    }

    private function display(string $type, $value, array $lookups): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        switch ($type) {
            case 'money':
                $n = $this->num($value);

                return $n === null ? (string) $value : '$' . number_format($n, 2);
            case 'number':
                $n = $this->num($value);

                return $n === null ? (string) $value : rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Sí' : 'No';
            case 'availability':
                return self::AVAILABILITY[$value] ?? (string) $value;
            case 'brand':
            case 'category':
            case 'material_type':
            case 'product':
                $kind = $type;

                return $lookups[$kind][(int) $value] ?? ('#' . $value);
            case 'html':
                return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $value))), 160);
            case 'specs':
                $decoded = is_string($value) ? json_decode($value, true) : $value;
                if (is_array($decoded)) {
                    $parts = [];
                    foreach ($decoded as $k => $v) {
                        if (is_array($v)) {
                            $k = $v['key'] ?? $v['name'] ?? $k;
                            $v = $v['value'] ?? '';
                        }
                        $parts[] = $k . ': ' . (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE));
                    }

                    return Str::limit(implode(' · ', $parts), 200) ?: '—';
                }

                return Str::limit((string) $value, 200);
            case 'list':
                $decoded = is_string($value) ? (json_decode($value, true) ?? $value) : $value;
                if (is_array($decoded)) {
                    $items = array_map(function ($item) {
                        if (is_array($item)) {
                            return $item['label'] ?? $item['name'] ?? $item['question'] ?? $item['alt_text'] ?? $item['image_url'] ?? json_encode($item, JSON_UNESCAPED_UNICODE);
                        }

                        return (string) $item;
                    }, $decoded);

                    return $items ? Str::limit(implode(', ', $items), 240) : '—';
                }

                return (string) $decoded;
            default:
                if (is_array($value)) {
                    return Str::limit(json_encode($value, JSON_UNESCAPED_UNICODE), 240);
                }

                return Str::limit((string) $value, 240);
        }
    }

    private function moneyDelta($old, $new): ?array
    {
        $o = $this->num($old);
        $n = $this->num($new);
        if ($o === null || $n === null) {
            return null;
        }
        $diff = round($n - $o, 2);
        $pct = $o != 0.0 ? round(($diff / $o) * 100, 1) : null;

        return [
            'diff'  => $diff,
            'pct'   => $pct,
            'label' => ($diff >= 0 ? 'Subió ' : 'Bajó ') . '$' . number_format(abs($diff), 2) . ($pct !== null ? ' (' . ($pct >= 0 ? '+' : '−') . number_format(abs($pct), 1) . ' %)' : ''),
        ];
    }

    private function num($v): ?float
    {
        if ($v === null || $v === '' || is_array($v)) {
            return null;
        }

        return is_numeric($v) ? (float) $v : null;
    }

    private function columnLabel(string $field): string
    {
        return match ($field) {
            'additional_categories' => 'product_category_map',
            'images'                => 'product_images',
            'documents'             => 'product_documents',
            'blocks'                => 'product_section_assignments',
            'suppliers'             => 'suppliers_products',
            default                 => 'products.' . $field,
        };
    }

    private function sourceLabel(?string $source): string
    {
        if ($source === null || $source === 'sin_registrar') {
            return 'Sin registrar';
        }

        return self::SOURCES[$source] ?? Str::headline($source);
    }

    private function actionLabel(string $action, ?string $source): string
    {
        if ($action === 'created') {
            return 'Creación';
        }
        if ($source === 'restaurado') {
            return 'Actualización · restauración';
        }

        return $action === 'updated' ? 'Actualización' : Str::headline($action);
    }

    private function fold(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    private function canSeeIp(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        return $user->hasPermission('audit', 'view') || $user->hasPermission('products', 'log');
    }

    private function auditUrl(): ?string
    {
        $user = auth()->user();
        if (!$user || !$user->hasPermission('audit', 'view') || !\Route::has('admin.audit.index')) {
            return null;
        }

        return route('admin.audit.index', ['entity_type' => 'product']);
    }
}

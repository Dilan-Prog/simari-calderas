<?php

namespace App\Http\Controllers\Backend\ProductReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\ProductReview;
use App\Support\LogisticsV2\Grid;
use App\Support\ProductReviews;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Reseñas de productos — Vista general «Índice de reseñas de productos» (hoja ALV compartida de Logística v2, igual que
 * Redirecciones): calificación en estrellas, producto, SKU, cliente, pedido, origen (Enlace / Cuenta), comentario,
 * respuesta, fecha y estatus. Indicadores Pendientes / Publicadas / Promedio / Sin respuesta (1–2 ★). En lote: Aprobar y
 * publicar, Rechazar y Ocultar (con motivo). Las reseñas no se crean ni se borran aquí: las escribe el cliente.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'product-reviews';

    public const STATUS_OPTS = ['pendiente' => 'Pendiente', 'publicada' => 'Publicada', 'rechazada' => 'Rechazada', 'oculta' => 'Oculta'];

    public function index(Request $request)
    {
        $base = url('/admin/resenas-productos');
        $opts = fn (array $a) => collect($a)->map(fn ($l, $v) => ['value' => (string) $v, 'label' => $l])->values()->all();
        $motivos = $opts(ProductReviews::MOTIVOS);
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Reseñas de productos',
            'noun' => ['one' => 'reseña', 'many' => 'reseñas'],
            'keyCol' => 'rating',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por cliente, producto, SKU o pedido…'],
                ['key' => 'estado', 'label' => 'Estado', 'all' => 'Todos', 'options' => $opts(self::STATUS_OPTS)],
                ['key' => 'cal', 'label' => 'Calificación', 'all' => 'Todas', 'options' => [
                    ['value' => '5', 'label' => '5 estrellas'], ['value' => '4', 'label' => '4 estrellas'], ['value' => '3', 'label' => '3 estrellas'],
                    ['value' => '2', 'label' => '2 estrellas'], ['value' => '1', 'label' => '1 estrella'],
                ]],
                ['key' => 'origen', 'label' => 'Origen', 'all' => 'Todos', 'options' => [['value' => 'enlace', 'label' => 'Enlace del pedido'], ['value' => 'cuenta', 'label' => 'Mi cuenta']]],
                ['key' => 'resp', 'label' => 'Respuesta', 'all' => 'Todas', 'options' => [['value' => 'con', 'label' => 'Respondidas'], ['value' => 'sin', 'label' => 'Sin respuesta (1–2 ★)']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las reseñas, la más reciente arriba', 'query' => new \stdClass()],
                ['slug' => 'por-aprobar', 'name' => 'Por aprobar', 'desc' => 'Solo pendientes', 'query' => ['estado' => 'pendiente']],
                ['slug' => 'bajas', 'name' => 'Bajas sin respuesta', 'desc' => '1–2 estrellas publicadas sin respuesta', 'query' => ['resp' => 'sin']],
            ],
            'kpis' => self::kpis(),
            'bulk' => [
                ['id' => 'publish', 'label' => 'Aprobar y publicar', 'kind' => 'post', 'action' => 'publish', 'permission' => ['products', 'edit'], 'title' => 'Las seleccionadas se publican en la tienda'],
                ['id' => 'reject', 'label' => 'Rechazar', 'kind' => 'post', 'action' => 'reject', 'permission' => ['products', 'edit'], 'motivos' => $motivos,
                    'title' => 'Las seleccionadas no se publican (pide motivo)'],
                ['id' => 'hide', 'label' => 'Ocultar', 'kind' => 'post', 'action' => 'hide', 'permission' => ['products', 'edit'], 'motivos' => $motivos,
                    'title' => 'Las seleccionadas dejan de verse en la tienda (pide motivo)'],
            ],
            'emptyText' => ProductReviews::supported()
                ? 'Aún no hay reseñas. Pídelas desde un pedido entregado (Ecommerce › Órdenes › «Pedir reseña») o el cliente las deja en «Mis compras».'
                : 'Las reseñas de productos aún no están activas en este servidor (falta correr la migración).',
            'urls' => [
                'data' => route('admin.product-reviews.data'),
                'layouts' => route('admin.product-reviews.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__',
                'bulk' => route('admin.product-reviews.bulk'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'Reseñas de productos',
            'section' => 'Ecommerce',
            'index' => 'Índice de reseñas de productos',
            'subtitle' => 'Opiniones de clientes con compra verificada. Llegan por el enlace del pedido o desde Mi cuenta y nada se publica sin aprobación.',
            'classic' => null,
            'actions' => [
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir la reseña (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['products', 'edit'], 'tooltip' => 'Moderar y responder la reseña'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por cliente, producto, SKU o pedido'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        if (! ProductReviews::supported()) {
            return Grid::respond(collect(), $request, ['kpis' => self::kpis(), 'totals' => []]);
        }
        $canEdit = Grid::can('products', 'edit');
        $reviews = ProductReview::with(['product:id,name,sku,slug', 'customer:id,first_name,last_name,company'])
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $numbers = ProductReviews::orderNumbers($reviews);
        $rows = $reviews->map(fn ($r) => self::row($r, $numbers, $canEdit));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'rating' => 'rating_n', 'product' => 'product', 'sku' => 'sku', 'customer' => 'customer', 'order' => 'order',
            'origin' => 'origin_label', 'comment' => 'comment', 'reply' => 'reply_label', 'date' => 'date_sort', 'status' => 'status_label',
        ]);

        return Grid::respond($rows, $request, [
            'kpis' => self::kpis(),
            'totals' => [['label' => 'Reseñas', 'value' => number_format($rows->count())]],
        ]);
    }

    /** Aprobar y publicar / Rechazar / Ocultar en lote (rechazar u ocultar exige motivo). */
    public function bulk(Request $request): JsonResponse
    {
        abort_unless(ProductReviews::supported(), 404);
        $data = $request->validate([
            'action' => ['required', 'in:publish,reject,hide'],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'motivo' => ['nullable', 'string', 'max:30'],
        ]);
        $status = ['publish' => ProductReview::ST_PUBLISHED, 'reject' => ProductReview::ST_REJECTED, 'hide' => ProductReview::ST_HIDDEN][$data['action']];
        if ($status !== ProductReview::ST_PUBLISHED && ! isset(ProductReviews::MOTIVOS[$data['motivo'] ?? ''])) {
            return response()->json(['message' => 'Elige el motivo para ' . ($data['action'] === 'reject' ? 'rechazar' : 'ocultar') . ' las reseñas.', 'errors' => ['motivo' => ['Elige el motivo.']]], 422);
        }
        $n = 0;
        $skipped = [];
        foreach (ProductReview::whereIn('id', $data['ids'])->get() as $r) {
            if ($r->status === $status) {
                $skipped[] = $r->id;
                continue;
            }
            ProductReviews::moderate($r, $status, $data['motivo'] ?? null, null, false, $request->user()?->id);
            $n++;
        }
        $verb = ['publish' => ['publicada', 'publicadas'], 'reject' => ['rechazada', 'rechazadas'], 'hide' => ['oculta', 'ocultas']][$data['action']];
        $msg = $n === 1 ? '1 reseña ' . $verb[0] . '.' : $n . ' reseñas ' . $verb[1] . '.';
        if ($skipped) {
            $msg .= ' ' . count($skipped) . ' ya estaba' . (count($skipped) === 1 ? '' : 'n') . ' así.';
        }

        return response()->json(['ok' => true, 'message' => $msg, 'skipped' => $skipped]);
    }

    public static function kpis(): array
    {
        $pend = $pub = $low = 0;
        $avg = null;
        if (ProductReviews::supported()) {
            $pend = ProductReview::where('status', ProductReview::ST_PENDING)->count();
            $pub = ProductReview::published()->count();
            $avg = $pub ? round((float) ProductReview::published()->avg('rating'), 1) : null;
            $low = ProductReview::published()->where('rating', '<=', 2)->whereNull('reply')->count();
        }

        return [
            ['key' => 'pend', 'label' => 'Pendientes de aprobar', 'value' => (string) $pend, 'desc' => 'Revisa y publica', 'color' => '#a16207', 'filter' => ['estado' => 'pendiente']],
            ['key' => 'pub', 'label' => 'Publicadas', 'value' => (string) $pub, 'desc' => 'Visibles en la tienda', 'color' => '#15803d', 'filter' => ['estado' => 'publicada']],
            ['key' => 'avg', 'label' => 'Promedio', 'value' => $avg === null ? '—' : number_format($avg, 1) . ' ★', 'desc' => 'De ' . $pub . ' ' . ($pub === 1 ? 'reseña publicada' : 'reseñas publicadas'), 'color' => '#c2410c', 'filter' => []],
            ['key' => 'low', 'label' => 'Sin respuesta (1–2 ★)', 'value' => (string) $low, 'desc' => 'Contéstalas en público', 'color' => '#b91c1c', 'filter' => ['resp' => 'sin']],
        ];
    }

    public static function row(ProductReview $r, array $numbers, bool $canEdit): array
    {
        $show = route('admin.product-reviews.show', $r->id);
        $number = $numbers[$r->order_type . ':' . $r->order_id] ?? null;
        $customer = $r->customer ? trim($r->customer->first_name . ' ' . $r->customer->last_name) ?: (string) $r->customer->company : '';
        $low = $r->rating <= 2;
        $replied = filled($r->reply);
        $replyLabel = $replied ? 'Respondida' : ($r->isPublished() && $low ? 'Sin respuesta' : '—');
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($canEdit) {
            if (! $r->isPublished()) {
                $menu[] = ['id' => 'publish', 'label' => 'Aprobar y publicar', 'action' => 'bulk', 'bulk' => 'publish'];
            }
            $menu[] = ['id' => 'reply', 'label' => 'Responder', 'url' => $show . '#respuesta'];
        }
        if ($url = self::orderUrl($r)) {
            $menu[] = ['id' => 'order', 'label' => 'Ver pedido', 'url' => $url];
        }
        if ($r->isPublished() && $r->product?->slug) {
            $menu[] = ['id' => 'store', 'label' => 'Ver en la tienda', 'url' => route('product.show', $r->product->slug) . '#opiniones', 'blank' => true];
        }
        if ($canEdit && $r->status !== ProductReview::ST_HIDDEN) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'hide', 'label' => 'Ocultar', 'action' => 'bulk', 'bulk' => 'hide', 'danger' => true];
        }
        $date = $r->created_at;

        return [
            'id' => $r->id,
            'name' => $r->display_name . ' · ' . ($r->product->name ?? 'Producto'),
            'rating' => (string) $r->rating,
            'rating_label' => str_repeat('★', $r->rating) . str_repeat('☆', 5 - $r->rating),
            'rating_n' => (int) $r->rating,
            'product' => (string) ($r->product->name ?? 'Producto #' . $r->product_id),
            'sku' => (string) ($r->product->sku ?? ''),
            'customer' => $r->display_name ?: '(sin nombre)',
            'customer_full' => $customer,
            'order' => ProductReviews::orderLabel($number),
            'origin' => $r->origin,
            'origin_label' => ProductReview::ORIGINS[$r->origin] ?? $r->origin,
            'origin_tone' => $r->origin === 'enlace' ? 'info' : 'neu',
            'comment' => Str::limit(trim(($r->title ? $r->title . ' · ' : '') . (string) $r->body) ?: '—', 160),
            'comment_full' => trim(($r->title ? $r->title . "\n" : '') . (string) $r->body),
            'reply' => $replied ? 'con' : ($r->isPublished() && $low ? 'sin' : 'no'),
            'reply_label' => $replyLabel,
            'reply_tone' => $replied ? 'ok' : ($replyLabel === 'Sin respuesta' ? 'bad' : 'neu'),
            'date' => SapDate::d($date),
            'date_sort' => optional($date)->timestamp ?? 0,
            'status' => $r->status,
            'status_label' => $r->statusLabel(),
            'status_tone' => $r->statusTone(),
            'url' => $show,
            'menu' => $menu,
            '_search' => implode(' ', [$r->display_name, $customer, $r->product->name ?? '', $r->product->sku ?? '', $number, $r->title, $r->body]),
        ];
    }

    public static function orderUrl(ProductReview $r): ?string
    {
        if ($r->order_type === 'store' && Route::has('admin.store-orders-v2.show')) {
            return route('admin.store-orders-v2.show', $r->order_id);
        }
        if ($r->order_type === 'sales' && Route::has('admin.orders-v2.show')) {
            return route('admin.orders-v2.show', $r->order_id);
        }

        return null;
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'estado', 'cal', 'origen', 'resp']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, $f['q'] ?? '');
        if (isset(self::STATUS_OPTS[$f['estado'] ?? ''])) {
            $rows = $rows->where('status', $f['estado']);
        }
        if (in_array($f['cal'] ?? '', ['1', '2', '3', '4', '5'], true)) {
            $rows = $rows->where('rating', $f['cal']);
        }
        if (in_array($f['origen'] ?? '', ['enlace', 'cuenta'], true)) {
            $rows = $rows->where('origin', $f['origen']);
        }
        if (($f['resp'] ?? '') === 'con') {
            $rows = $rows->where('reply', 'con');
        } elseif (($f['resp'] ?? '') === 'sin') {
            $rows = $rows->where('reply', 'sin');
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        $stars = collect([5, 4, 3, 2, 1])->map(fn ($n) => ['value' => (string) $n, 'label' => $n . ' ★'])->all();

        return Grid::columns([
            ['key' => 'rating', 'label' => 'Calificación', 'type' => 'enum', 'width' => 110, 'frozen' => true, 'render' => 'stars', 'labelKey' => 'rating_label', 'options' => $stars],
            ['key' => 'product', 'label' => 'Producto', 'type' => 'text', 'width' => 260, 'link' => true, 'bold' => true, 'titleKey' => 'product'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'width' => 100, 'mono' => true],
            ['key' => 'customer', 'label' => 'Cliente', 'type' => 'text', 'width' => 140, 'titleKey' => 'customer_full'],
            ['key' => 'order', 'label' => 'Pedido', 'type' => 'text', 'width' => 130, 'mono' => true],
            ['key' => 'origin', 'label' => 'Origen', 'type' => 'enum', 'width' => 90, 'render' => 'pill', 'dot' => false, 'options' => [['value' => 'enlace', 'label' => 'Enlace'], ['value' => 'cuenta', 'label' => 'Cuenta']]],
            ['key' => 'comment', 'label' => 'Comentario', 'type' => 'text', 'width' => 330, 'titleKey' => 'comment_full'],
            ['key' => 'reply', 'label' => 'Respuesta', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'dot' => false, 'options' => [['value' => 'con', 'label' => 'Respondida'], ['value' => 'sin', 'label' => 'Sin respuesta'], ['value' => 'no', 'label' => '—']]],
            ['key' => 'date', 'label' => 'Fecha', 'type' => 'text', 'width' => 100, 'mono' => true],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => collect(self::STATUS_OPTS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all()],
        ]);
    }
}

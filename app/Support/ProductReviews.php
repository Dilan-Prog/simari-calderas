<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\ProductReview;
use App\Models\Products;
use App\Models\ReviewEvent;
use App\Models\ReviewPhoto;
use App\Models\ReviewRequest;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\StoreOrder;
use App\Services\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reseñas de productos — reglas compartidas por el admin (Ecommerce › Reseñas de productos, «Pedir reseña» en el
 * pedido), la página pública /r/{token}, «Mis compras» de la cuenta y la ficha del producto en la tienda.
 *
 * Toda reseña sale de una compra real: un pedido de la tienda (StoreOrder, «store») o una requisición de Ventas
 * (SalesOrder, «sales»). Una por producto y pedido. Si la migración aún no corre en el servidor, supported() = false
 * y nada de esto se pinta ni consulta.
 */
class ProductReviews
{
    public const PHOTO_FOLDER = 'review-photos';
    public const MAX_PHOTOS = 4;
    public const MAX_PHOTO_KB = 6144;   // 6 MB por foto
    public const PHOTO_MIMES = 'jpg,jpeg,png,webp';

    public const STAR_LABELS = [1 => 'Malo', 2 => 'Regular', 3 => 'Bueno', 4 => 'Muy bueno', 5 => 'Excelente'];

    /** Motivos para rechazar u ocultar (diseño: select «Motivo (si rechazas u ocultas)»). */
    public const MOTIVOS = [
        'spam' => 'Spam o enlaces',
        'ofensivo' => 'Lenguaje ofensivo',
        'otro-producto' => 'Habla de otro producto',
        'datos' => 'Incluye datos personales',
        'otro' => 'Otro motivo',
    ];

    /** Plantillas del mensaje de «Pedir reseña». {nombre}, {producto}, {pedido}, {enlace}. */
    public const TEMPLATES = [
        'entrega' => ['Reseña después de la entrega', 'Hola {nombre}, gracias por tu compra en Equiterm. ¿Nos ayudas con tu opinión del {producto}? Te toma 1 minuto: {enlace}'],
        'instalacion' => ['Después de la instalación', 'Hola {nombre}, esperamos que tu {producto} ya esté funcionando. ¿Nos cuentas cómo te fue? Tu opinión ayuda a otros clientes: {enlace}'],
        'recordatorio' => ['Recordatorio', 'Hola {nombre}, te recordamos que puedes calificar tu compra del pedido {pedido}. Solo toma 1 minuto: {enlace}'],
    ];

    public const ORDER_TYPES = ['store', 'sales'];

    private static ?bool $supported = null;

    /** ¿Ya existen las tablas? Hostinger no migra solo: entre subir el código y migrar nada debe romperse. */
    public static function supported(): bool
    {
        return self::$supported ??= (bool) Cache::remember('product_reviews.supported', 600, fn () => Schema::hasTable('product_reviews')
            && Schema::hasTable('review_requests') && Schema::hasTable('review_photos') && Schema::hasTable('review_events'));
    }

    /** Solo pruebas: olvida el memo. */
    public static function flush(): void
    {
        self::$supported = null;
        Cache::forget('product_reviews.supported');
    }

    // ── Pedidos (fuente de la «Compra verificada») ───────────────────────────

    /**
     * Pedido normalizado: number, customer_id, contact[name,email,phone], delivered_at, admin_url, cancelled e
     * items [item_id, product_id, name, sku, qty, unit, delivered, delivered_at, image, slug]. null si no existe.
     */
    public static function order(string $type, int $id): ?array
    {
        if ($type === 'store') {
            $o = StoreOrder::with(['items.product.images', 'statusLogs', 'customer'])->find($id);
            if (! $o) {
                return null;
            }
            $delivered = $o->status === 'entregado';
            $deliveredAt = $delivered ? ($o->statusLogs->where('to_status', 'entregado')->sortBy('created_at')->first()?->created_at ?? $o->updated_at) : null;
            $name = trim((string) $o->contact_name) ?: trim(($o->customer->first_name ?? '') . ' ' . ($o->customer->last_name ?? ''));

            return [
                'type' => 'store', 'id' => $o->id, 'number' => (string) $o->order_number, 'customer_id' => $o->customer_id,
                'contact' => ['name' => $name, 'email' => $o->contact_email ?: $o->customer?->email, 'phone' => $o->contact_phone ?: ($o->customer?->whatsapp ?: $o->customer?->phone)],
                'delivered' => $delivered, 'delivered_at' => $deliveredAt, 'cancelled' => in_array($o->status, ['cancelado', 'reembolsado'], true),
                'admin_url' => Route::has('admin.orders.show') ? route('admin.orders.show', $o->id) : null,
                'items' => $o->items->filter(fn ($i) => $i->product_id)->map(fn ($i) => [
                    'item_id' => $i->id, 'product_id' => (int) $i->product_id, 'name' => (string) $i->product_name, 'sku' => (string) ($i->product_sku ?: $i->product?->sku),
                    'qty' => (float) $i->quantity, 'unit' => 'pza', 'delivered' => $delivered, 'delivered_at' => $deliveredAt,
                    'image' => self::productImage($i->product), 'slug' => $i->product?->slug,
                ])->values()->all(),
            ];
        }
        if ($type === 'sales') {
            $o = SalesOrder::with(['items.product.images', 'customer', 'contact'])->find($id);
            if (! $o) {
                return null;
            }
            $dates = SalesOrderDelivery::whereIn('sales_order_item_id', $o->items->pluck('id'))
                ->groupBy('sales_order_item_id')->selectRaw('sales_order_item_id, max(delivered_on) as d')->pluck('d', 'sales_order_item_id');
            $items = $o->items->filter(fn ($i) => $i->product_id)->map(function ($i) use ($dates) {
                $del = (float) $i->quantity_delivered > 0;
                $at = $del ? Carbon::parse($dates[$i->id] ?? $i->updated_at) : null;

                return [
                    'item_id' => $i->id, 'product_id' => (int) $i->product_id, 'name' => (string) $i->product_name, 'sku' => (string) ($i->product_sku ?: $i->product?->sku),
                    'qty' => (float) $i->quantity_ordered, 'unit' => (string) ($i->unit ?: 'pza'), 'delivered' => $del, 'delivered_at' => $at,
                    'image' => self::productImage($i->product), 'slug' => $i->product?->slug,
                ];
            })->values();
            $c = $o->customer;
            $ct = $o->contact;

            return [
                'type' => 'sales', 'id' => $o->id, 'number' => (string) $o->order_number, 'customer_id' => $o->customer_id,
                'contact' => [
                    'name' => trim((string) ($ct->name ?? '')) ?: trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? '')) ?: (string) ($c->company ?? ''),
                    'email' => $ct->email ?? $c?->email, 'phone' => $ct->phone ?? ($c?->whatsapp ?: $c?->phone),
                ],
                'delivered' => $items->contains('delivered', true), 'delivered_at' => $items->pluck('delivered_at')->filter()->max(),
                'cancelled' => in_array($o->status, [SalesOrder::ST_CANCELLED, SalesOrder::ST_REJECTED], true),
                'admin_url' => Route::has('admin.orders-v2.show') ? route('admin.orders-v2.show', $o->id) : null,
                'items' => $items->all(),
            ];
        }

        return null;
    }

    /** Foto del producto como en la tienda: la portada o, si no tiene, la primera de su galería. */
    private static function productImage(?Products $product): ?string
    {
        return $product?->cover_image_url ?: $product?->images->pluck('url')->filter()->first();
    }

    public static function orderLabel(?string $number): string
    {
        return $number ? '#' . $number : '—';
    }

    /** Número del pedido sin cargar todo el pedido (índice del admin). */
    public static function orderNumbers(Collection $reviews): array
    {
        $out = [];
        foreach (['store' => StoreOrder::class, 'sales' => SalesOrder::class] as $type => $cls) {
            $ids = $reviews->where('order_type', $type)->pluck('order_id')->unique()->values();
            if ($ids->isNotEmpty()) {
                foreach ($cls::whereIn('id', $ids)->pluck('order_number', 'id') as $id => $n) {
                    $out[$type . ':' . $id] = (string) $n;
                }
            }
        }

        return $out;
    }

    /** Permiso del admin para pedir reseñas del pedido (Órdenes de la tienda o Requisiciones). */
    public static function orderPermission(string $type): string
    {
        return $type === 'sales' ? 'sales-orders' : 'orders';
    }

    // ── Nombres y datos de contacto ──────────────────────────────────────────

    /** «Luis Ramírez» → «Luis R.» (nombre corto que se publica). */
    public static function shortName(?string $full): string
    {
        $parts = preg_split('/\s+/u', trim((string) $full)) ?: [];
        $parts = array_values(array_filter($parts, fn ($p) => $p !== '' && ! preg_match('/^(ing|lic|arq|dr|dra|sr|sra)\.?$/iu', $p)));
        if (! $parts) {
            return '';
        }
        $first = mb_convert_case($parts[0], MB_CASE_TITLE);

        return count($parts) > 1 ? $first . ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.' : $first;
    }

    public static function firstName(?string $full): string
    {
        $s = self::shortName($full);

        return $s === '' ? '' : explode(' ', $s)[0];
    }

    public static function maskEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '—';
        }
        [$u, $d] = explode('@', $email, 2);

        return mb_substr($u, 0, 2) . '***@' . $d;
    }

    public static function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) < 7) {
            return (string) $phone;
        }

        return substr($digits, 0, 3) . ' *** ' . substr($digits, -4);
    }

    /** Teléfono para wa.me: solo dígitos, con 52 si viene a 10 dígitos (México). */
    public static function waPhone(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return strlen($d) === 10 ? '52' . $d : $d;
    }

    public static function renderTemplate(string $tpl, array $vars): string
    {
        return strtr($tpl, ['{nombre}' => $vars['nombre'] ?? '', '{producto}' => $vars['producto'] ?? '', '{pedido}' => $vars['pedido'] ?? '', '{enlace}' => $vars['enlace'] ?? '']);
    }

    // ── Historial ─────────────────────────────────────────────────────────────

    public static function log(string $event, ?ProductReview $review = null, ?ReviewRequest $request = null, ?string $detail = null, ?int $userId = null): void
    {
        ReviewEvent::create([
            'product_review_id' => $review?->id, 'review_request_id' => $request?->id ?? $review?->review_request_id,
            'event' => $event, 'detail' => $detail ? Str::limit($detail, 250, '…') : null, 'user_id' => $userId, 'created_at' => now(),
        ]);
    }

    // ── Fotos (fuera de public/) ──────────────────────────────────────────────

    public static function photoRules(): array
    {
        return ['image', 'mimes:' . self::PHOTO_MIMES, 'max:' . self::MAX_PHOTO_KB];
    }

    public static function storePhoto(ProductReview $review, UploadedFile $file, int $sort): ReviewPhoto
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $rel = self::PHOTO_FOLDER . '/' . now()->format('Y/m') . '/r' . $review->id . '-' . Str::random(24) . '.' . $ext;
        $dir = dirname(UploadPath::base() . '/' . $rel);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file->move($dir, basename($rel));

        return ReviewPhoto::create([
            'product_review_id' => $review->id, 'path' => $rel, 'original_name' => Str::limit((string) $file->getClientOriginalName(), 180, ''),
            'size' => (int) @filesize(UploadPath::base() . '/' . $rel), 'sort' => $sort,
        ]);
    }

    public static function deletePhoto(ReviewPhoto $photo): void
    {
        $full = UploadPath::base() . '/' . ltrim($photo->path, '/');
        if (is_file($full)) {
            @unlink($full);
        }
        $photo->delete();
    }

    // ── Envío del cliente (enlace o cuenta) ───────────────────────────────────

    /**
     * Crea o actualiza (si sigue pendiente) la reseña del producto en el pedido. $data = rating, title, body, photos[],
     * remove_photos[]. Devuelve la reseña o null si ya se moderó (no se puede cambiar).
     */
    public static function submit(array $order, int $productId, array $data, string $displayName, string $origin, ?ReviewRequest $request, ?string $ip): ?ProductReview
    {
        $item = collect($order['items'])->firstWhere('product_id', $productId);
        if (! $item) {
            return null;
        }

        $review = DB::transaction(function () use ($order, $item, $productId, $data, $displayName, $origin, $request, $ip) {
            $review = ProductReview::where('order_type', $order['type'])->where('order_id', $order['id'])->where('product_id', $productId)->lockForUpdate()->first();
            if ($review && ! $review->isEditableByCustomer()) {
                return null;
            }
            $isNew = ! $review;
            $review ??= new ProductReview([
                'product_id' => $productId, 'order_type' => $order['type'], 'order_id' => $order['id'], 'order_item_id' => $item['item_id'],
                'origin' => $origin, 'status' => ProductReview::ST_PENDING,
            ]);
            $review->fill([
                'rating' => (int) $data['rating'],
                'title' => self::clean($data['title'] ?? null, 120),
                'body' => self::clean($data['body'] ?? null, 2000),
                'display_name' => self::clean($displayName, 60) ?: 'Cliente',
                'consent_at' => now(),
                'customer_id' => $order['customer_id'] ?: $review->customer_id,
                'review_request_id' => $request?->id ?? $review->review_request_id,
                'submitted_ip' => $ip,
            ]);
            $review->save();

            $remove = array_map('intval', (array) ($data['remove_photos'] ?? []));
            if ($remove) {
                $review->photos()->whereIn('id', $remove)->get()->each(fn ($p) => self::deletePhoto($p));
            }
            $have = $review->photos()->count();
            $sort = (int) $review->photos()->max('sort');
            foreach ((array) ($data['photos'] ?? []) as $file) {
                if ($have >= self::MAX_PHOTOS) {
                    break;
                }
                if ($file instanceof UploadedFile && $file->isValid()) {
                    self::storePhoto($review, $file, ++$sort);
                    $have++;
                }
            }

            self::log($isNew ? 'enviada' : 'editada', $review, $request, ($isNew ? 'El cliente envió la reseña' : 'El cliente cambió su reseña') . ' (' . $review->rating . ' ★, ' . ($origin === 'cuenta' ? 'Mi cuenta' : 'enlace del pedido') . ')');

            return $review;
        });
        if ($review?->wasRecentlyCreated) {
            app(NotificationService::class)->notifyProductReview($review, (string) $item['name']);
        }

        return $review;
    }

    private static function clean(?string $s, int $max): ?string
    {
        $s = trim(strip_tags((string) $s));
        $s = preg_replace("/[ \t]+/u", ' ', $s);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    // ── Moderación ────────────────────────────────────────────────────────────

    /**
     * Cambia el estado (publicada / rechazada / oculta / pendiente) y/o la respuesta pública. El texto del cliente no se
     * toca. Rechazar u ocultar exige motivo. Devuelve el mensaje de error o null.
     */
    public static function moderate(ProductReview $r, ?string $status, ?string $motivo, ?string $reply, bool $touchReply, ?int $userId): ?string
    {
        if ($status !== null && ! isset(ProductReview::STATUSES[$status])) {
            return 'Estado no válido.';
        }
        if (in_array($status, [ProductReview::ST_REJECTED, ProductReview::ST_HIDDEN], true) && ! isset(self::MOTIVOS[$motivo ?? ''])) {
            return 'Elige el motivo para rechazar u ocultar la reseña.';
        }
        if ($touchReply) {
            $reply = trim((string) $reply);
            $reply = $reply === '' ? null : mb_substr($reply, 0, 2000);
            if ($reply !== $r->reply) {
                $r->reply = $reply;
                $r->replied_at = $reply ? now() : null;
                $r->replied_by_user_id = $reply ? $userId : null;
                self::log($reply ? 'respondida' : 'respuesta-quitada', $r, null, $reply ? 'Respuesta pública: ' . $reply : 'Quitó la respuesta pública', $userId);
            }
        }
        if ($status !== null && $status !== $r->status) {
            $r->status = $status;
            $r->status_reason = in_array($status, [ProductReview::ST_REJECTED, ProductReview::ST_HIDDEN], true) ? $motivo : null;
            $r->moderated_at = now();
            $r->moderated_by_user_id = $userId;
            if ($status === ProductReview::ST_PUBLISHED && ! $r->published_at) {
                $r->published_at = now();
            }
            $verb = ['publicada' => 'Aprobó y publicó la reseña', 'rechazada' => 'Rechazó la reseña', 'oculta' => 'Ocultó la reseña', 'pendiente' => 'Regresó la reseña a pendiente'][$status];
            self::log($status, $r, null, $verb . ($r->status_reason ? ' · ' . self::MOTIVOS[$r->status_reason] : ''), $userId);
        }
        $r->save();
        self::forgetProduct($r->product_id);

        return null;
    }

    // ── Tienda: resumen del producto ──────────────────────────────────────────

    public static function forgetProduct(int $productId): void
    {
        Cache::forget('product_reviews.summary.' . $productId);
    }

    /** Resumen publicado: count, avg (1 decimal), dist [5..1 => n], photos (total). null sin reseñas publicadas. */
    public static function summary(int $productId): ?array
    {
        if (! self::supported()) {
            return null;
        }
        $rows = ProductReview::published()->where('product_id', $productId)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $count = (int) $rows->sum();
        if ($count === 0) {
            return null;
        }
        $dist = [];
        $sum = 0;
        foreach ([5, 4, 3, 2, 1] as $s) {
            $dist[$s] = (int) ($rows[$s] ?? 0);
            $sum += $s * $dist[$s];
        }

        return ['count' => $count, 'avg' => round($sum / $count, 1), 'dist' => $dist];
    }

    /** Datos de una reseña publicada para la tienda (sin correo, teléfono ni nombre completo). */
    public static function publicReview(ProductReview $r): array
    {
        return [
            'id' => $r->id,
            'rating' => (int) $r->rating,
            'title' => (string) $r->title,
            'body' => (string) $r->body,
            'name' => $r->display_name,
            'date' => SapDate::d($r->published_at ?: $r->created_at),
            'iso' => optional($r->published_at ?: $r->created_at)->toDateString(),
            'reply' => $r->reply,
            'photos' => $r->photos->map(fn ($p) => ['id' => $p->id, 'url' => $p->url()])->values()->all(),
        ];
    }

    /** Página de reseñas publicadas de un producto (la más reciente arriba). */
    public static function publishedPage(int $productId, int $page = 1, int $per = 5): array
    {
        $q = ProductReview::published()->where('product_id', $productId)->with('photos');
        $total = (clone $q)->count();
        $items = $q->orderByDesc('published_at')->orderByDesc('id')->skip(max(0, $page - 1) * $per)->take($per)->get();

        return ['items' => $items->map(fn ($r) => self::publicReview($r))->all(), 'total' => $total, 'page' => $page, 'more' => $page * $per < $total];
    }

    /** Tira «Fotos de clientes»: fotos de reseñas publicadas. */
    public static function publishedPhotos(int $productId, int $limit = 12): array
    {
        $reviews = ProductReview::published()->where('product_id', $productId)->whereHas('photos')->with('photos')
            ->orderByDesc('published_at')->orderByDesc('id')->get();
        $out = [];
        $total = 0;
        foreach ($reviews as $r) {
            foreach ($r->photos as $p) {
                $total++;
                if (count($out) < $limit) {
                    $out[] = ['url' => $p->url(), 'review' => $r->id];
                }
            }
        }

        return ['items' => $out, 'total' => $total, 'reviews' => $reviews->map(fn ($r) => self::publicReview($r))->keyBy('id')->all()];
    }

    // ── Cuenta: «Mis compras» ─────────────────────────────────────────────────

    /** Productos entregados de los pedidos del cliente, con su reseña si ya la escribió. */
    public static function purchasesFor(Customer $customer, int $limit = 60): Collection
    {
        if (! self::supported()) {
            return collect();
        }
        $rows = collect();
        $orders = collect();
        foreach (StoreOrder::where('customer_id', $customer->id)->where('status', 'entregado')->orderByDesc('id')->limit($limit)->pluck('id') as $id) {
            $orders->push(['store', $id]);
        }
        $salesIds = SalesOrder::where('customer_id', $customer->id)->whereHas('items', fn ($q) => $q->where('quantity_delivered', '>', 0))->orderByDesc('id')->limit($limit)->pluck('id');
        foreach ($salesIds as $id) {
            $orders->push(['sales', $id]);
        }
        foreach ($orders as [$type, $id]) {
            $o = self::order($type, $id);
            if (! $o) {
                continue;
            }
            foreach (collect($o['items'])->where('delivered', true)->unique('product_id') as $it) {
                $rows->push($it + ['order_type' => $type, 'order_id' => $o['id'], 'order_number' => $o['number']]);
            }
        }
        if ($rows->isEmpty()) {
            return $rows;
        }
        $reviews = ProductReview::where(function ($q) use ($rows) {
            foreach ($rows->groupBy('order_type') as $type => $list) {
                $q->orWhere(fn ($w) => $w->where('order_type', $type)->whereIn('order_id', $list->pluck('order_id')->unique()));
            }
        })->get()->keyBy(fn ($r) => $r->order_type . ':' . $r->order_id . ':' . $r->product_id);

        return $rows->map(fn ($r) => $r + ['review' => $reviews[$r['order_type'] . ':' . $r['order_id'] . ':' . $r['product_id']] ?? null])
            ->sortByDesc(fn ($r) => optional($r['delivered_at'])->timestamp ?? 0)->values()->take($limit);
    }
}

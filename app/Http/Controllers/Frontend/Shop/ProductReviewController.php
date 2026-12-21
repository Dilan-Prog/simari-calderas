<?php

namespace App\Http\Controllers\Frontend\Shop;

use App\Http\Controllers\Controller;
use App\Models\ProductReview;
use App\Models\Products;
use App\Models\ReviewRequest;
use App\Support\ProductReviews;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Reseñas de productos en la tienda:
 *  - /r/{token}: página pública sin iniciar sesión (diseño 4-enlace) para calificar los productos de un pedido; se puede
 *    cambiar mientras no se publique. Enlace vencido o ya usado → página amable. Límite de envíos + honeypot.
 *  - /cuenta/calificar/{type}/{order}/{product}: el mismo formulario desde «Mis compras» (origen «Cuenta»).
 *  - /producto/{slug}/opiniones: página siguiente de opiniones publicadas («Ver todas»).
 */
class ProductReviewController extends Controller
{
    // ── Enlace del pedido ────────────────────────────────────────────────────

    public function link(string $token)
    {
        [$req, $order, $error] = $this->resolve($token);
        if ($error) {
            return $error;
        }
        if (! $req->opened_at) {
            $req->forceFill(['opened_at' => now()])->save();
        }
        $products = $this->products($order, $this->requestedIds($req, $order));
        if ($products->every(fn ($p) => $p['review'] && ! $p['editable'])) {
            return $this->message('¡Gracias por tu opinión!', 'Ya recibimos y revisamos tu opinión de este pedido. Puedes verla en la página del producto cuando esté publicada.', 200, $products);
        }
        $name = $req->contact_name ?: ($order['contact']['name'] ?? '');

        return view('frontend.shop.reviews.form', [
            'heading' => '¿Cómo te fue con tu compra' . (($f = ProductReviews::firstName($name)) ? ', ' . $f : '') . '?',
            'sub' => 'Pedido ' . ProductReviews::orderLabel($order['number']) . ($order['delivered_at'] ? ' · entregado el ' . SapDate::d($order['delivered_at']) : '') . '. Tu opinión ayuda a otros clientes a elegir su equipo. Te toma 1 minuto.',
            'products' => $products,
            'displayName' => $products->pluck('review')->filter()->first()?->display_name ?: ProductReviews::shortName($name),
            'action' => route('reviews.link.submit', $req->token),
            'footer' => 'Enlace personal de tu pedido · vence el ' . SapDate::d($req->expires_at) . ' · puedes cambiar tu opinión mientras no se publique.',
            'back' => null,
        ]);
    }

    public function submitLink(Request $request, string $token): RedirectResponse
    {
        [$req, $order, $error] = $this->resolve($token);
        if ($error) {
            return redirect()->route('reviews.link', $token);
        }
        if ($this->isBot($request)) {
            return redirect()->route('reviews.link', $token)->with('review_status', 'thanks');
        }
        $saved = $this->save($request, $order, $this->requestedIds($req, $order), 'enlace', $req);

        return redirect()->route('reviews.link', $token)->with('review_status', $saved ? 'thanks' : 'locked');
    }

    /** [request, order, respuesta de error]: enlace inexistente, vencido o del pedido que ya no existe. */
    private function resolve(string $token): array
    {
        if (! ProductReviews::supported()) {
            return [null, null, $this->message('Enlace no disponible', 'Las opiniones de productos todavía no están activas. Inténtalo más tarde.', 404)];
        }
        $req = ReviewRequest::where('token', $token)->first();
        if (! $req) {
            return [null, null, $this->message('Este enlace no existe', 'Revisa que el enlace esté completo o pídenos uno nuevo por WhatsApp.', 404)];
        }
        if ($req->isExpired()) {
            return [$req, null, $this->message('Este enlace ya venció', 'Los enlaces para opinar duran 90 días. Si quieres calificar tu compra, escríbenos y te mandamos uno nuevo, o hazlo desde «Mis compras» en tu cuenta.', 410)];
        }
        $order = ProductReviews::order($req->order_type, (int) $req->order_id);
        if (! $order || ! $order['items']) {
            return [$req, null, $this->message('Este enlace ya no está disponible', 'No encontramos el pedido de este enlace. Escríbenos y lo revisamos.', 404)];
        }

        return [$req, $order, null];
    }

    private function requestedIds(ReviewRequest $req, array $order): array
    {
        $all = collect($order['items'])->pluck('product_id')->unique()->values()->all();
        $ids = array_values(array_intersect(array_map('intval', (array) $req->product_ids), $all));

        return $ids ?: $all;
    }

    // ── Desde «Mis compras» ──────────────────────────────────────────────────

    public function rate(string $type, int $order, int $product)
    {
        $o = $this->ownedDelivered($type, $order, $product);
        $products = $this->products($o, [$product]);
        $customer = Auth::guard('customer')->user();

        return view('frontend.shop.reviews.form', [
            'heading' => 'Califica tu compra',
            'sub' => 'Pedido ' . ProductReviews::orderLabel($o['number']) . ($o['delivered_at'] ? ' · entregado el ' . SapDate::d($o['delivered_at']) : '') . '. Tu opinión aparece en la tienda como «Compra verificada» cuando la aprobamos.',
            'products' => $products,
            'displayName' => $products->first()['review']?->display_name ?: ProductReviews::shortName($customer->first_name . ' ' . $customer->last_name),
            'action' => route('shop.reviews.rate.store', [$type, $order, $product]),
            'footer' => 'Puedes cambiar tu opinión mientras no se publique.',
            'back' => route('shop.account') . '#compras',
        ]);
    }

    public function submitRate(Request $request, string $type, int $order, int $product): RedirectResponse
    {
        $o = $this->ownedDelivered($type, $order, $product);
        if ($this->isBot($request)) {
            return redirect(route('shop.account') . '#compras');
        }
        $saved = $this->save($request, $o, [$product], 'cuenta', null);

        return redirect(route('shop.account') . '#compras')->with('status', $saved
            ? '¡Gracias! Recibimos tu opinión; la publicamos en cuanto la revisemos.'
            : 'Tu opinión ya fue revisada y no se puede cambiar.');
    }

    private function ownedDelivered(string $type, int $order, int $product): array
    {
        abort_unless(ProductReviews::supported() && in_array($type, ProductReviews::ORDER_TYPES, true), 404);
        $o = ProductReviews::order($type, $order);
        $customer = Auth::guard('customer')->user();
        abort_unless($o && $customer && (int) $o['customer_id'] === (int) $customer->id, 404);
        $item = collect($o['items'])->firstWhere('product_id', $product);
        abort_unless($item && $item['delivered'], 404);

        return $o;
    }

    // ── Compartido ───────────────────────────────────────────────────────────

    /** Productos a calificar con su reseña (si ya existe) y si todavía se puede cambiar. */
    private function products(array $order, array $ids)
    {
        $reviews = ProductReview::with('photos')->where('order_type', $order['type'])->where('order_id', $order['id'])->whereIn('product_id', $ids)->get()->keyBy('product_id');

        return collect($order['items'])->whereIn('product_id', $ids)->unique('product_id')->map(fn ($i) => $i + [
            'review' => $reviews[$i['product_id']] ?? null,
            'editable' => ! isset($reviews[$i['product_id']]) || $reviews[$i['product_id']]->isEditableByCustomer(),
        ])->values();
    }

    /** Honeypot: el campo «website» va oculto; si llega con texto es un robot. */
    private function isBot(Request $request): bool
    {
        return filled($request->input('website'));
    }

    /** Valida y guarda. true si se guardó al menos una; false si todas ya estaban moderadas. */
    private function save(Request $request, array $order, array $ids, string $origin, ?ReviewRequest $req): bool
    {
        $rules = [
            'display_name' => ['required', 'string', 'max:60'],
            'consent' => ['accepted'],
            'reviews' => ['required', 'array'],
        ];
        $messages = [
            'display_name.required' => 'Escribe el nombre que se mostrará.',
            'consent.accepted' => 'Para publicar tu opinión necesitamos tu autorización (Aviso de privacidad).',
            'reviews.required' => 'Califica al menos un producto con las estrellas.',
        ];
        foreach ($ids as $pid) {
            $rules["reviews.$pid.rating"] = ['nullable', 'integer', 'between:1,5'];
            $rules["reviews.$pid.title"] = ['nullable', 'string', 'max:120'];
            $rules["reviews.$pid.body"] = ['nullable', 'string', 'max:2000'];
            $rules["reviews.$pid.photos"] = ['nullable', 'array', 'max:' . ProductReviews::MAX_PHOTOS];
            $rules["reviews.$pid.photos.*"] = ProductReviews::photoRules();
            $rules["reviews.$pid.remove_photos"] = ['nullable', 'array'];
            $rules["reviews.$pid.remove_photos.*"] = ['integer'];
            $messages["reviews.$pid.photos.max"] = 'Puedes subir hasta ' . ProductReviews::MAX_PHOTOS . ' fotos por producto.';
            $messages["reviews.$pid.photos.*.image"] = 'Las fotos deben ser imágenes JPG, PNG o WEBP.';
            $messages["reviews.$pid.photos.*.mimes"] = 'Las fotos deben ser imágenes JPG, PNG o WEBP.';
            $messages["reviews.$pid.photos.*.max"] = 'Cada foto puede pesar hasta ' . (ProductReviews::MAX_PHOTO_KB / 1024) . ' MB.';
            $messages["reviews.$pid.title.max"] = 'El título admite hasta 120 caracteres.';
            $messages["reviews.$pid.body.max"] = 'El comentario admite hasta 2,000 caracteres.';
        }
        $data = $request->validate($rules, $messages);

        $rated = [];
        $errors = [];
        foreach ($ids as $pid) {
            $r = $data['reviews'][$pid] ?? [];
            $hasContent = filled($r['title'] ?? null) || filled($r['body'] ?? null) || ! empty($r['photos']);
            if (! empty($r['rating'])) {
                $rated[$pid] = $r;
            } elseif ($hasContent) {
                $errors["reviews.$pid.rating"] = 'Elige las estrellas de este producto.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (! $rated) {
            throw ValidationException::withMessages(['reviews' => 'Califica al menos un producto con las estrellas.']);
        }
        $saved = 0;
        foreach ($rated as $pid => $r) {
            if (ProductReviews::submit($order, (int) $pid, $r, $data['display_name'], $origin, $req, $request->ip())) {
                $saved++;
            }
        }

        return $saved > 0;
    }

    private function message(string $title, string $text, int $status = 200, $products = null)
    {
        return response()->view('frontend.shop.reviews.message', ['title' => $title, 'text' => $text, 'products' => $products], $status);
    }

    // ── Ficha del producto: «Ver todas» ──────────────────────────────────────

    public function productPage(Request $request, string $slug): JsonResponse
    {
        abort_unless(ProductReviews::supported(), 404);
        $product = Products::where('slug', $slug)->where('is_active', true)->firstOrFail();

        return response()->json(ProductReviews::publishedPage($product->id, max(1, (int) $request->query('page', 1)), 5));
    }
}

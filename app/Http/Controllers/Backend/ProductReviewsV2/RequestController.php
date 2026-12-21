<?php

namespace App\Http\Controllers\Backend\ProductReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\CustomerContact;
use App\Models\ProductReview;
use App\Models\ReviewEvent;
use App\Models\ReviewRequest;
use App\Support\LogisticsV2\Grid;
use App\Support\ProductReviews;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Pedir reseña» desde el pedido (diseño 3-pedir): productos a calificar, contacto, plantilla y mensaje. Genera (o
 * reusa, mientras no venza) el enlace único /r/{token} del pedido, válido 90 días. Los botones abren WhatsApp (wa.me
 * con el texto, en otra pestaña), el correo (mailto:) o copian el enlace; cada envío queda en el historial.
 * Permiso: orders,edit (pedido de la tienda) o sales-orders,edit (requisición).
 */
class RequestController extends Controller
{
    private function guard(Request $request, string $type): void
    {
        abort_unless(ProductReviews::supported(), 404);
        abort_unless($request->user()?->hasPermission(ProductReviews::orderPermission($type), 'edit'), 403);
    }

    public function prepare(Request $request, string $type, int $order): JsonResponse
    {
        $this->guard($request, $type);
        $o = ProductReviews::order($type, $order);
        abort_unless($o, 404);

        $active = ReviewRequest::where('order_type', $type)->where('order_id', $order)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->first();
        $token = $active?->token ?? ReviewRequest::newToken();
        $url = route('reviews.link', $token);
        $reviewed = ProductReview::where('order_type', $type)->where('order_id', $order)->get()->keyBy('product_id');
        $chosen = $active?->product_ids ? array_map('intval', $active->product_ids) : null;

        $items = collect($o['items'])->unique('product_id')->map(fn ($i) => [
            'product_id' => $i['product_id'], 'name' => $i['name'], 'sku' => $i['sku'],
            'qty' => rtrim(rtrim(number_format($i['qty'], 2), '0'), '.') . ' ' . $i['unit'],
            'delivered' => $i['delivered'],
            'review' => isset($reviewed[$i['product_id']]) ? $reviewed[$i['product_id']]->statusLabel() . ' · ' . $reviewed[$i['product_id']]->rating . ' ★' : null,
            'checked' => ! isset($reviewed[$i['product_id']]) && ($chosen !== null ? in_array($i['product_id'], $chosen, true) : ($i['delivered'] && ! preg_match('/^SERV/i', (string) $i['sku']))),
        ])->values();

        $contacts = collect([$o['contact']]);
        if ($o['customer_id']) {
            foreach (CustomerContact::where('customer_id', $o['customer_id'])->orderByDesc('is_primary')->orderBy('sort_order')->get() as $c) {
                $contacts->push(['name' => $c->name, 'email' => $c->email, 'phone' => $c->phone]);
            }
        }
        $contacts = $contacts->filter(fn ($c) => filled($c['name']) || filled($c['email']) || filled($c['phone']))
            ->unique(fn ($c) => mb_strtolower(($c['name'] ?? '') . '|' . ($c['email'] ?? '') . '|' . ($c['phone'] ?? '')))
            ->values()->map(fn ($c, $i) => $c + [
                'key' => (string) $i,
                'label' => trim(($c['name'] ?: 'Sin nombre') . ($c['phone'] ? ' · ' . ProductReviews::maskPhone($c['phone']) : ($c['email'] ? ' · ' . ProductReviews::maskEmail($c['email']) : ''))),
            ]);

        $first = ProductReviews::firstName($contacts->first()['name'] ?? '');
        $product = (string) ($items->firstWhere('checked', true)['name'] ?? $items->first()['name'] ?? 'equipo');
        $templates = collect(ProductReviews::TEMPLATES)->map(fn ($t, $k) => [
            'key' => $k, 'label' => $t[0],
            'text' => ProductReviews::renderTemplate($t[1], ['nombre' => $first ?: 'hola', 'producto' => $product, 'pedido' => ProductReviews::orderLabel($o['number']), 'enlace' => $url]),
        ])->values();

        $history = ReviewRequest::where('order_type', $type)->where('order_id', $order)->pluck('id');
        $events = $history->isEmpty() ? collect() : ReviewEvent::whereIn('review_request_id', $history)->where('event', 'pedida')->with('user')
            ->orderByDesc('created_at')->limit(8)->get()->map(fn ($e) => SapDate::dt($e->created_at) . ' · ' . ($e->user ? Grid::userName($e->user) : '—') . ' ' . lcfirst((string) $e->detail));

        return response()->json([
            'order' => ['type' => $type, 'id' => $o['id'], 'number' => ProductReviews::orderLabel($o['number']), 'delivered' => $o['delivered'],
                'delivered_at' => $o['delivered_at'] ? SapDate::d($o['delivered_at']) : null, 'cancelled' => $o['cancelled']],
            'token' => $token, 'url' => $url, 'existing' => (bool) $active,
            'expires' => SapDate::d($active?->expires_at ?? now()->addDays(ReviewRequest::VALID_DAYS)),
            'items' => $items, 'contacts' => $contacts, 'templates' => $templates,
            'template' => $active?->template ?? 'entrega', 'message' => $active?->message,
            'history' => $events->values(),
            'store' => route('admin.product-reviews.request.store', [$type, $order]),
        ]);
    }

    public function store(Request $request, string $type, int $order): JsonResponse
    {
        $this->guard($request, $type);
        $o = ProductReviews::order($type, $order);
        abort_unless($o, 404);
        $ids = collect($o['items'])->pluck('product_id')->all();
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4}-[A-Za-z0-9]{6}$/'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', Rule::in($ids)],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'template' => ['nullable', 'string', Rule::in(array_keys(ProductReviews::TEMPLATES))],
            'message' => ['required', 'string', 'max:1000'],
            'channel' => ['required', 'in:whatsapp,correo,copiar'],
        ], [
            'product_ids.required' => 'Elige al menos un producto a calificar.',
            'product_ids.min' => 'Elige al menos un producto a calificar.',
            'product_ids.*.in' => 'Ese producto no es de este pedido.',
            'message.required' => 'Escribe el mensaje para el cliente.',
            'contact_email.email' => 'El correo del contacto no es válido.',
        ]);
        if ($data['channel'] === 'correo' && ! filled($data['contact_email'] ?? null)) {
            return response()->json(['message' => 'El contacto no tiene correo: elige otro o envíalo por WhatsApp.', 'errors' => ['contact_email' => ['El contacto no tiene correo.']]], 422);
        }

        $req = ReviewRequest::where('token', $data['token'])->first();
        if ($req && ($req->order_type !== $type || (int) $req->order_id !== $order)) {
            return response()->json(['message' => 'El enlace no corresponde a este pedido. Vuelve a abrir «Pedir reseña».'], 422);
        }
        if ($req && $req->isExpired()) {
            return response()->json(['message' => 'El enlace ya venció. Vuelve a abrir «Pedir reseña» para generar uno nuevo.'], 422);
        }
        $req ??= new ReviewRequest([
            'token' => $data['token'], 'order_type' => $type, 'order_id' => $order, 'created_by_user_id' => $request->user()?->id,
            'expires_at' => now()->addDays(ReviewRequest::VALID_DAYS),
        ]);
        $req->fill([
            'customer_id' => $o['customer_id'],
            'contact_name' => $data['contact_name'] ?? null, 'contact_email' => $data['contact_email'] ?? null, 'contact_phone' => $data['contact_phone'] ?? null,
            'product_ids' => array_values(array_unique(array_map('intval', $data['product_ids']))),
            'template' => $data['template'] ?? null, 'message' => $data['message'], 'channel' => $data['channel'],
            'sent_count' => (int) $req->sent_count + 1, 'last_sent_at' => now(),
        ]);
        $req->save();

        $how = ['whatsapp' => 'por WhatsApp', 'correo' => 'por correo', 'copiar' => 'copiando el enlace'][$data['channel']];
        ProductReviews::log('pedida', null, $req, 'Pidió la reseña ' . $how . ' (' . count($req->product_ids) . ' ' . (count($req->product_ids) === 1 ? 'producto' : 'productos') . ')', $request->user()?->id);

        $msg = $data['message'];
        $phone = ProductReviews::waPhone($data['contact_phone'] ?? null);
        $wa = 'https://wa.me/' . ($phone ?: '') . '?text=' . rawurlencode($msg);
        $subject = 'Tu opinión sobre tu compra ' . ProductReviews::orderLabel($o['number']) . ' · Equiterm';
        $mailto = 'mailto:' . rawurlencode((string) ($data['contact_email'] ?? '')) . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($msg);

        return response()->json([
            'ok' => true, 'url' => $req->url(), 'wa_url' => $wa, 'mailto' => $mailto,
            'message' => ['whatsapp' => 'Se abrió WhatsApp con el mensaje. Queda en el historial del pedido.', 'correo' => 'Se abrió tu correo con el mensaje. Queda en el historial del pedido.',
                'copiar' => 'Enlace copiado. Queda en el historial del pedido.'][$data['channel']],
        ]);
    }
}

<?php

namespace App\Http\Controllers\Backend\ProductReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\ProductReview;
use App\Support\LogisticsV2\Grid;
use App\Support\ProductReviews;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reseñas de productos — Ficha de una reseña (ficha compartida de Logística v2). El contenido del cliente (estrellas,
 * título, comentario, fotos) es de solo lectura: solo se aprueba y publica, rechaza u oculta (con motivo) y se responde
 * en público como «Equiterm Industries». Paneles: Cliente, Compra, Producto en la tienda e Historial.
 */
class FichaController extends Controller
{
    public function show(int $review)
    {
        abort_unless(ProductReviews::supported(), 404);
        $r = ProductReview::with(['product', 'customer', 'photos', 'events.user', 'request'])->findOrFail($review);
        AdminNotification::markSubjectRead(auth()->id(), 'review', $r->id);

        return $this->render($r);
    }

    /** estado (publicada|rechazada|oculta|pendiente), motivo, reply. El texto del cliente no se recibe ni se cambia. */
    public function moderate(Request $request, int $review): JsonResponse
    {
        abort_unless(ProductReviews::supported(), 404);
        $r = ProductReview::findOrFail($review);
        $data = $request->validate([
            'estado' => ['nullable', 'in:pendiente,publicada,rechazada,oculta'],
            'motivo' => ['nullable', 'string', 'max:30'],
            'reply' => ['nullable', 'string', 'max:2000'],
        ], ['reply.max' => 'La respuesta admite hasta 2,000 caracteres.']);
        $err = ProductReviews::moderate($r, $data['estado'] ?? null, $data['motivo'] ?? null, $data['reply'] ?? null, $request->has('reply'), $request->user()?->id);
        if ($err) {
            return response()->json(['message' => $err, 'errors' => ['motivo' => [$err]]], 422);
        }
        $msg = match ($data['estado'] ?? null) {
            'publicada' => 'Reseña aprobada y publicada en la tienda.',
            'rechazada' => 'Reseña rechazada: no se publica.',
            'oculta' => 'Reseña oculta: ya no se ve en la tienda.',
            'pendiente' => 'Reseña regresada a pendiente.',
            default => 'Respuesta guardada.',
        };

        return response()->json(['ok' => true, 'message' => $msg, 'redirect' => route('admin.product-reviews.show', $r->id)]);
    }

    private function render(ProductReview $r)
    {
        $index = route('admin.product-reviews.index');
        $order = ProductReviews::order($r->order_type, (int) $r->order_id);
        $item = $order ? collect($order['items'])->firstWhere('product_id', (int) $r->product_id) : null;
        $orderUrl = ListController::orderUrl($r);
        $storeUrl = $r->product?->slug ? route('product.show', $r->product->slug) . '#opiniones' : null;
        $canEdit = Grid::can('products', 'edit');
        $number = ProductReviews::orderLabel($order['number'] ?? null);

        $actions = [
            ['id' => 'rv-publish', 'label' => 'Aprobar y publicar', 'icon' => 'check', 'group' => 1, 'primary' => true, 'permission' => ['products', 'edit'],
                'enabled' => ! $r->isPublished(), 'tooltip' => 'Aprobar y publicar en la tienda'],
            ['id' => 'rv-reject', 'label' => 'Rechazar', 'icon' => 'close', 'group' => 1, 'permission' => ['products', 'edit'],
                'enabled' => $r->status !== ProductReview::ST_REJECTED, 'tooltip' => 'Rechazar: no se publica (elige el motivo)'],
            ['id' => 'rv-hide', 'label' => 'Ocultar', 'icon' => 'eye-off', 'group' => 1, 'permission' => ['products', 'edit'],
                'enabled' => $r->status !== ProductReview::ST_HIDDEN, 'tooltip' => 'Ocultar: deja de verse en la tienda (elige el motivo)'],
            ['id' => 'rv-reply', 'label' => 'Guardar respuesta', 'icon' => 'save', 'group' => 2, 'permission' => ['products', 'edit'], 'shortcut' => 'Ctrl+S',
                'tooltip' => 'Guardar la respuesta pública de Equiterm'],
            ['id' => 'rv-order', 'label' => 'Ver pedido', 'icon' => 'external', 'group' => 3, 'href' => $orderUrl, 'enabled' => (bool) $orderUrl, 'tooltip' => 'Abrir el pedido de la compra'],
            ['id' => 'rv-store', 'label' => 'Ver en la tienda', 'icon' => 'external', 'group' => 3, 'enabled' => $r->isPublished() && $storeUrl, 'tooltip' => $r->isPublished() ? 'Abrir la ficha del producto en la tienda' : 'Se ve en la tienda cuando esté publicada'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ];

        $summary = ProductReviews::summary((int) $r->product_id);
        $after = null;
        if (! $r->isPublished()) {
            $c = ($summary['count'] ?? 0) + 1;
            $after = number_format((($summary['avg'] ?? 0) * ($summary['count'] ?? 0) + $r->rating) / $c, 1) . ' de 5 · ' . $c;
        }
        $customerName = $r->customer ? trim($r->customer->first_name . ' ' . $r->customer->last_name) ?: (string) $r->customer->company : ($order['contact']['name'] ?? '—');
        $history = $r->events->map(fn ($e) => [SapDate::dt($e->created_at), $e->user ? Grid::userName($e->user) : 'Cliente', (string) $e->detail,
            ['publicada' => '#15803d', 'rechazada' => '#b91c1c', 'oculta' => '#6b7280', 'enviada' => '#1d4ed8', 'editada' => '#1d4ed8', 'respondida' => '#c2410c'][$e->event] ?? '#9ca3af'])->all();
        if ($r->request) {
            $req = $r->request->events()->where('event', 'pedida')->with('user')->orderByDesc('created_at')->get();
            foreach ($req as $e) {
                $history[] = [SapDate::dt($e->created_at), $e->user ? Grid::userName($e->user) : '—', (string) $e->detail, '#a16207'];
            }
        }

        $f = [
            'mode' => 'ver',
            'section' => 'Ecommerce',
            'title' => 'Reseña #R-' . str_pad((string) $r->id, 4, '0', STR_PAD_LEFT),
            'crumb' => 'Reseñas de productos',
            'indexUrl' => $index,
            'classic' => null,
            'actions' => $actions,
            'pageKey' => 'product-reviews-ficha',
            'tabs' => [['key' => 'general', 'label' => 'Reseña']],
            'head' => [
                'tint' => '#fff7e6', 'tileColor' => '#b45309', 'initials' => $r->rating . '★',
                'eyebrow' => 'RESEÑA DE PRODUCTO',
                'name' => 'Reseña de ' . ($r->product->name ?? 'producto'),
                'status' => [$r->statusLabel(), $r->statusTone()],
                'idLabel' => 'Pedido', 'id' => $number,
                'keys' => [['Cliente', $r->display_name], ['Origen', $r->origin === 'cuenta' ? 'Mi cuenta' : 'Enlace del pedido'], ['Fecha', SapDate::d($r->created_at)]],
                'chips' => [['CALIFICACIÓN', $r->rating . ' de 5', '#b45309'], ['FOTOS', (string) $r->photos->count()]],
            ],
            'panels' => 'admin.product-reviews.panels',
            'data' => [
                'r' => $r, 'canEdit' => $canEdit, 'number' => $number, 'item' => $item, 'order' => $order, 'summary' => $summary, 'after' => $after,
                'customerName' => $customerName, 'history' => $history, 'storeUrl' => $storeUrl,
                'moderateUrl' => route('admin.product-reviews.moderate', $r->id),
            ],
            'config' => [
                'mode' => 'ver', 'id' => $r->id, 'label' => 'Reseña #R-' . $r->id,
                'noun' => ['one' => 'reseña', 'many' => 'reseñas'],
                'indexUrl' => $index, 'showUrl' => route('admin.product-reviews.show', $r->id),
                'tabLabels' => ['general' => 'Reseña'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}

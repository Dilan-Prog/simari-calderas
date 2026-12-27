<?php

namespace App\Http\Controllers\Backend\AbandonedCartsV2;

use App\Models\Cart;
use App\Models\CartItem;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Carritos abandonados v2 — datos compartidos por la hoja, la ficha y Descartar (Ecommerce-abandoned-carts.dc.html).
 * Misma regla que la pantalla clásica: con artículos, sin convertir en orden, sin descartar y sin actividad desde hace
 * +2 h, +24 h, +3 días o +7 días. Con menos de 2 h el cliente puede seguir comprando: no se lista ni se descarta.
 * El token de recuperación y la sesión del cliente nunca se leen aquí (COLUMNS).
 */
class CartCatalog
{
    /** Antigüedad => [horas, texto, tono de la píldora]. */
    public const AGES = [
        'h2' => [2, '+2h', 'neu'],
        'h24' => [24, '+24h', 'neu'],
        'd3' => [72, '+3 días', 'warn'],
        'd7' => [168, '+7 días', 'bad'],
    ];

    public const MIN_HOURS = 2;

    public const COLUMNS = [
        'id', 'customer_id', 'visitor_uuid', 'contact_name', 'contact_email', 'contact_phone', 'last_activity_at',
        'checkout_started_at', 'converted_to_store_order_id', 'dismissed_at', 'created_at',
    ];

    /** Carritos abandonados; $f = filtros de campo (tipo, age). «reciente» = entre 2 y 24 horas. */
    public static function query(array $f = []): Builder
    {
        $age = $f['age'] ?? '';

        return Cart::query()
            ->whereHas('items')
            ->whereNull('dismissed_at')
            ->whereNull('converted_to_store_order_id')
            ->where('last_activity_at', '<', now()->subHours(self::AGES[$age][0] ?? self::MIN_HOURS))
            ->when($age === 'reciente', fn ($q) => $q->where('last_activity_at', '>=', now()->subHours(24)))
            ->when(($f['tipo'] ?? '') === 'carrito', fn ($q) => $q->whereNull('checkout_started_at'))
            ->when(($f['tipo'] ?? '') === 'checkout', fn ($q) => $q->whereNotNull('checkout_started_at'));
    }

    public static function rows(Request $request): Collection
    {
        $f = self::fieldFilters($request);
        $canEdit = Grid::can('abandoned-carts', 'edit');
        $value = CartItem::selectRaw('coalesce(sum(quantity * unit_price_snapshot), 0)')->whereColumn('cart_id', 'carts.id');

        $rows = self::query($f)->select(self::COLUMNS)->selectSub($value, 'items_value')
            ->withSum('items', 'quantity')->withExists('adVisit')->with('customer')
            ->orderByDesc('last_activity_at')->orderByDesc('id')->get()
            ->map(fn (Cart $c) => self::row($c, $canEdit));

        return Grid::search($rows, (string) ($f['q'] ?? ''));
    }

    public static function row(Cart $c, bool $canEdit): array
    {
        $who = self::contact($c);
        $age = self::age($c->last_activity_at);
        $show = route('admin.abandoned-carts-v2.show', $c->id);

        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show],
            ['id' => 'client', 'label' => 'Ver ficha de cliente', 'url' => $c->customer ? route('admin.clients.information', $c->customer_id) : null,
                'disabled' => $c->customer ? null : 'Es invitado: no tiene ficha']];
        if ($canEdit) {
            array_push($menu, ['id' => '-'], ['id' => 'dismiss', 'label' => 'Descartar', 'action' => 'status', 'danger' => true]);
        }

        return [
            'id' => $c->id,
            'name' => $who['name'],
            'sku' => '#' . $c->id,
            'folio' => '#' . $c->id,
            'acct' => $c->customer ? 'cuenta' : 'invitado',
            'acct_label' => $c->customer ? 'Cuenta' : 'Invitado',
            'acct_tone' => $c->customer ? 'info' : 'neu',
            'contact' => $who['email'] ?: ($who['phone'] ?: 'Sin datos de contacto'),
            'items' => (int) $c->items_sum_quantity,
            'value' => (float) $c->items_value,
            'last' => SapDate::dt($c->last_activity_at),
            'age' => $age,
            'age_label' => self::AGES[$age][1] ?? '—',
            'age_tone' => self::AGES[$age][2] ?? 'neu',
            'chk' => SapDate::dt($c->checkout_started_at, '—'),
            'email' => $who['email'] ?: '—',
            'phone' => $who['phone'] ?: '—',
            'url' => $show,
            'notes' => self::dismissNotes($c, (bool) $c->ad_visit_exists),
            'menu' => $menu,
            '_search' => implode(' ', ['#' . $c->id, $who['name'], $who['email'], $who['phone'], $c->customer?->company]),
            '_last' => $c->last_activity_at?->format('Y-m-d H:i:s'),
            '_chk' => $c->checkout_started_at?->format('Y-m-d H:i:s'),
        ];
    }

    /** Nombre, correo y teléfono: los de la cuenta o, si es invitado, los que dejó en el checkout. */
    public static function contact(Cart $c): array
    {
        $cu = $c->customer;
        $email = $cu?->email ?: $c->contact_email;
        $phone = $cu?->phone ?: $c->contact_phone;
        $name = $cu ? (trim($cu->first_name . ' ' . $cu->last_name) ?: trim((string) $cu->company)) : trim((string) $c->contact_name);

        return [
            'name' => $name ?: ($email || $phone ? 'Sin nombre aún' : 'Invitado'),
            'email' => (string) $email,
            'phone' => (string) $phone,
        ];
    }

    /** Rango de antigüedad (h2, h24, d3, d7) o '' si aún no cuenta como abandonado. */
    public static function age(?CarbonInterface $last): string
    {
        $out = '';
        foreach (self::AGES as $k => [$hours]) {
            if ($last && $last->lt(now()->subHours($hours))) {
                $out = $k;
            }
        }

        return $out;
    }

    /** Avisos del diálogo «Descartar» (M.eliminar.deps del diseño) con los datos reales del carrito. */
    public static function dismissNotes(Cart $c, bool $fromAd): array
    {
        return array_values(array_filter([
            $c->checkout_started_at ? 'Checkout iniciado el ' . SapDate::dt($c->checkout_started_at) . ' sin pagar' : null,
            'El cliente conserva el carrito en la tienda; solo deja de verse en esta lista',
            $fromAd ? 'Vino de un anuncio: se registra el evento «carrito abandonado» en Rastreo de Anuncios' : null,
        ]));
    }

    /** Configuración del diálogo «Descartar» (js/admin/sap/abandoned-carts.js), igual en la hoja y en la ficha. */
    public static function dialogConfig(): array
    {
        return [
            'dialog' => 'abandonedCartDismiss',
            'url' => route('admin.abandoned-carts-v2.dismiss'),
            'notes' => [
                'Los clientes conservan sus carritos en la tienda; solo dejan de verse en esta lista',
                'Si vinieron de un anuncio se registra el evento «carrito abandonado» en Rastreo de Anuncios',
            ],
            'note' => 'Descartar oculta el carrito de esta lista y no se puede deshacer desde aquí. Queda registrado en Auditoría.',
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'tipo', 'age']), fn ($v) => is_scalar($v) && $v !== '');
    }

    /** Indicadores con la antigüedad elegida, como en la pantalla clásica; al hacer clic la conservan. */
    public static function kpis(array $f): array
    {
        $age = array_intersect_key($f, ['age' => 1]);
        $count = fn (string $tipo) => number_format(self::query($age + ['tipo' => $tipo])->count());
        $value = CartItem::whereIn('cart_id', self::query($age)->select('carts.id'))->selectRaw('coalesce(sum(quantity * unit_price_snapshot), 0) as v')->value('v');

        return [
            ['key' => 'carritos', 'label' => 'Carritos abandonados', 'value' => $count('carrito'), 'desc' => 'Sin checkout iniciado', 'color' => '#6b7280', 'filter' => ['tipo' => 'carrito'] + $age],
            ['key' => 'checkouts', 'label' => 'Checkouts abandonados', 'value' => $count('checkout'), 'desc' => 'Capturaron sus datos', 'color' => '#a16207', 'filter' => ['tipo' => 'checkout'] + $age],
            ['key' => 'valor', 'label' => 'Valor potencial en riesgo', 'value' => Grid::money($value), 'desc' => 'Suma de artículos en carrito, sin IVA', 'color' => '#c2410c', 'filter' => $age ?: new \stdClass()],
        ];
    }
}

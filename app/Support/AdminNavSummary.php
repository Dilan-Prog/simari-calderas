<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Resumen de un módulo para la columna derecha de Directorios: qué es, 4 cifras clave y «Lo último»
 * (3 registros). Hay resumen propio para Productos, Cotizaciones, Negocios, Clientes, Bandeja de
 * leads (y sus dos inbox), Órdenes, Órdenes de producción e Inventario; el resto es genérico (solo
 * la descripción del registro). El controlador ya comprobó que el usuario ve el módulo.
 *
 * Cada consulta va protegida: si falta una tabla o columna, esa parte sale vacía en lugar de fallar.
 */
class AdminNavSummary
{
    /** Módulo (último segmento de la clave) → método. */
    private const SPECIFIC = [
        'products'          => 'products',
        'quotes'            => 'quotes',
        'deals'             => 'deals',
        'clients'           => 'clients',
        'leads-inbox'       => 'leads',
        'entrada'           => 'leads',
        'correo'            => 'leads',
        'orders'            => 'orders',
        'production-orders' => 'productionOrders',
        'inventory'         => 'inventory',
    ];

    public function build(User $user, array $module): array
    {
        $segments = explode('.', $module['key']);
        $leaf = end($segments);
        $method = self::SPECIFIC[$leaf] ?? null;
        // Los inbox de la Bandeja de leads cuelgan de ventas.leads-inbox.*
        if (in_array($leaf, ['entrada', 'correo'], true) && !in_array('leads-inbox', $segments, true)) {
            $method = null;
        }

        $data = ['figures' => [], 'latest' => []];
        if ($method) {
            try {
                $data = $this->{$method}($user, $leaf) + $data;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'title'       => trim(($module['section'] ?? '') . ' › ' . $module['label'], ' ›'),
            'description' => $module['summary'] ?? null,
            'figures'     => array_values($data['figures']),
            'latest'      => array_values(array_slice($data['latest'], 0, 3)),
            'url'         => $module['url'] ?? null,
        ];
    }

    // ───────────────────────── resúmenes propios ─────────────────────────

    private function products(User $user): array
    {
        if (!Schema::hasTable('products')) {
            return [];
        }
        $q = fn () => DB::table('products')->when(Schema::hasColumn('products', 'deleted_at'), fn ($w) => $w->whereNull('deleted_at'));
        $last = $q()->max('updated_at');

        $useV2 = SapUi::enabled($user) && Route::has('admin.products-v2.show');

        return [
            'figures' => [
                $this->fig('Productos', $this->n($q()->count())),
                $this->fig('Activos en tienda', $this->n($q()->where('is_active', 1)->where('publish_on_website', 1)->count()), 'ok'),
                $this->fig('Sin existencia', $this->n($q()->where('stock', '<=', 0)->count()), 'warn'),
                $this->fig('Última actualización', $last ? $this->when($last) : '—'),
            ],
            'latest' => $q()->orderByDesc('updated_at')->limit(3)->get(['id', 'name', 'sku', 'updated_at'])
                ->map(fn ($p) => [
                    'label' => $p->name,
                    'meta'  => trim(($p->sku ? $p->sku . ' · ' : '') . 'actualizado ' . $this->ago($p->updated_at)),
                    'url'   => $this->link($useV2 ? 'admin.products-v2.show' : 'admin.products.edit', ['id' => $p->id]),
                ])->all(),
        ];
    }

    private function quotes(User $user): array
    {
        if (!Schema::hasTable('quotes')) {
            return [];
        }
        $open = ['draft', 'sent'];
        $monthStart = now()->startOfMonth();

        return [
            'figures' => [
                $this->fig('Abiertas', $this->n(DB::table('quotes')->whereIn('status', $open)->count())),
                $this->fig('Enviadas este mes', $this->n(DB::table('quotes')->where('sent_at', '>=', $monthStart)->count()), 'info'),
                $this->fig('Monto en proceso', $this->money(DB::table('quotes')->whereIn('status', $open)->sum('total'))),
                $this->fig('Por vencer (7 días)', $this->n(DB::table('quotes')->whereIn('status', $open)
                    ->whereBetween('valid_until', [now()->startOfDay(), now()->addDays(7)->endOfDay()])->count()), 'warn'),
            ],
            'latest' => DB::table('quotes')->orderByDesc('updated_at')->limit(3)
                ->get(['id', 'quote_number', 'guest_company', 'guest_name', 'total', 'status', 'updated_at'])
                ->map(fn ($r) => [
                    'label' => trim(($r->quote_number ?: '#' . $r->id) . ' · ' . ($r->guest_company ?: $r->guest_name ?: 'Sin cliente'), ' ·'),
                    'meta'  => $this->money($r->total) . ' · ' . $this->quoteStatus($r->status) . ' · ' . $this->ago($r->updated_at),
                    'url'   => $this->link('admin.quotes.show', ['quote' => $r->id]),
                ])->all(),
        ];
    }

    private function deals(User $user): array
    {
        if (!Schema::hasTable('deals')) {
            return [];
        }
        $q = fn () => DB::table('deals')->whereNull('deleted_at');
        $stale = now()->subDays(14);

        return [
            'figures' => [
                $this->fig('Abiertos', $this->n($q()->where('status', 'open')->count())),
                $this->fig('Valor del pipeline', $this->money($q()->where('status', 'open')->sum('amount'))),
                $this->fig('Ganados este mes', $this->n($q()->where('status', 'won')->where('closed_at', '>=', now()->startOfMonth())->count()), 'ok'),
                $this->fig('Estancados +14 días', $this->n($q()->where('status', 'open')->where('updated_at', '<', $stale)->count()), 'bad'),
            ],
            'latest' => $q()->orderByDesc('updated_at')->limit(3)->get(['id', 'name', 'amount', 'status', 'updated_at'])
                ->map(fn ($r) => [
                    'label' => $r->name ?: 'Negocio #' . $r->id,
                    'meta'  => $this->money($r->amount) . ' · ' . (['open' => 'Abierto', 'won' => 'Ganado', 'lost' => 'Perdido'][$r->status] ?? $r->status) . ' · ' . $this->ago($r->updated_at),
                    'url'   => $this->link('admin.deals.show', ['deal' => $r->id]),
                ])->all(),
        ];
    }

    private function clients(User $user): array
    {
        if (!Schema::hasTable('customers')) {
            return [];
        }
        $canEdit = $user->hasPermission('clients', 'edit');

        return [
            'figures' => [
                $this->fig('Clientes', $this->n(DB::table('customers')->count())),
                $this->fig('Nuevos este mes', $this->n(DB::table('customers')->where('created_at', '>=', now()->startOfMonth())->count()), 'info'),
                $this->fig('Con acceso al portal', $this->n(Schema::hasColumn('customers', 'portal_access') ? DB::table('customers')->where('portal_access', 1)->count() : 0)),
                $this->fig('Nuevos esta semana', $this->n(DB::table('customers')->where('created_at', '>=', now()->startOfWeek())->count())),
            ],
            'latest' => DB::table('customers')->orderByDesc('updated_at')->limit(3)
                ->get(['id', 'first_name', 'last_name', 'company', 'created_at', 'updated_at'])
                ->map(fn ($r) => [
                    'label' => $r->company ?: trim($r->first_name . ' ' . $r->last_name) ?: 'Cliente #' . $r->id,
                    'meta'  => ($r->created_at == $r->updated_at ? 'Cliente nuevo · ' : 'Actualizado · ') . $this->ago($r->updated_at),
                    'url'   => $canEdit ? $this->link('admin.clients.edit', ['id' => $r->id]) : null,
                ])->all(),
        ];
    }

    private function leads(User $user, string $leaf): array
    {
        if (!Schema::hasTable('leads')) {
            return [];
        }
        $q = function () use ($leaf) {
            $query = DB::table('leads');
            if ($leaf === 'correo') {
                $query->where('source', 'email');
            } elseif ($leaf === 'entrada') {
                $query->where(fn ($w) => $w->whereNull('source')->orWhere('source', '!=', 'email'));
            }

            return $query;
        };

        return [
            'figures' => [
                $this->fig('Sin atender', $this->n($q()->where('status', 'nuevo')->whereNull('assigned_to')->count()), 'bad'),
                $this->fig('Leads hoy', $this->n($q()->where('created_at', '>=', now()->startOfDay())->count()), 'info'),
                $this->fig('Asignados a ti', $this->n($q()->where('assigned_to', $user->id)->whereIn('status', ['nuevo', 'contactado', 'calificado'])->count())),
                $this->fig('Convertidos este mes', $this->n($q()->where('status', 'convertido')->where('updated_at', '>=', now()->startOfMonth())->count()), 'ok'),
            ],
            'latest' => $q()->orderByDesc('created_at')->limit(3)->get(['id', 'contact_name', 'contact_company', 'source', 'created_at'])
                ->map(fn ($r) => [
                    'label' => $r->contact_company ?: $r->contact_name ?: 'Lead #' . $r->id,
                    'meta'  => trim(($r->source ? ucfirst($r->source) . ' · ' : '') . $this->ago($r->created_at)),
                    'url'   => $this->link('admin.leads-inbox.show', ['lead' => $r->id]),
                ])->all(),
        ];
    }

    private function orders(User $user): array
    {
        if (!Schema::hasTable('orders')) {
            return [];
        }
        $done = ['delivered', 'completed', 'cancelled', 'canceled', 'refunded', 'shipped', 'entregado', 'cancelado', 'enviado'];

        return [
            'figures' => [
                $this->fig('Órdenes hoy', $this->n(DB::table('orders')->where('created_at', '>=', now()->startOfDay())->count())),
                $this->fig('Por atender', $this->n(DB::table('orders')->whereNotIn('status', $done)->count()), 'warn'),
                $this->fig('Ventas del mes', $this->money(DB::table('orders')->where('created_at', '>=', now()->startOfMonth())
                    ->whereNotIn('status', ['cancelled', 'canceled', 'cancelado', 'refunded'])->sum('total')), 'ok'),
                $this->fig('Órdenes del mes', $this->n(DB::table('orders')->where('created_at', '>=', now()->startOfMonth())->count())),
            ],
            'latest' => DB::table('orders')->orderByDesc('created_at')->limit(3)->get(['id', 'order_number', 'total', 'status', 'created_at'])
                ->map(fn ($r) => [
                    'label' => 'Orden ' . ($r->order_number ?: '#' . $r->id),
                    'meta'  => $this->money($r->total) . ' · ' . $r->status . ' · ' . $this->ago($r->created_at),
                    'url'   => $this->link('admin.orders.show', ['order' => $r->id]),
                ])->all(),
        ];
    }

    private function productionOrders(User $user): array
    {
        if (!Schema::hasTable('production_orders')) {
            return [];
        }
        $labels = ['borrador' => 'Borrador', 'liberada' => 'Liberada', 'en_proceso' => 'En proceso', 'terminada' => 'Terminada', 'cancelada' => 'Cancelada'];

        return [
            'figures' => [
                $this->fig('En proceso', $this->n(DB::table('production_orders')->where('status', 'en_proceso')->count()), 'info'),
                $this->fig('Por iniciar', $this->n(DB::table('production_orders')->whereIn('status', ['borrador', 'liberada'])->count())),
                $this->fig('Terminadas este mes', $this->n(DB::table('production_orders')->where('status', 'terminada')->where('updated_at', '>=', now()->startOfMonth())->count()), 'ok'),
                $this->fig('Retrasadas', $this->n(DB::table('production_orders')->whereNotIn('status', ['terminada', 'cancelada'])
                    ->whereNotNull('due_date')->where('due_date', '<', now()->startOfDay())->count()), 'bad'),
            ],
            'latest' => DB::table('production_orders')->orderByDesc('updated_at')->limit(3)->get(['id', 'number', 'status', 'progress', 'due_date', 'updated_at'])
                ->map(fn ($r) => [
                    'label' => $r->number ?: 'OP #' . $r->id,
                    'meta'  => ($labels[$r->status] ?? $r->status) . ($r->progress !== null ? ' · ' . (int) $r->progress . ' %' : '') . ' · ' . $this->ago($r->updated_at),
                    'url'   => $this->link('admin.production-orders.show', ['productionOrder' => $r->id]),
                ])->all(),
        ];
    }

    private function inventory(User $user): array
    {
        if (!Schema::hasTable('products')) {
            return [];
        }
        $q = fn () => DB::table('products')->when(Schema::hasColumn('products', 'deleted_at'), fn ($w) => $w->whereNull('deleted_at'));
        $hasStock = Schema::hasTable('warehouse_product_stock');
        $showValue = SapUi::canSeeCosts($user) && Schema::hasColumn('products', 'cost');

        $figures = [
            $this->fig('Con existencia', $this->n($q()->where('stock', '>', 0)->count()), 'ok'),
            $this->fig('Sin existencia', $this->n($q()->where('stock', '<=', 0)->count()), 'warn'),
            $this->fig('Bajo mínimo', $this->n($q()->where('reorder_point', '>', 0)->whereColumn('stock', '<=', 'reorder_point')->count()), 'bad'),
        ];
        $figures[] = $showValue
            ? $this->fig('Valor a costo', $this->money($q()->where('stock', '>', 0)->sum(DB::raw('stock * cost'))))
            : $this->fig('Almacenes', $this->n(Schema::hasTable('warehouses') ? DB::table('warehouses')->count() : 0));

        $latest = [];
        if ($hasStock) {
            $latest = DB::table('warehouse_product_stock as s')->join('products as p', 'p.id', '=', 's.product_id')
                ->orderByDesc('s.updated_at')->limit(3)->get(['p.name', 's.quantity', 's.updated_at'])
                ->map(fn ($r) => [
                    'label' => $r->name,
                    'meta'  => 'Existencia ' . $this->n((float) $r->quantity) . ' · ' . $this->ago($r->updated_at),
                    'url'   => null,
                ])->all();
        }

        return ['figures' => $figures, 'latest' => $latest];
    }

    // ───────────────────────── formato ─────────────────────────

    private function fig(string $label, string $value, ?string $tone = null): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'tone' => $tone], fn ($v) => $v !== null);
    }

    private function n($v): string
    {
        $v = (float) $v;

        return number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 2);
    }

    private function money($v): string
    {
        return '$' . number_format((float) $v, 0);
    }

    private function ago($date): string
    {
        return $date ? Carbon::parse($date)->locale('es')->diffForHumans() : '';
    }

    private function when($date): string
    {
        $d = Carbon::parse($date);

        return $d->isToday() ? 'Hoy ' . $d->format('H:i') : $d->locale('es')->isoFormat('D MMM YYYY');
    }

    private function quoteStatus(?string $s): string
    {
        return ['draft' => 'Borrador', 'sent' => 'Enviada', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada', 'expired' => 'Vencida'][$s] ?? (string) $s;
    }

    private function link(string $route, array $params): ?string
    {
        if (!Route::has($route)) {
            return null;
        }
        try {
            return route($route, $params);
        } catch (\Throwable) {
            return null;
        }
    }
}

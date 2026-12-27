<?php

namespace App\Http\Controllers\Backend\ShipmentsV2;

use App\Models\Delivery;
use App\Models\Shipment;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use App\Support\ShipmentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Envíos v2 — datos compartidos por la hoja, la ficha, el diálogo Eliminar y Exportar (Logistica-shipments.dc.html):
 * filas de la hoja, filtros del diseño (Buscar, Estatus, Paquetería, Tipo), indicadores, tonos de estatus y URL de
 * rastreo (plantilla de la paquetería + guía sin espacios).
 */
class ShipmentCatalog
{
    /** Tono de la píldora de estatus del diseño (SH_ST). */
    public const TONES = ['preparando' => 'warn', 'enviado' => 'info', 'en_transito' => 'brand', 'entregado' => 'ok', 'incidencia' => 'bad'];

    public static function label(?string $status): string
    {
        return ShipmentStatus::meta((string) $status)['label'] ?? (string) $status;
    }

    public static function statusOptions(): array
    {
        $out = [];
        foreach (ShipmentStatus::META as $k => $m) {
            $out[] = ['value' => $k, 'label' => $m['label'], 'tone' => self::TONES[$k] ?? 'neu'];
        }

        return $out;
    }

    public static function trackingUrl(Shipment $s): ?string
    {
        $tpl = $s->carrier?->tracking_url_template;
        $guia = preg_replace('/\s+/', '', (string) $s->guia);
        if (! $tpl || $guia === '') {
            return null;
        }

        return str_contains($tpl, '{guia}') ? str_replace('{guia}', rawurlencode($guia), $tpl) : $tpl . rawurlencode($guia);
    }

    /** Liga al documento de origen: orden de tienda, pedido B2B o cotización. */
    public static function sourceUrl(Shipment $s): ?string
    {
        if ($s->store_order_id) {
            return route('admin.store-orders-v2.show', $s->store_order_id);
        }
        if ($s->shippable_type === 'sales_order' && $s->shippable_id) {
            return route('admin.sales-orders.show', $s->shippable_id);
        }
        if ($s->shippable_type === 'quote' && $s->shippable_id) {
            return route('admin.quotes.show', $s->shippable_id);
        }
        if ($s->quote_id) {
            return route('admin.quotes.show', $s->quote_id);
        }

        return null;
    }

    public static function query()
    {
        return Shipment::query()->with(['storeOrder', 'carrier']);
    }

    /** Cliente (persona) y empresa que recibe. */
    public static function who(Shipment $s): array
    {
        if ($s->storeOrder) {
            return [(string) $s->storeOrder->contact_name, '', (string) $s->storeOrder->contact_email, (string) $s->storeOrder->contact_phone];
        }

        return [(string) $s->recipient_name, (string) $s->recipient_company, (string) $s->recipient_email, (string) $s->recipient_phone];
    }

    public static function destination(Shipment $s): string
    {
        [$who, $comp] = self::who($s);
        if ($s->storeOrder) {
            $city = implode(', ', array_filter([$s->storeOrder->shipping_city, $s->storeOrder->shipping_state]));
        } else {
            $city = (string) $s->delivery_address;
        }

        return trim(($comp ?: $who) . ($city !== '' ? ' — ' . $city : '')) ?: '—';
    }

    public static function row(Shipment $s, bool $canEdit = false, bool $canDelete = false): array
    {
        [$who, $comp, $email] = self::who($s);
        $kind = $s->store_order_id ? 'tienda' : 'b2b';
        $number = (string) ($s->documentNumber() ?: ('ENV-' . $s->id));
        $show = route('admin.shipments-v2.show', $s->id);
        $track = self::trackingUrl($s);
        $source = self::sourceUrl($s);

        return [
            'id' => $s->id,
            'number' => $number,
            'name' => $number,
            'sku' => $number,
            'kind' => $kind,
            'kind_label' => $kind === 'b2b' ? 'B2B' : 'Tienda',
            'order' => $number . ($kind === 'b2b' ? ' · B2B' : ''),
            'dest' => self::destination($s),
            'carrier_id' => $s->carrier_id ? (string) $s->carrier_id : 'none',
            'carrier_label' => $s->carrier?->name ?? 'Sin transportista',
            'guia' => (string) ($s->guia ?: '—'),
            'status' => $s->status,
            'status_label' => self::label($s->status),
            'status_tone' => self::TONES[$s->status] ?? 'neu',
            'dates' => SapDate::d($s->fecha_envio, '—') . ' / ' . SapDate::d($s->eta, '—'),
            'sent' => SapDate::d($s->fecha_envio),
            'eta' => SapDate::d($s->eta),
            'bultos' => (int) $s->bultos,
            'peso' => $s->peso !== null ? (float) $s->peso : null,
            'costo' => (float) ($s->costo ?? 0),
            'email' => $email,
            'url' => $show,
            'track_url' => $track,
            'source_url' => $source,
            'deletable' => in_array($s->status, ['preparando', 'enviado'], true),
            'next' => array_map(fn ($k) => ['value' => $k, 'label' => self::label($k)], ShipmentStatus::allowedTransitions($s->status)),
            'menu' => self::menu($s, $show, $track, $source, $canEdit, $canDelete),
            '_search' => implode(' ', [$number, $who, $comp, $s->guia, $email, $s->order_number_ref]),
            '_sent' => $s->fecha_envio?->format('Y-m-d'),
            '_eta' => $s->eta?->format('Y-m-d'),
        ];
    }

    /** Menú de la fila (M.rowMenu): Ver · Editar · Rastrear · Abrir orden · Enviar guía (propuesta) · Cambiar estatus · Eliminar. */
    private static function menu(Shipment $s, string $show, ?string $track, ?string $source, bool $canEdit, bool $canDelete): array
    {
        $m = [
            ['id' => 'view', 'label' => 'Ver', 'url' => $show],
        ];
        if ($canEdit) {
            $m[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        $m[] = ['id' => 'track', 'label' => 'Rastrear en la paquetería', 'url' => $track, 'blank' => true,
            'disabled' => $track ? null : 'Sin paquetería con URL de rastreo o sin guía'];
        $m[] = ['id' => 'source', 'label' => $s->store_order_id ? 'Abrir orden' : 'Abrir requisición / cotización', 'url' => $source,
            'disabled' => $source ? null : 'El envío no tiene documento ligado'];
        $m[] = ['id' => 'mail', 'label' => 'Enviar guía al cliente por correo', 'soon' => true, 'disabled' => 'Propuesta: hoy no existe en el sistema'];
        if ($canEdit) {
            $m[] = ['id' => 'status', 'label' => 'Cambiar estatus', 'action' => 'status',
                'disabled' => ShipmentStatus::allowedTransitions($s->status) ? null : 'Entregado: ya no cambia de estatus'];
        }
        if ($canDelete) {
            $m[] = ['id' => '-'];
            $m[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return $m;
    }

    /** Filtros del diseño (M.filters): q, est, car (id | none), kind (tienda | b2b). */
    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, $f['q'] ?? '');
        if (! empty($f['est']) && isset(ShipmentStatus::META[$f['est']])) {
            $rows = $rows->where('status', $f['est']);
        }
        if (! empty($f['car'])) {
            $rows = $rows->where('carrier_id', (string) $f['car']);
        }
        if (in_array($f['kind'] ?? '', ['tienda', 'b2b'], true)) {
            $rows = $rows->where('kind', $f['kind']);
        }

        return $rows->values();
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'car', 'kind']), fn ($v) => is_scalar($v) && $v !== '');
    }

    /** Indicadores (M.kpis): activos (sin entregar), en tránsito, con incidencia y entregados este mes. */
    public static function kpis(): array
    {
        $c = Shipment::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $n = fn ($k) => (int) ($c[$k] ?? 0);
        $month = Shipment::where('status', 'entregado')->whereMonth('updated_at', now()->month)->whereYear('updated_at', now()->year)->count();
        $mes = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][now()->month - 1];

        return [
            ['key' => 'activos', 'label' => 'Envíos activos', 'value' => (string) ($n('preparando') + $n('enviado') + $n('en_transito') + $n('incidencia')), 'desc' => 'Sin entregar', 'color' => '#1d4ed8', 'filter' => new \stdClass()],
            ['key' => 'transito', 'label' => 'En tránsito', 'value' => (string) $n('en_transito'), 'desc' => 'Rumbo al cliente', 'color' => '#6d28d9', 'filter' => ['est' => 'en_transito']],
            ['key' => 'incidencia', 'label' => 'Con incidencia', 'value' => (string) $n('incidencia'), 'desc' => 'Requieren atención', 'color' => '#b91c1c', 'filter' => ['est' => 'incidencia']],
            ['key' => 'entregados', 'label' => 'Entregados este mes', 'value' => (string) $month, 'desc' => ucfirst($mes) . ' ' . now()->year, 'color' => '#15803d', 'filter' => ['est' => 'entregado']],
        ];
    }

    public static function carrierOptions(bool $onlyActive = false): array
    {
        return Delivery::query()->when($onlyActive, fn ($q) => $q->where('is_active', true))->orderBy('name')->get(['id', 'name', 'is_active'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name . ($c->is_active ? '' : ' (inactiva)')])->all();
    }
}

<?php

namespace App\Services;

use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

class QuoteService
{
    public function generateQuoteNumber(): string
    {
        $year = now()->year;
        $last = Quote::where('quote_number', 'like', "COT-{$year}-%")
            ->orderByDesc('quote_number')
            ->value('quote_number');

        $seq = 1;
        if ($last) {
            $seq = (int) substr($last, -4) + 1;
        }

        return sprintf('COT-%d-%04d', $year, $seq);
    }

    public function store(array $data, int $userId): Quote
    {
        return DB::transaction(function () use ($data, $userId) {
            $items = $data['items'];
            $totals = $this->calculateTotals(
                $items,
                (float) ($data['discount_total'] ?? 0),
                (float) ($data['tax_rate'] ?? 16),
                (float) ($data['isr_retention_rate'] ?? 0)
            );

            $quote = Quote::create([
                'quote_number'      => $this->generateQuoteNumber(),
                'created_by_user_id'=> $userId,
                'customer_id'       => $data['customer_id'],
                // Servicio ID: página de servicio web a la que corresponde la cotización.
                'service_page_id'   => $data['service_page_id'] ?? null,
                'status'            => 'draft',
                'guest_name'        => $data['guest_name'],
                'guest_email'       => $data['guest_email'] ?? null,
                'guest_phone'       => $data['guest_phone'] ?? null,
                'guest_company'     => $data['guest_company'] ?? null,
                'guest_rfc'         => $data['guest_rfc'] ?? null,
                'currency'          => $data['currency'] ?? 'MXN',
                // Se guarda literal lo que trae el request — campo editable
                // de verdad en cada guardado, no un snapshot que se congela.
                'exchange_rate'     => $data['exchange_rate'] ?? null,
                'subtotal'          => $totals['subtotal'],
                'discount_total'    => $totals['discount_total'],
                'tax_rate'          => $data['tax_rate'] ?? 16.00,
                'tax_total'         => $totals['tax_total'],
                'isr_retention_rate'  => $data['isr_retention_rate'] ?? 0,
                'isr_retention_total' => $totals['isr_retention_total'],
                'total'             => $totals['total'],
                'valid_until'       => $data['valid_until'] ?? null,
                'delivery_time'     => self::deliveryText($data['delivery_time'] ?? null),
                'notes'             => $data['notes'] ?? null,
                'terms_conditions'  => $data['terms_conditions'] ?? null,
                'terms_selection'   => $data['terms_selection'] ?? null,
            ] + self::sapFields($data));

            foreach ($items as $index => $item) {
                QuoteItem::create([
                    'quote_id'         => $quote->id,
                    'product_id'       => $item['product_id'] ?? null,
                    'service_page_id'  => $item['service_page_id'] ?? null,
                    'product_name'     => $item['product_name'],
                    'product_sku'      => $item['product_sku'] ?? null,
                    'quantity'         => (int) $item['quantity'],
                    'unit_price'       => (float) $item['unit_price'],
                    'discount_percent' => (float) ($item['discount_percent'] ?? 0),
                    'tax_percent'      => (float) ($item['tax_percent'] ?? $data['tax_rate'] ?? 16),
                    'line_total'       => (float) $item['line_total'],
                    'notes'            => $item['notes'] ?? null,
                    // Si el llamador no manda el campo (app/API), se prellena con el tiempo estimado
                    // del producto, igual que el asistente del panel.
                    'delivery_time'    => array_key_exists('delivery_time', $item)
                        ? self::deliveryText($item['delivery_time'])
                        : self::productLeadTime($item['product_id'] ?? null),
                    'sort_order'       => $index,
                ]);
            }

            return $quote;
        });
    }

    /**
     * Campos de Cotizaciones v2 (diseño SAP): solo los que vienen en $data (QuoteCatalogs::FIELDS). La vista
     * clásica, la app móvil y la API no los mandan, así que nunca los borran.
     */
    public static function sapFields(array $data): array
    {
        return array_intersect_key($data, array_flip(\App\Support\QuoteCatalogs::FIELDS));
    }

    public function update(Quote $quote, array $data): Quote
    {
        return DB::transaction(function () use ($quote, $data) {
            $items = $data['items'];
            $totals = $this->calculateTotals(
                $items,
                (float) ($data['discount_total'] ?? 0),
                (float) ($data['tax_rate'] ?? 16),
                (float) ($data['isr_retention_rate'] ?? 0)
            );

            $quote->update([
                'customer_id'      => $data['customer_id'] ?? $quote->customer_id,
                // Solo se toca si el formulario lo envía (otros llamadores no lo borran).
                'service_page_id'  => array_key_exists('service_page_id', $data) ? ($data['service_page_id'] ?: null) : $quote->service_page_id,
                'guest_name'       => $data['guest_name'],
                'guest_email'      => $data['guest_email'] ?? null,
                'guest_phone'      => $data['guest_phone'] ?? null,
                'guest_company'    => $data['guest_company'] ?? null,
                'guest_rfc'        => $data['guest_rfc'] ?? null,
                'currency'         => $data['currency'] ?? 'MXN',
                // Igual que en store(): se guarda literal lo que trae el
                // request en ese momento, sin recalcular ni comparar contra
                // el valor anterior.
                'exchange_rate'    => $data['exchange_rate'] ?? null,
                'subtotal'         => $totals['subtotal'],
                'discount_total'   => $totals['discount_total'],
                'tax_rate'         => $data['tax_rate'] ?? 16.00,
                'tax_total'        => $totals['tax_total'],
                'isr_retention_rate'  => $data['isr_retention_rate'] ?? 0,
                'isr_retention_total' => $totals['isr_retention_total'],
                'total'            => $totals['total'],
                'valid_until'      => $data['valid_until'] ?? null,
                'notes'            => $data['notes'] ?? null,
                'terms_conditions' => $data['terms_conditions'] ?? null,
                'terms_selection'  => $data['terms_selection'] ?? null,
            ] + (array_key_exists('delivery_time', $data)
                // Solo si viene: la app móvil / API que no lo manda no lo borra.
                ? ['delivery_time' => self::deliveryText($data['delivery_time'])]
                : []) + self::sapFields($data));

            // Las partidas se recrean: el tiempo de entrega de cada una se conserva cuando el llamador
            // no manda el campo (app móvil / API), buscando la partida anterior del mismo producto,
            // servicio o concepto. El panel siempre lo manda (vacío = se borra a propósito).
            $previousDelivery = $this->previousDeliveryTimes($quote);

            $quote->items()->delete();

            foreach ($items as $index => $item) {
                $deliveryTime = array_key_exists('delivery_time', $item)
                    ? self::deliveryText($item['delivery_time'])
                    : $this->takePreviousDelivery($previousDelivery, $item);

                QuoteItem::create([
                    'quote_id'         => $quote->id,
                    'product_id'       => $item['product_id'] ?? null,
                    'service_page_id'  => $item['service_page_id'] ?? null,
                    'product_name'     => $item['product_name'],
                    'product_sku'      => $item['product_sku'] ?? null,
                    'quantity'         => (int) $item['quantity'],
                    'unit_price'       => (float) $item['unit_price'],
                    'discount_percent' => (float) ($item['discount_percent'] ?? 0),
                    'tax_percent'      => (float) ($item['tax_percent'] ?? $data['tax_rate'] ?? 16),
                    'line_total'       => (float) $item['line_total'],
                    'notes'            => $item['notes'] ?? null,
                    'delivery_time'    => $deliveryTime,
                    'sort_order'       => $index,
                ]);
            }

            return $quote->fresh('items');
        });
    }

    /**
     * isr_retention_rate only applies when the quote's customer is "persona
     * moral" (enforced client-side by disabling the field for persona
     * física) — a moral entity paying a persona física for services must
     * withhold ISR from the total. Calculated on the same taxable base as
     * IVA (subtotal - discount), then subtracted from the total, matching
     * how a real Mexican invoice with retention is paid out.
     */
    public function calculateTotals(array $items, float $discountTotal, float $taxRate, float $isrRetentionRate = 0): array
    {
        $subtotal = array_sum(array_column($items, 'line_total'));
        $taxableBase = $subtotal - $discountTotal;
        $taxTotal = round($taxableBase * ($taxRate / 100), 2);
        $isrRetentionTotal = round($taxableBase * ($isrRetentionRate / 100), 2);
        $total = $taxableBase + $taxTotal - $isrRetentionTotal;

        return [
            'subtotal'            => round($subtotal, 2),
            'discount_total'      => round($discountTotal, 2),
            'tax_total'           => $taxTotal,
            'isr_retention_total' => $isrRetentionTotal,
            'total'               => round($total, 2),
        ];
    }

    /**
     * Al aceptar una cotización: las líneas con product_id (bien físico)
     * generan automáticamente un Pedido. Las líneas de servicio (o libres,
     * sin product_id ni service_page_id) no generan nada aquí — siguen el
     * botón manual "Generar Servicio" de siempre, sin cambios.
     */
    public function processAcceptance(Quote $quote): ?SalesOrder
    {
        $quote->loadMissing('items.product');
        $productItems = $quote->items->filter(fn ($i) => $i->product_id !== null);

        if ($productItems->isEmpty()) {
            return null;
        }

        return app(SalesOrderService::class)->createFromQuoteItems($quote, $productItems);
    }

    /** Clave para emparejar una partida nueva con la anterior: producto, servicio o concepto. */
    private static function itemMatchKey(array $item): string
    {
        if (! empty($item['product_id'])) {
            return 'p:' . (int) $item['product_id'];
        }
        if (! empty($item['service_page_id'])) {
            return 's:' . (int) $item['service_page_id'];
        }

        return 'n:' . mb_strtolower(trim((string) ($item['product_name'] ?? '')));
    }

    /** @return array<string, array<int, ?string>> tiempos de entrega de las partidas actuales, en orden, por clave. */
    private function previousDeliveryTimes(Quote $quote): array
    {
        $map = [];
        foreach ($quote->items()->orderBy('sort_order')->get(['product_id', 'service_page_id', 'product_name', 'delivery_time']) as $old) {
            $map[self::itemMatchKey($old->only(['product_id', 'service_page_id', 'product_name']))][] = $old->delivery_time;
        }

        return $map;
    }

    /** Toma (y consume) el tiempo de la partida anterior equivalente; si no hay, el estimado del producto. */
    private function takePreviousDelivery(array &$previous, array $item): ?string
    {
        $key = self::itemMatchKey($item);
        if (! empty($previous[$key])) {
            return array_shift($previous[$key]);
        }

        return self::productLeadTime($item['product_id'] ?? null);
    }

    /** «Tiempo de entrega estimado» del producto (products.lead_time_text), o null. */
    private static function productLeadTime($productId): ?string
    {
        if (empty($productId)) {
            return null;
        }

        return self::deliveryText(\App\Models\Products::whereKey((int) $productId)->value('lead_time_text'));
    }

    /** Tiempo de entrega (general o por partida): texto libre recortado a 150, vacío → null. */
    public static function deliveryText($value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, 150);
    }
}

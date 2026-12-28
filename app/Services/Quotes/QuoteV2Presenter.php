<?php

namespace App\Services\Quotes;

use App\Models\Products;
use App\Models\Quote;
use App\Models\QuoteTerm;
use App\Models\User;
use App\Services\Erp\DocumentFlow;
use App\Support\QuoteCatalogs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Arma los datos JSON de Cotizaciones v2: la fila de la Vista general y el estado completo del documento
 * (Crear / Ver / Editar). Solo lectura; el guardado va por QuoteController::store/update.
 */
class QuoteV2Presenter
{
    public static function userName(?User $u): string
    {
        if (! $u) {
            return '—';
        }
        $n = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));

        return $n !== '' ? $n : (string) ($u->name ?? $u->email ?? ('#' . $u->id));
    }

    /** Clave corta del almacén: warehouses.code, o las primeras 3 letras ASCII del nombre en mayúsculas (QRO, MTY…). */
    public static function warehouseCode($w): string
    {
        $code = trim((string) ($w->code ?? ''));
        if ($code !== '') {
            return $code;
        }
        $ascii = \Illuminate\Support\Str::ascii((string) ($w->name ?? ''));
        $letters = preg_replace('/[^A-Za-z]/', '', $ascii);

        return strtoupper(substr($letters, 0, 3)) ?: (string) ($w->id ?? '');
    }

    /** {id, code, name} del almacén, o null. */
    /** Origen de la cotización para Seguimiento: id, etiqueta ORG-### · Nombre, grupo, quién y cuándo lo asignó. */
    public static function originChip(\App\Models\Quote $q): ?array
    {
        if (! $q->quote_origin_id || ! \App\Models\QuoteOrigin::tableExists()) {
            return null;
        }
        $o = \App\Models\QuoteOrigin::find($q->quote_origin_id);
        if (! $o) {
            return null;
        }

        return [
            'id' => $o->id, 'code' => $o->code, 'name' => $o->name, 'label' => $o->label(), 'group' => $o->group,
            'set_by' => $q->quote_origin_set_by ? self::userName(User::find($q->quote_origin_set_by)) : null,
            'set_at' => $q->quote_origin_set_at?->toIso8601String(),
        ];
    }

    public static function warehouseChip($id): ?array
    {
        if (! $id || ! Schema::hasTable('warehouses')) {
            return null;
        }
        $w = DB::table('warehouses')->where('id', $id)->first();

        return $w ? ['id' => (int) $w->id, 'code' => self::warehouseCode($w), 'name' => $w->name] : null;
    }

    /**
     * SKU del proveedor por producto: products.supplier_sku; si es null, suppliers_products.sku del proveedor
     * principal (is_primary); si no, null.
     * @param  iterable<int>  $productIds
     * @return array<int, ?string>
     */
    public static function supplierSkus($productIds): array
    {
        $ids = collect($productIds)->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
        if (! $ids) {
            return [];
        }
        $out = array_fill_keys($ids, null);
        if (Schema::hasColumn('products', 'supplier_sku')) {
            foreach (DB::table('products')->whereIn('id', $ids)->whereNotNull('supplier_sku')->where('supplier_sku', '<>', '')->pluck('supplier_sku', 'id') as $id => $sku) {
                $out[(int) $id] = $sku;
            }
        }
        $missing = array_keys(array_filter($out, fn ($v) => $v === null));
        if ($missing && Schema::hasTable('suppliers_products') && Schema::hasColumn('suppliers_products', 'sku')) {
            foreach (DB::table('suppliers_products')->whereIn('product_id', $missing)->where('is_primary', true)
                ->whereNotNull('sku')->where('sku', '<>', '')->orderBy('id')->get(['product_id', 'sku']) as $r) {
                $out[(int) $r->product_id] ??= $r->sku;
            }
        }

        return $out;
    }

    /** Técnicos de la cotización: [{id, name, code}] en el orden guardado. */
    public static function technicianChips(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->filter(fn ($id) => isset($users[$id]))->map(fn ($id) => [
            'id' => (int) $id, 'name' => self::userName($users[$id]), 'code' => sprintf('U-%04d', $id),
        ])->values()->all();
    }

    /** Seguimiento de la fila: pending (enviada sin seguimiento o tarea vencida), today, ok, none. */
    public static function followUp(Quote $q, array $taskDue = []): string
    {
        if ($q->lead_id) {
            $due = $taskDue[$q->id] ?? null;
            if ($due) {
                $d = \Carbon\Carbon::parse($due);
                if ($d->isToday()) {
                    return 'today';
                }
                if ($d->isPast()) {
                    return 'pending';
                }
            }

            return 'ok';
        }

        return $q->status === 'sent' ? 'pending' : 'none';
    }

    /**
     * Fecha que manda en la columna Seguimiento: la de la tarea abierta de ESA cotización o, si no tiene, la más
     * próxima del lead sin contar los avisos «Llegó un lead nuevo…» ni los seguimientos de otras cotizaciones.
     * Es la única regla: la usan la columna y el filtro.
     *
     * @return array{0: string, 1: array} [SQL correlacionado con quotes, bindings]
     */
    public static function followUpDueSql(): array
    {
        $title = \App\Services\QuoteFollowUpService::TASK_TITLE;
        $min = fn (string $w) => "(SELECT MIN(t.due_at) FROM tasks t WHERE t.taskable_type = ? AND t.taskable_id = quotes.lead_id AND t.status = 'open' AND t.due_at IS NOT NULL AND t.deleted_at IS NULL AND $w)";
        $lead = \App\Models\Lead::class;

        return [
            'COALESCE(' . $min('t.title = CONCAT(?, quotes.quote_number)') . ', ' . $min('t.title NOT LIKE ? AND t.title NOT LIKE ?') . ')',
            [$lead, $title, $lead, $title . '%', 'Llegó un lead nuevo%'],
        ];
    }

    /** Fecha del seguimiento por cotización (id => due_at). */
    public static function taskDueByQuote(array $quoteIds): array
    {
        if (! $quoteIds || ! Schema::hasTable('tasks')) {
            return [];
        }
        [$sql, $bind] = self::followUpDueSql();

        return DB::table('quotes')->whereIn('id', $quoteIds)->whereNotNull('lead_id')
            ->selectRaw("id, $sql due", $bind)->get()->pluck('due', 'id')->filter()->all();
    }

    /** Texto de una dirección del cliente, igual que la ayuda F4 «addresses». */
    public static function addressLabel($id): ?string
    {
        $a = $id ? \App\Models\CustomerAddress::find($id) : null;

        return $a ? trim(($a->label ? ucfirst($a->label) . ' · ' : '') . $a->address_line1 . ($a->city ? ', ' . $a->city : '')) : null;
    }

    /** Pestaña Seguimiento (solo lectura): tareas del lead de seguimiento y del negocio ligado, abiertas primero. */
    public static function tasks(Quote $q, $deal = null): array
    {
        if (! Schema::hasTable('tasks')) {
            return [];
        }
        $owners = array_filter([
            $q->lead_id ? [\App\Models\Lead::class, $q->lead_id] : null,
            $deal ? [\App\Models\Deal::class, $deal->id] : null,
        ]);
        if (! $owners) {
            return [];
        }

        return DB::table('tasks')
            ->where(function ($w) use ($owners) {
                foreach ($owners as [$type, $id]) {
                    $w->orWhere(fn ($x) => $x->where('taskable_type', $type)->where('taskable_id', $id));
                }
            })
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderBy('due_at')->limit(20)
            ->get(['id', 'title', 'due_at', 'status', 'assigned_to'])
            ->map(fn ($t) => [
                'id' => $t->id, 'title' => $t->title, 'status' => $t->status,
                'due_at' => $t->due_at ? \Carbon\Carbon::parse($t->due_at)->toIso8601String() : null,
                'overdue' => $t->status === 'open' && $t->due_at && \Carbon\Carbon::parse($t->due_at)->isPast(),
                'assigned_to' => $t->assigned_to ? self::userName(User::find($t->assigned_to)) : null,
            ])->values()->all();
    }

    /** Pestaña Historial: bitácora del sistema (system_logs) de la cotización, lo más reciente primero. */
    public static function history(Quote $q): array
    {
        if (! Schema::hasTable('system_logs')) {
            return [];
        }

        return \App\Models\SystemLog::query()
            ->where('entity_type', 'quote')->where('entity_id', $q->id)
            ->orderByDesc('id')->limit(30)->get()
            ->map(fn ($l) => [
                'at' => ($l->performed_at ?: $l->created_at)?->toIso8601String(),
                'action' => $l->action,
                'description' => $l->description ?: ucfirst((string) $l->action),
                'by' => $l->performed_by_user_id ? self::userName(User::find($l->performed_by_user_id)) : null,
            ])->values()->all();
    }

    /**
     * Estatus de la requisición (sales_orders.status) → [etiqueta, tono]. Usa OrderPresenter::statusChip; el valor
     * viejo «en_preparacion» se muestra como Aprobada.
     */
    public static function orderStatusChip(string $status): array
    {
        $key = $status === 'en_preparacion' ? 'aprobado' : $status;
        if (class_exists(\App\Services\Orders\OrderPresenter::class)) {
            return \App\Services\Orders\OrderPresenter::statusChip($key);
        }

        return [$status, 'neu'];
    }

    public static function row(Quote $q, array $taskDue = []): array
    {
        [$label, $tone] = QuoteCatalogs::statusChip($q->status);
        $fx = (float) ($q->exchange_rate ?: 1);
        $total = (float) $q->total;

        return [
            'id' => $q->id,
            'quote_number' => $q->quote_number,
            'guest_name' => $q->guest_name,
            'guest_company' => $q->guest_company,
            'customer_id' => $q->customer_id,
            'currency' => $q->currency ?: 'MXN',
            'total' => round($total, 2),
            'total_mxn' => round(($q->currency === 'USD') ? $total * $fx : $total, 2),
            'status' => $q->status,
            'status_label' => $label,
            'status_tone' => $tone,
            'valid_until' => $q->valid_until?->format('Y-m-d'),
            'is_expired' => (bool) $q->is_expired,
            'created_at' => $q->created_at?->format('Y-m-d'),
            'created_by' => self::userName($q->createdBy),
            'created_by_id' => $q->created_by_user_id,
            // Las cotizaciones de antes no guardaron su origen: se ve el «Llegó por» de su cliente.
            'origin' => (string) (($q->quote_origin_id ? $q->origin?->name : null) ?? $q->customer?->channel_label),
            'follow_up' => self::followUp($q, $taskDue),
            'lead_id' => $q->lead_id,
            'has_email' => (bool) ($q->customer?->email ?: $q->guest_email),
            'has_sales_order' => $q->relationLoaded('salesOrders') ? $q->salesOrders->isNotEmpty() : $q->salesOrders()->exists(),
            'urls' => [
                'show' => route('admin.quotes-v2.show', $q),
                'edit' => route('admin.quotes-v2.edit', $q),
                'pdf' => route('admin.quotes.pdf', $q),
                'classic' => route('admin.quotes.show', $q),
            ],
        ];
    }

    /** Estado completo del documento para quotes-doc.js. $quote null = Crear. */
    public static function document(?Quote $quote, string $mode, User $user, array $prefill = []): array
    {
        $ivaRate = (float) Products::ivaRate();
        $terms = QuoteTerm::active()->ordered()->get(['id', 'title', 'body', 'applies_to', 'is_default']);

        $data = [
            'mode' => $mode,
            'today' => now()->toDateString(),
            'seller' => ['id' => $user->id, 'name' => self::userName($user)],
            'defaults' => [
                'currency' => 'MXN',
                'exchange_rate' => (float) Products::exchangeRate(),
                'tax_rate' => $ivaRate,
                'valid_until' => now()->addDays(30)->toDateString(),
                'warranty' => '12 meses',
                'shipping_method' => 'flete',
                'sat_payment_method' => 'PPD',
                'sat_payment_form' => '99',
            ],
            'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'body' => $t->body, 'applies_to' => $t->applies_to, 'is_default' => (bool) $t->is_default])->values(),
            'catalogs' => [
                'status' => collect(QuoteCatalogs::STATUS)->map(fn ($v, $k) => ['id' => $k, 'label' => $v[0], 'tone' => $v[1]])->values(),
                'warranties' => \App\Models\QuoteWarranty::activeNames(),
                // Forma de pago activa => anticipo % (o null): al elegirla en la F4 se llena «Anticipo».
                'payment_terms' => (object) \App\Models\QuotePaymentTerm::activeMap(),
                'shipping_methods' => collect(QuoteCatalogs::shippingMethods())->map(fn ($v, $k) => ['id' => $k, 'label' => $v[0], 'description' => $v[1]])->values(),
                'sat_payment_methods' => QuoteCatalogs::satPaymentMethods(),
                'sat_payment_forms' => QuoteCatalogs::satPaymentForms(),
                'cfdi_uses' => QuoteCatalogs::cfdiUses(),
                'tax_regimes' => QuoteCatalogs::taxRegimes(),
                'isr_rates' => QuoteCatalogs::isrRates(),
            ],
            'permissions' => [
                'create' => $user->hasPermission('quotes', 'create'),
                'edit' => $user->hasPermission('quotes', 'edit'),
                'delete' => $user->hasPermission('quotes', 'delete'),
                'costs' => $user->hasPermission('products-costs', 'view'),
                'followup' => $user->hasPermission('leads-inbox', 'create'),
                'create_customer' => $user->hasPermission('clients', 'create'),
                'service_types' => $user->hasPermission('erp-settings', 'edit') || $user->isAdmin(),
                'is_admin' => $user->isAdmin(),
            ],
            'service_new_mode' => \App\Services\ServiceMigration\ServiceIdService::newMode(),
            'quote' => $quote ? self::quoteState($quote) : self::blankState($prefill),
        ];

        return $data;
    }

    private static function blankState(array $prefill): array
    {
        return array_merge([
            'id' => null, 'quote_number' => null, 'status' => null, 'items' => [], 'term_ids' => null, 'terms_custom' => '',
            'customer' => null, 'contact' => null, 'deal' => null, 'project' => null, 'service_page' => null,
            'flow' => [], 'sales_orders' => [], 'editable' => true,
            'warehouse_id' => null, 'warehouse' => null, 'service_technician_ids' => [], 'service_technicians' => [],
        ], $prefill);
    }

    public static function quoteState(Quote $q): array
    {
        $q->loadMissing(['items', 'customer', 'createdBy', 'servicePage', 'project', 'salesOrders', 'deals.stage']);
        [$label, $tone] = QuoteCatalogs::statusChip($q->status);
        $sel = is_array($q->terms_selection) ? $q->terms_selection : null;
        $user = auth()->user();

        $productIds = $q->items->pluck('product_id')->filter()->unique()->values();
        $products = $productIds->isEmpty() ? collect() : Products::with('category:id,name')->whereIn('id', $productIds)->get(['id', 'stock_unit', 'category_id', 'stock', 'cost'])->keyBy('id');
        $canCosts = $user && $user->hasPermission('products-costs', 'view');
        $supplierSkus = self::supplierSkus($productIds);
        $techIds = is_array($q->service_technician_ids) ? array_values(array_map('intval', $q->service_technician_ids)) : [];
        if (! $techIds && $q->technician_user_id) {
            $techIds = [(int) $q->technician_user_id]; // cotizaciones anteriores: un solo técnico
        }

        $contact = null;
        if (Schema::hasColumn('quotes', 'contact_id') && $q->contact_id && class_exists(\App\Models\CustomerContact::class)) {
            $c = \App\Models\CustomerContact::find($q->contact_id);
            $contact = $c ? ['id' => $c->id, 'label' => $c->name, 'email' => $c->email, 'phone' => $c->phone, 'position' => $c->position] : null;
        }

        $deal = $q->deals->sortByDesc('pivot.id')->first();
        $flow = [];
        try {
            $flow = DocumentFlow::flow($q);
        } catch (\Throwable $e) {
            $flow = [];
        }
        // El pedido ahora se llama Requisición: etiqueta del nodo y estatus legible (Revisión, Aprobada…).
        foreach ($flow as $i => $n) {
            if (($n['type'] ?? '') === 'sales_order') {
                $flow[$i]['label'] = 'Requisición';
                $flow[$i]['status'] = ($n['status'] ?? null) !== null ? self::orderStatusChip((string) $n['status'])[0] : null;
            }
        }

        return [
            'id' => $q->id,
            'quote_number' => $q->quote_number,
            'status' => $q->status,
            'status_label' => $label,
            'status_tone' => $tone,
            'created_at' => $q->created_at?->toDateString(),
            'updated_at' => $q->updated_at?->toIso8601String(),
            'sent_at' => $q->sent_at?->toIso8601String(),
            'accepted_at' => $q->accepted_at?->toIso8601String(),
            'created_by' => ['id' => $q->created_by_user_id, 'name' => self::userName($q->createdBy)],
            'customer' => $q->customer ? [
                'id' => $q->customer->id,
                'label' => trim(($q->customer->company ?: trim($q->customer->first_name . ' ' . $q->customer->last_name))),
                'name' => trim($q->customer->first_name . ' ' . $q->customer->last_name),
                'company' => $q->customer->company,
                'rfc' => $q->customer->rfc,
                'tipo_persona' => $q->customer->tipo_persona,
                'email' => $q->customer->email,
                'phone' => $q->customer->phone,
            ] : null,
            'contact' => $contact,
            'guest_name' => $q->guest_name, 'guest_email' => $q->guest_email, 'guest_phone' => $q->guest_phone,
            'guest_company' => $q->guest_company, 'guest_rfc' => $q->guest_rfc,
            'currency' => $q->currency ?: 'MXN',
            'exchange_rate' => $q->exchange_rate !== null ? (float) $q->exchange_rate : null,
            'tax_rate' => (float) $q->tax_rate,
            'isr_retention_rate' => (float) $q->isr_retention_rate,
            'discount_percent' => $q->discount_percent !== null ? (float) $q->discount_percent : null,
            'discount_total' => (float) $q->discount_total,
            'valid_until' => $q->valid_until?->toDateString(),
            'delivery_time' => $q->delivery_time,
            'delivery_date' => $q->delivery_date?->toDateString(),
            'warranty' => $q->warranty,
            'payment_terms' => $q->payment_terms,
            'notes' => $q->notes,
            'internal_notes' => $q->internal_notes,
            'cfdi_use' => $q->cfdi_use, 'tax_regime' => $q->tax_regime, 'fiscal_zip' => $q->fiscal_zip,
            'sat_payment_method' => $q->sat_payment_method, 'sat_payment_form' => $q->sat_payment_form,
            'credit_days' => $q->credit_days, 'advance_percent' => $q->advance_percent !== null ? (float) $q->advance_percent : null,
            'shipping_method' => $q->shipping_method, 'shipping_carrier' => $q->shipping_carrier,
            'shipping_address' => self::addressLabel($q->shipping_address_id),
            'service_address' => self::addressLabel($q->service_address_id),
            'tasks' => self::tasks($q, $deal),
            'history' => self::history($q),
            'shipping_address_id' => $q->shipping_address_id, 'shipping_cost' => $q->shipping_cost !== null ? (float) $q->shipping_cost : null,
            'service_type_id' => $q->service_type_id, 'service_type' => $q->service_type_id ? optional(\App\Models\ServiceType::find($q->service_type_id))->only(['id', 'code', 'name']) : null,
            'service_date' => $q->service_date ? \Carbon\Carbon::parse($q->service_date)->toDateString() : null,
            'service_time' => $q->service_time ? substr((string) $q->service_time, 0, 5) : null,
            'service_duration' => $q->service_duration,
            'technician_user_id' => $q->technician_user_id,
            'technician' => $q->technician_user_id ? ['id' => $q->technician_user_id, 'name' => self::userName(User::find($q->technician_user_id))] : null,
            'service_address_id' => $q->service_address_id,
            'service_technician_ids' => $techIds,
            'service_technicians' => self::technicianChips($techIds),
            'warehouse_id' => $q->warehouse_id ? (int) $q->warehouse_id : null,
            'warehouse' => self::warehouseChip($q->warehouse_id),
            'service_page' => $q->servicePage ? ['id' => $q->servicePage->id, 'label' => $q->servicePage->name] : null,
            'project' => $q->project ? ['id' => $q->project->id, 'label' => trim(($q->project->project_number ?? '') . ' · ' . ($q->project->name ?? ''), ' ·')] : null,
            'deal' => $deal ? [
                'id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name, 'status' => $deal->status,
                'stage' => optional($deal->stage)->name, 'amount' => (float) $deal->amount,
                'expected_close_date' => optional($deal->expected_close_date)->toDateString() ?? $deal->expected_close_date,
            ] : null,
            'lead_id' => $q->lead_id,
            'origin' => self::originChip($q),
            'term_ids' => $sel ? array_values(array_map('intval', $sel['term_ids'] ?? [])) : null,
            'terms_custom' => $sel ? (string) ($sel['custom'] ?? '') : (string) $q->terms_conditions,
            'items' => $q->items->map(function ($it) use ($products, $canCosts, $supplierSkus) {
                $p = $it->product_id ? ($products[$it->product_id] ?? null) : null;

                return [
                    'product_id' => $it->product_id,
                    'service_page_id' => $it->service_page_id,
                    'product_name' => $it->product_name,
                    'product_sku' => $it->product_sku,
                    'quantity' => (int) $it->quantity,
                    'unit_price' => (float) $it->unit_price,
                    'discount_percent' => (float) $it->discount_percent,
                    'tax_percent' => (float) $it->tax_percent,
                    'line_total' => (float) $it->line_total,
                    'notes' => $it->notes,
                    'delivery_time' => $it->delivery_time,
                    'delivery_date' => $it->delivery_date?->format('Y-m-d'),
                    'warehouse_id' => $it->warehouse_id ? (int) $it->warehouse_id : null,
                    'supplier_sku' => $it->product_id ? ($supplierSkus[(int) $it->product_id] ?? null) : null,
                    'from_catalog' => $it->product_id !== null,
                    'type' => $it->service_page_id ? 'servicio' : ($it->product_id ? 'producto' : 'libre'),
                    'unit' => $p?->stock_unit ?: ($it->service_page_id ? 'servicio' : 'pieza'),
                    'category' => $p?->category?->name,
                    'stock' => $p ? (int) $p->stock : null,
                    'cost' => ($p && $canCosts) ? (float) $p->cost : null,
                ];
            })->values(),
            'totals' => [
                'subtotal' => (float) $q->subtotal, 'discount_total' => (float) $q->discount_total, 'tax_total' => (float) $q->tax_total,
                'isr_retention_total' => (float) $q->isr_retention_total, 'total' => (float) $q->total,
            ],
            'flow' => $flow,
            'sales_orders' => $q->salesOrders->map(function ($o) {
                [$label, $tone] = self::orderStatusChip((string) $o->status);

                return ['id' => $o->id, 'number' => $o->order_number, 'status' => $o->status, 'status_label' => $label, 'status_tone' => $tone];
            })->values(),
            'editable' => $user ? $q->isEditable($user) : false,
        ];
    }
}

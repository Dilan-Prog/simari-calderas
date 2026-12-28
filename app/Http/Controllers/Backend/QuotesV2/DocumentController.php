<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Services\Quotes\QuoteV2Presenter;
use App\Services\QuoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cotizaciones v2 — documento a la medida (Cotizacion-crear.dc.html / Cotizacion-editar.dc.html).
 * Crear, Ver y Editar son la misma pantalla en tres modos; guarda por QuoteController::store/update (JSON).
 */
class DocumentController extends Controller
{
    public function create(Request $request)
    {
        $prefill = [];
        if ($request->filled('customer_id') && $c = Customer::where('status', 'active')->find((int) $request->input('customer_id'))) {
            $prefill['customer'] = self::customerChip($c);
            $prefill['origin'] = self::originOf($c);
        }
        if ($request->filled('deal_id') && $deal = \App\Models\Deal::find((int) $request->input('deal_id'))) {
            $prefill['deal'] = ['id' => $deal->id, 'folio' => $deal->folio, 'name' => $deal->name, 'status' => $deal->status];
        }
        if ($request->filled('from_email') && $request->filled('from_lead')) {
            $mail = \App\Models\LeadInboundEmail::where('lead_id', (int) $request->input('from_lead'))->whereKey((int) $request->input('from_email'))->first();
            if ($mail) {
                $who = trim(($mail->from_name ? $mail->from_name . ' ' : '') . ($mail->from_email ?? ''));
                $prefill['internal_notes'] = 'Solicitud por correo: ' . ($mail->subject ?: '(sin asunto)') . ' (' . $who . ')';
            }
        }
        $prefill += self::conditionsPrefill($request);

        return $this->screen(null, 'crear', $request, $prefill);
    }

    /**
     * Prellenado de condiciones al abrir Crear (contrato del Embudo «Crear cotización» y de otras pantallas):
     *   ?delivery_date=30/12/2026 | 2026-12-30  → Entrega general (fecha; hoy o después)
     *   ?valid_until=30/12/2026 | 2026-12-30    → Vigencia (DD/MM/AAAA o aaaa-mm-dd; hoy o después)
     *   ?validity_days=30                        → Vigencia = hoy + n días (1–365), si no viene valid_until
     * Lo que no sea válido se ignora (queda el predeterminado); los campos siguen editables en la cotización.
     */
    public static function conditionsPrefill(Request $request): array
    {
        $out = [];
        $del = $request->filled('delivery_date') ? \App\Support\SapDate::parse($request->query('delivery_date')) : null;
        if ($del && $del >= today()->toDateString()) {
            $out['delivery_date'] = $del;
        }
        $iso = $request->filled('valid_until') ? \App\Support\SapDate::parse($request->query('valid_until')) : null;
        if ($iso && $iso >= today()->toDateString()) {
            $out['valid_until'] = $iso;
        } elseif (! $iso && ctype_digit((string) $request->query('validity_days', '')) && ($n = (int) $request->query('validity_days')) >= 1 && $n <= 365) {
            $out['valid_until'] = today()->addDays($n)->toDateString();
        }

        return $out;
    }

    public function show(Request $request, Quote $quote)
    {
        return $this->screen($quote, 'ver', $request);
    }

    public function edit(Request $request, Quote $quote)
    {
        if (! $quote->isEditable($request->user())) {
            return redirect()->route('admin.quotes-v2.show', $quote)
                ->with('error', 'Esta cotización ya no se puede editar en su estatus actual — solo un administrador puede hacerlo.');
        }

        return $this->screen($quote, 'editar', $request);
    }

    private function screen(?Quote $quote, string $mode, Request $request, array $prefill = [])
    {
        $doc = QuoteV2Presenter::document($quote, $mode, $request->user(), $prefill);
        $doc['urls'] = $this->urls($quote);

        return view('admin.quotes-v2.document', ['doc' => $doc, 'quote' => $quote, 'mode' => $mode]);
    }

    private function urls(?Quote $quote): array
    {
        $id = $quote?->id;
        $R = \Illuminate\Support\Facades\Route::class;

        return array_filter([
            'index' => route('admin.quotes-v2.index'),
            'create' => route('admin.quotes-v2.create'),
            'store' => route('admin.quotes.store'),
            'update' => $id ? route('admin.quotes.update', $id) : null,
            'show' => $id ? route('admin.quotes-v2.show', $id) : null,
            'edit' => $id ? route('admin.quotes-v2.edit', $id) : null,
            'showTpl' => route('admin.quotes-v2.show', ['quote' => '__ID__']),
            'editTpl' => route('admin.quotes-v2.edit', ['quote' => '__ID__']),
            'copy' => $id ? route('admin.quotes-v2.copy', $id) : null,
            'pdf' => $id ? route('admin.quotes.pdf', $id) : null,
            'pdfPreview' => $id ? route('admin.quotes.pdf-preview', $id) : null,
            'pdfDraft' => route('admin.quotes.pdf-draft'),
            'email' => $id ? route('admin.quotes-v2.email.show', $id) : null,
            'emailTpl' => route('admin.quotes-v2.email.show', ['quote' => '__ID__']),
            'status' => $id ? route('admin.quotes.update-status', $id) : null,
            'followUp' => $id && $R::has('admin.quotes.follow-up') ? route('admin.quotes.follow-up', $id) : null,
            'followUpTpl' => $R::has('admin.quotes.follow-up') ? route('admin.quotes.follow-up', ['quote' => '__ID__']) : null,
            'termsPreview' => route('admin.quotes.terms-preview'),
            'f4' => route('admin.quotes-v2.f4', ['entity' => '__ENTITY__']),
            'customerContext' => route('admin.quotes-v2.customer-context', ['customer' => '__ID__']),
            'availability' => route('admin.quotes-v2.availability'),
            // «Crear material» en la lupa de partidas: ficha completa de Nuevo producto en ventana grande (embed + popup).
            'productCreate' => $R::has('admin.products-v2.create') && \App\Support\SapUi::enabled() && auth()->user()?->hasPermission('products', 'create')
                ? route('admin.products-v2.create', ['embed' => 1, 'popup' => 1]) : null,
            'serviceTypes' => route('admin.quotes-v2.service-types.store'),
            'serviceTypeTpl' => route('admin.quotes-v2.service-types.update', ['serviceType' => '__ID__']),
            'serviceTypeToggleTpl' => route('admin.quotes-v2.service-types.toggle', ['serviceType' => '__ID__']),
            'serviceTypeDeleteTpl' => route('admin.quotes-v2.service-types.destroy', ['serviceType' => '__ID__']),
            'createService' => $id && $R::has('admin.technical-services.create') ? route('admin.technical-services.create', ['from_quote' => $id]) : null,
            'createShipment' => $id && $R::has('admin.shipments.create') ? route('admin.shipments.create', ['quote' => $id]) : null,
            'classic' => $id ? route('admin.quotes.show', ['quote' => $id, 'clasica' => 1]) : route('admin.quotes.create', ['clasica' => 1]),
            'history' => $id && $R::has('admin.system-logs.index') ? route('admin.system-logs.index', ['entity_type' => 'quote', 'entity_id' => $id]) : null,
            'deleteCheck' => route('admin.quotes-v2.delete.check'),
            'deleteApply' => route('admin.quotes-v2.delete.apply'),
            'deleteUndo' => route('admin.quotes-v2.delete.undo'),
        ], fn ($v) => $v !== null);
    }

    /** «Llegó por» del cliente como origen de la cotización; null si no tiene. */
    private static function originOf(Customer $c): ?array
    {
        $o = \App\Models\QuoteOrigin::forChannel($c->channel);

        return $o ? ['id' => $o->id, 'code' => $o->code, 'name' => $o->name, 'label' => $o->label(), 'group' => $o->group] : null;
    }

    public static function customerChip(Customer $c): array
    {
        return [
            'id' => $c->id,
            'label' => $c->company ?: trim($c->first_name . ' ' . $c->last_name),
            'name' => trim($c->first_name . ' ' . $c->last_name),
            'company' => $c->company, 'rfc' => $c->rfc, 'tipo_persona' => $c->tipo_persona,
            'email' => $c->email, 'phone' => $c->phone,
        ];
    }

    /**
     * Contexto del cliente al elegirlo en la cabecera: datos fiscales, direcciones, contactos, negocios abiertos,
     * proyectos, saldo y antigüedad de CxC, días de crédito de su última CxC y bitácora de servicio.
     */
    public function customerContext(Customer $customer): JsonResponse
    {
        $addresses = $customer->customer_addresses()->get()->map(fn ($a) => [
            'id' => $a->id,
            'label' => trim(($a->label ? $a->label . ' · ' : '') . $a->address_line1 . ($a->city ? ', ' . $a->city : '')),
            'line' => trim($a->address_line1 . ' ' . ($a->address_line2 ?? '')),
            'city' => $a->city, 'state' => $a->state, 'postal_code' => $a->postal_code,
            'recipient' => $a->recipient_name, 'phone' => $a->phone, 'is_default' => (bool) $a->is_default,
        ])->values();

        $contacts = [];
        if (Schema::hasTable('customer_contacts') && method_exists($customer, 'contacts')) {
            $contacts = $customer->contacts()->get()->map(fn ($c) => [
                'id' => $c->id, 'label' => $c->name, 'name' => $c->name, 'position' => $c->position,
                'email' => $c->email, 'phone' => $c->phone, 'is_primary' => (bool) $c->is_primary,
            ])->values();
        }

        $deals = \App\Models\Deal::with('stage:id,name')->where('customer_id', $customer->id)->where('status', 'open')
            ->latest('id')->limit(50)->get()->map(fn ($d) => [
                'id' => $d->id, 'label' => $d->folio . ' · ' . $d->name, 'folio' => $d->folio, 'name' => $d->name,
                'stage' => optional($d->stage)->name, 'amount' => (float) $d->amount,
                'expected_close_date' => optional($d->expected_close_date)->toDateString(),
            ])->values();

        $projects = \App\Models\Project::where('customer_id', $customer->id)->latest('id')->limit(50)
            ->get(['id', 'project_number', 'name', 'status'])
            ->map(fn ($p) => ['id' => $p->id, 'label' => trim($p->project_number . ' · ' . $p->name, ' ·'), 'status' => $p->status])->values();

        return response()->json([
            'customer' => self::customerChip($customer),
            'origin' => self::originOf($customer),
            'addresses' => $addresses,
            'contacts' => $contacts,
            'deals' => $deals,
            'projects' => $projects,
            'receivables' => $this->receivablesSummary($customer),
        ]);
    }

    /** Saldo, antigüedad (Corriente, 1–30, 31–60, 61–90, +90) y días de crédito de la CxC más reciente, en MXN. */
    private function receivablesSummary(Customer $customer): array
    {
        $empty = ['balance' => 0, 'credit_days' => null, 'aging' => ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'over90' => 0], 'open' => []];
        if (! Schema::hasTable('receivables')) {
            return $empty;
        }
        $rows = DB::table('receivables')->where('customer_id', $customer->id)->where('balance', '>', 0)
            ->whereNotIn('status', ['cancelada', 'pagada'])
            ->orderBy('due_date')->get(['id', 'number', 'due_date', 'balance', 'currency', 'exchange_rate', 'status']);
        $aging = $empty['aging'];
        $balance = 0.0;
        foreach ($rows as $r) {
            $amt = (float) $r->balance * (($r->currency ?? 'MXN') === 'USD' ? (float) ($r->exchange_rate ?: 1) : 1);
            $balance += $amt;
            $late = $r->due_date ? (int) \Carbon\Carbon::parse($r->due_date)->startOfDay()->diffInDays(today(), false) : 0;
            $bucket = $late <= 0 ? 'current' : ($late <= 30 ? 'd30' : ($late <= 60 ? 'd60' : ($late <= 90 ? 'd90' : 'over90')));
            $aging[$bucket] += $amt;
        }
        $lastDays = DB::table('receivables')->where('customer_id', $customer->id)->whereNotNull('credit_days')->latest('id')->value('credit_days');

        return [
            'balance' => round($balance, 2),
            'credit_days' => $lastDays !== null ? (int) $lastDays : null,
            'aging' => array_map(fn ($v) => round($v, 2), $aging),
            'open' => $rows->take(10)->map(fn ($r) => ['number' => $r->number, 'due_date' => $r->due_date, 'balance' => (float) $r->balance, 'currency' => $r->currency, 'status' => $r->status])->values(),
        ];
    }

    /**
     * Disponibilidad por almacén (solo lectura): ?product_ids[]=…
     * → {warehouses: [{id, name, code}], stock: {pid: {total, by_warehouse: {wid: {free, reserved, quality, blocked}}}}}
     * Fuentes: free = warehouse_product_stock.quantity; reserved = reservas activas de stock_reservations (módulo
     * MRP; las que no tienen almacén se cuentan en el almacén predeterminado). El sistema no maneja stock en
     * calidad ni bloqueado: quality y blocked van en 0. total = products.stock, como antes.
     */
    public function availability(Request $request): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('product_ids', []))));
        if (! $ids) {
            return response()->json(['warehouses' => [], 'stock' => (object) []]);
        }
        $warehouses = Schema::hasTable('warehouses')
            ? DB::table('warehouses')->where('is_active', true)->orderBy('id')->get()
                ->map(fn ($w) => ['id' => (int) $w->id, 'name' => $w->name, 'code' => QuoteV2Presenter::warehouseCode($w)])->values()
            : collect();
        $blank = ['free' => 0, 'reserved' => 0, 'quality' => 0, 'blocked' => 0];
        $stock = [];
        foreach ($ids as $id) {
            foreach ($warehouses as $w) {
                $stock[$id][$w['id']] = $blank;
            }
        }
        if (Schema::hasTable('warehouse_product_stock')) {
            foreach (DB::table('warehouse_product_stock')->whereIn('product_id', $ids)->get(['product_id', 'warehouse_id', 'quantity']) as $r) {
                $stock[$r->product_id][$r->warehouse_id] = ($stock[$r->product_id][$r->warehouse_id] ?? $blank);
                $stock[$r->product_id][$r->warehouse_id]['free'] = (int) $r->quantity;
            }
        }
        if (Schema::hasTable('stock_reservations')) {
            $defaultWid = null;
            $rows = DB::table('stock_reservations')->whereIn('product_id', $ids)->where('status', 'activa')
                ->selectRaw('product_id, warehouse_id, SUM(quantity) q')->groupBy('product_id', 'warehouse_id')->get();
            foreach ($rows as $r) {
                $wid = $r->warehouse_id;
                if (! $wid) {
                    if ($defaultWid === null) {
                        try {
                            $defaultWid = app(\App\Services\InventoryService::class)->defaultWarehouseId();
                        } catch (\Throwable $e) {
                            $defaultWid = 0;
                        }
                    }
                    $wid = $defaultWid;
                }
                if (! $wid) {
                    continue;
                }
                $stock[$r->product_id][$wid] = ($stock[$r->product_id][$wid] ?? $blank);
                $stock[$r->product_id][$wid]['reserved'] += (int) round((float) $r->q);
            }
        }
        $totals = \App\Models\Products::whereIn('id', $ids)->pluck('stock', 'id');
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['total' => (int) ($totals[$id] ?? 0), 'by_warehouse' => (object) ($stock[$id] ?? [])];
        }

        return response()->json(['warehouses' => $warehouses, 'stock' => $out]);
    }

    /** Copiar (Ctrl+D) / «Copiar como nueva»: borrador nuevo sin folio previo, sin vigencia, sin documentos ligados. */
    public function copy(Request $request, Quote $quote): JsonResponse
    {
        $quote->load('items');
        $copy = DB::transaction(function () use ($quote, $request) {
            $attrs = collect($quote->getAttributes())->except([
                'id', 'quote_number', 'status', 'created_at', 'updated_at', 'sent_at', 'last_reminder_sent_at', 'accepted_at',
                'rejected_at', 'converted_to_order_id', 'visitor_uuid', 'visitor_uuid_confidence', 'lead_id', 'valid_until',
            ])->all();
            $new = new Quote();
            $new->forceFill($attrs + [
                'quote_number' => app(QuoteService::class)->generateQuoteNumber(),
                'status' => 'draft',
                'created_by_user_id' => $request->user()->id,
            ])->save();
            foreach ($quote->items as $i => $it) {
                $row = collect($it->getAttributes())->except(['id', 'quote_id', 'created_at', 'updated_at'])->all();
                (new QuoteItem())->forceFill($row + ['quote_id' => $new->id])->save();
            }

            return $new;
        });

        return response()->json([
            'ok' => true, 'id' => $copy->id, 'quote_number' => $copy->quote_number,
            'redirect' => route('admin.quotes-v2.edit', $copy),
            'message' => "Copia creada como {$copy->quote_number} (Borrador, sin vigencia).",
        ]);
    }
}

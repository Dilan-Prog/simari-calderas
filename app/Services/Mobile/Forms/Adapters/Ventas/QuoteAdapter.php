<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Http\Controllers\Backend\QuoteController;
use App\Http\Controllers\Backend\ServiceMigrationController;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\EmailTemplate;
use App\Models\Products;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteTerm;
use App\Models\ServicePage;
use App\Services\LeadDealService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\ProjectService;
use App\Services\QuoteService;
use App\Services\QuoteTermsComposer;
use App\Services\ServiceMigration\ServiceIdService;
use App\Services\WorkflowEngineService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Cotizaciones (COT) desde la app. Mismas reglas que Backend\QuoteController
 * (store/update/updateStatus/sendEmail): el folio y los totales los calcula
 * QuoteService; las partidas se reemplazan completas al editar.
 */
class QuoteAdapter extends BaseAdapter
{
    /** update() reemplaza todas las partidas: siempre se compara la versión. */
    public bool $alwaysCheckVersion = true;

    public function __construct(
        private QuoteService $quotes,
        private QuoteTermsComposer $terms,
    ) {
    }

    // ── Valores para editar ─────────────────────────────────────────────

    public function values(Model $record): array
    {
        /** @var Quote $record */
        $record->loadMissing('items');
        $sel = is_array($record->terms_selection) ? $record->terms_selection : null;

        $out = [];
        foreach (['customer_id', 'guest_name', 'guest_company', 'guest_email', 'guest_phone', 'guest_rfc',
                  'currency', 'notes', 'service_page_id', 'project_id', 'delivery_time'] as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        foreach (['exchange_rate', 'tax_rate', 'isr_retention_rate', 'discount_total'] as $key) {
            $out[$key] = $record->getAttribute($key) !== null ? (float) $record->getAttribute($key) : null;
        }
        $out['valid_until'] = $record->valid_until?->format('Y-m-d');
        $out['items'] = $record->items->map(fn ($i) => [
            'product_id'       => $i->product_id,
            'service_page_id'  => $i->service_page_id,
            'product_name'     => $i->product_name,
            'product_sku'      => $i->product_sku,
            'quantity'         => (int) $i->quantity,
            'unit_price'       => (float) $i->unit_price,
            'discount_percent' => (float) $i->discount_percent,
            'notes'            => $i->notes,
            'delivery_time'    => $i->delivery_time,
            'line_total'       => (float) $i->line_total, // solo lectura
        ])->values()->all();
        $out['term_ids'] = $sel ? array_values(array_map('intval', $sel['term_ids'] ?? [])) : [];
        // Cotización antigua (sin selección): el texto completo pasa como personalizado, igual que el panel.
        $out['terms_custom'] = $sel ? (string) ($sel['custom'] ?? '') : (string) $record->terms_conditions;
        $out['deal_id'] = DB::table('deal_quote')->where('quote_id', $record->id)->orderByDesc('id')->value('deal_id');

        return $out;
    }

    // ── Alta / edición ──────────────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        $payload = $this->buildPayload($data, null);

        $quote = RetryOnDuplicate::run(fn () => $this->quotes->store($payload['quote'], $ctx->user->id), 3);
        $this->afterSave($quote, $payload, null);

        if (! empty($payload['deal_id']) && ($deal = Deal::find($payload['deal_id']))) {
            app(LeadDealService::class)->attachQuote($deal, $quote);
        }

        return $quote->fresh('items');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Quote $record */
        if (! $record->isEditable($ctx->user)) {
            throw new ConflictException(
                'Esta cotización ya no se puede editar en su estatus actual («' . Quote::statusLabel($record->status) . '»); solo un administrador puede hacerlo.',
                $record->updated_at?->toIso8601String(),
                $this->values($record),
            );
        }

        $oldProjectId = $record->project_id;
        $payload = $this->buildPayload($data, $record);
        $quote = $this->quotes->update($record, $payload['quote']);
        $this->afterSave($quote, $payload, $oldProjectId);

        return $quote->fresh('items');
    }

    /** Las cotizaciones no se borran desde la app (en el panel «eliminar» = rechazar). */
    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Las cotizaciones no se eliminan desde la app.');
    }

    /**
     * Valida con las reglas del panel y arma el arreglo que espera QuoteService.
     *
     * @return array{quote: array, project_id: ?int, project_given: bool, deal_id: ?int}
     */
    private function buildPayload(array $data, ?Quote $existing): array
    {
        $updating = $existing !== null;

        // Edición: lo que la app no manda se conserva (QuoteService::update pone `?? null`).
        // Partidas y términos no: las partidas siempre llegan completas y los términos tienen su propia regla.
        if ($updating) {
            $current = $this->values($existing);
            unset($current['items'], $current['term_ids'], $current['terms_custom'], $current['deal_id'], $current['project_id'], $current['service_page_id']);
            $data += $current;
        }

        // Datos del receptor vacíos: se toman del cliente (el asistente del panel los precarga igual).
        if (! empty($data['customer_id']) && is_numeric($data['customer_id']) && ($c = Customer::find((int) $data['customer_id']))) {
            $prefill = [
                'guest_name'    => trim($c->first_name . ' ' . $c->last_name),
                'guest_email'   => $c->email,
                'guest_phone'   => $c->phone,
                'guest_company' => $c->company,
                'guest_rfc'     => $c->rfc,
            ];
            foreach ($prefill as $k => $v) {
                if (blank($data[$k] ?? null) && filled($v) && ! ($updating && array_key_exists($k, $data))) {
                    $data[$k] = $v;
                }
            }
        }
        if (! $updating) {
            $data['currency'] = $data['currency'] ?? 'MXN';
            $data['tax_rate'] = $data['tax_rate'] ?? Products::ivaRate();
        }
        if (blank($data['exchange_rate'] ?? null)) {
            $data['exchange_rate'] = $existing?->exchange_rate ?: Products::exchangeRate();
        }

        $rules = [
            'customer_id'        => [$updating ? 'nullable' : 'required', 'integer', 'exists:customers,id'],
            'service_page_id'    => ['nullable', 'integer', ServiceMigrationController::servicePageRule($existing?->service_page_id)],
            'guest_name'         => 'required|string|max:180',
            'guest_email'        => 'nullable|email|max:255',
            'guest_phone'        => 'nullable|string|max:30',
            'guest_company'      => 'nullable|string|max:255',
            'guest_rfc'          => 'nullable|string|max:20',
            'valid_until'        => 'nullable|date',
            'delivery_time'      => 'nullable|string|max:150',
            'tax_rate'           => 'required|numeric|min:0|max:100',
            'discount_total'     => 'nullable|numeric|min:0',
            'isr_retention_rate' => 'nullable|numeric|min:0|max:100',
            'currency'           => 'required|in:MXN,USD',
            'exchange_rate'      => 'required|numeric|min:0.01',
            'notes'              => 'nullable|string',
            'term_ids'           => 'nullable|array',
            'term_ids.*'         => 'integer|exists:quote_terms,id',
            'terms_custom'       => 'nullable|string|max:20000',
            'project_id'         => 'nullable|integer|exists:projects,id',
            'deal_id'            => 'nullable|integer|exists:deals,id,deleted_at,NULL',
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'nullable|integer|exists:products,id',
            'items.*.service_page_id'  => 'nullable|integer|exists:service_pages,id',
            'items.*.product_name'     => 'nullable|string|max:255',
            'items.*.product_sku'      => 'nullable|string|max:100',
            'items.*.quantity'         => 'required|integer|min:1',
            'items.*.unit_price'       => 'required|numeric|min:0',
            'items.*.discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.notes'            => 'nullable|string',
            'items.*.delivery_time'    => 'nullable|string|max:150',
        ];
        $v = Validator::make($data, $rules, [
            'items.required' => 'Debe agregar al menos un producto.',
            'items.min'      => 'Debe agregar al menos un producto.',
        ], [
            'customer_id' => 'cliente', 'guest_name' => 'receptor', 'tax_rate' => 'IVA', 'exchange_rate' => 'tipo de cambio',
            'currency' => 'moneda', 'items' => 'partidas',
        ]);
        $validated = $v->validate();

        // Partidas: nombre/SKU del catálogo si vienen vacíos; importes calculados aquí, no en el teléfono.
        $taxRate = (float) $validated['tax_rate'];
        $items = [];
        $errors = [];
        foreach (array_values($validated['items']) as $i => $item) {
            $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
            $serviceId = ! empty($item['service_page_id']) ? (int) $item['service_page_id'] : null;
            if ($productId && $serviceId) {
                $errors["items.$i.product_id"] = 'Elige un producto o un servicio, no ambos.';
                continue;
            }
            $name = trim((string) ($item['product_name'] ?? ''));
            $sku = $item['product_sku'] ?? null;
            if ($productId && ($name === '' || blank($sku))) {
                $p = Products::find($productId, ['id', 'name', 'sku']);
                $name = $name !== '' ? $name : (string) $p?->name;
                $sku = filled($sku) ? $sku : $p?->sku;
            }
            if ($serviceId && $name === '') {
                $name = (string) ServicePage::whereKey($serviceId)->value('name');
            }
            if ($name === '') {
                $errors["items.$i.product_name"] = 'Escribe el concepto de la partida.';
                continue;
            }
            $qty = (int) $item['quantity'];
            $price = (float) $item['unit_price'];
            $disc = (float) ($item['discount_percent'] ?? 0);
            $line = [
                'product_id'       => $productId,
                'service_page_id'  => $serviceId,
                'product_name'     => $name,
                'product_sku'      => $sku,
                'quantity'         => $qty,
                'unit_price'       => $price,
                'discount_percent' => $disc,
                // Igual que el asistente del panel: el IVA de cada línea es el de la cotización.
                'tax_percent'      => $taxRate,
                'line_total'       => round($qty * $price * (1 - $disc / 100), 2),
                'notes'            => $item['notes'] ?? null,
            ];
            // Tiempo de entrega de la partida: solo si la app lo manda. Si no, QuoteService conserva
            // el de la partida anterior (edición) o toma el estimado del producto (alta).
            if (array_key_exists('delivery_time', $item)) {
                $line['delivery_time'] = $item['delivery_time'];
            }
            $items[] = $line;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $quote = [];
        foreach (['customer_id', 'guest_name', 'guest_email', 'guest_phone', 'guest_company', 'guest_rfc', 'valid_until',
                  'delivery_time', 'tax_rate', 'discount_total', 'isr_retention_rate', 'currency', 'exchange_rate', 'notes'] as $k) {
            if (array_key_exists($k, $validated)) {
                $quote[$k] = $validated[$k];
            }
        }
        if (array_key_exists('service_page_id', $data)) {
            $quote['service_page_id'] = $validated['service_page_id'] ?? null;
        }
        $quote['items'] = $items;

        // Términos: misma composición que applyTermsSelection() del panel.
        if (array_key_exists('term_ids', $data) || array_key_exists('terms_custom', $data)) {
            $ids = $this->terms->normalizeIds((array) ($validated['term_ids'] ?? []));
            $custom = trim((string) ($validated['terms_custom'] ?? ''));
            $quote['terms_conditions'] = $this->terms->compose($ids, $custom) ?: null;
            $quote['terms_selection'] = ['term_ids' => $ids, 'custom' => $custom];
        } elseif (! $updating) {
            // Alta sin elegir: los términos predeterminados (el panel los preselecciona).
            $ids = QuoteTerm::active()->ordered()->where('is_default', true)->pluck('id')->all();
            $quote['terms_conditions'] = $this->terms->compose($ids, '') ?: null;
            $quote['terms_selection'] = ['term_ids' => $ids, 'custom' => ''];
        } else {
            $quote['terms_conditions'] = $existing->terms_conditions;
            $quote['terms_selection'] = $existing->terms_selection;
        }

        // Modo nuevo de servicios (Setting services.new_mode).
        $effectiveServiceId = array_key_exists('service_page_id', $data) ? ($quote['service_page_id'] ?? null) : $existing?->service_page_id;
        if ($errs = app(ServiceIdService::class)->newModeItemErrors($items, $effectiveServiceId ? (int) $effectiveServiceId : null, $existing)) {
            throw ValidationException::withMessages(['items' => implode(' ', $errs)]);
        }

        return [
            'quote'         => $quote,
            'project_given' => array_key_exists('project_id', $data),
            'project_id'    => isset($validated['project_id']) ? (int) $validated['project_id'] : null,
            'deal_id'       => $updating ? null : (isset($validated['deal_id']) ? (int) $validated['deal_id'] : null),
        ];
    }

    private function afterSave(Quote $quote, array $payload, ?int $oldProjectId): void
    {
        // Atribución de anuncios (visitor_uuid): el mismo método privado del panel, sin duplicarlo.
        $controller = app(QuoteController::class);
        (function (Quote $q) {
            $this->resolveVisitorUuidForQuote($q);
        })->call($controller, $quote->fresh());

        // Proyecto: igual que ProjectController::linkDocument (desasocia el anterior y asocia el nuevo).
        if ($payload['project_given'] && (int) $oldProjectId !== (int) $payload['project_id']) {
            $projects = app(ProjectService::class);
            $quote->refresh();
            if ($oldProjectId && ($old = Project::find($oldProjectId))) {
                $projects->detach($old, $quote);
            }
            if ($payload['project_id']) {
                $projects->attach(Project::findOrFail($payload['project_id']), $quote->refresh());
            }
        }
    }

    // ── Acciones ────────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Quote $record */
        return match ($action) {
            'mark_sent'     => $this->markSent($record, $ctx),
            'mark_rejected' => $this->markRejected($record, $ctx),
            'send_email'    => $this->sendEmail($record),
            'accept'        => $this->accept($record),
            default         => parent::action($action, $record, $data, $ctx),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var Quote $record */
        return match ($action) {
            'mark_sent', 'mark_rejected', 'accept' => $record->status !== 'accepted',
            'send_email' => $record->has_email,
            default => true,
        };
    }

    /** Igual que updateStatus('sent'): reinicia el reloj del seguimiento automático. */
    private function markSent(Quote $quote, WriteContext $ctx): Quote
    {
        $this->ensureNotAccepted($quote);

        DB::transaction(function () use ($quote, $ctx) {
            $quote->update(['status' => 'sent', 'sent_at' => $ctx->occurredAt]);
            app(WorkflowEngineService::class)->resetCompletedFollowUps($quote, 'quote');
        });

        return $quote->fresh();
    }

    /** Igual que updateStatus('rejected'): rejected_at solo la primera vez. */
    private function markRejected(Quote $quote, WriteContext $ctx): Quote
    {
        $this->ensureNotAccepted($quote);

        $attributes = ['status' => 'rejected'];
        if (! $quote->rejected_at) {
            $attributes['rejected_at'] = $ctx->occurredAt;
        }
        $quote->update($attributes);

        return $quote->fresh();
    }

    /** Una cotización aceptada ya generó su pedido: un cambio encolado sin internet no debe deshacerla. */
    private function ensureNotAccepted(Quote $quote): void
    {
        if ($quote->status === 'accepted') {
            throw new ConflictException(
                'La cotización ya fue aceptada (y generó su pedido); no se cambió su estado.',
                $quote->updated_at?->toIso8601String(),
                $this->values($quote),
            );
        }
    }

    /** Envío por correo (solo con internet): el mismo QuoteController::sendEmail del panel. */
    private function sendEmail(Quote $quote): Quote
    {
        $quote->loadMissing('customer');
        if (blank($quote->customer?->email ?: $quote->guest_email)) {
            throw new DomainException('La cotización no tiene correo de destino (cliente ni receptor).');
        }
        if (! EmailTemplate::where('system_key', 'quote_manual_send')->exists()) {
            throw new DomainException('Falta la plantilla de correo «quote_manual_send» en Email Marketing.');
        }

        app(QuoteController::class)->sendEmail($quote);

        return $quote->fresh();
    }

    /**
     * Aceptar (solo con internet): el mismo QuoteController::updateStatus('accepted') del panel
     * (transacción + QuoteService::processAcceptance + conversión a Google). Idempotente.
     */
    private function accept(Quote $quote): Quote
    {
        if ($quote->status === 'accepted') {
            return $quote;
        }

        $request = Request::create('/', 'PATCH', ['status' => 'accepted']);
        app(QuoteController::class)->updateStatus($request, $quote);

        return $quote->fresh();
    }

    // ── Catálogo de productos con precio (source.callback del motor) ────

    /**
     * Opciones del campo `items.product_id`: activos (y sin productos-servicio en el modo nuevo),
     * con el precio sugerido sin IVA y convertido a la moneda del documento — misma lógica que
     * QuoteController::searchProducts del panel (12 resultados, sin paginar).
     * La app manda la moneda y el tipo de cambio del formulario como `?currency=&exchange_rate=`
     * en GET /modulos/quotes/catalogo/items.product_id (sin ellos: MXN y el tipo de cambio vigente).
     *
     * @param  array{q?:string, ids?:array, currency?:string, exchange_rate?:float|string}  $args
     */
    public static function productOptions(array $args): array
    {
        $currency = $args['currency'] ?? request()->query('currency');
        $currency = in_array($currency, ['MXN', 'USD'], true) ? $currency : 'MXN';
        $rate = $args['exchange_rate'] ?? request()->query('exchange_rate');
        $rate = is_numeric($rate) && (float) $rate > 0 ? (float) $rate : null;

        // Resolver etiquetas de valores ya elegidos (aunque el producto ya no esté activo).
        if (! empty($args['ids'])) {
            return ['data' => Products::whereIn('id', (array) $args['ids'])->get(['id', 'name', 'sku'])
                ->map(fn ($p) => ['value' => $p->id, 'label' => $p->name, 'subtitle' => $p->sku])->values()->all(),
                'current_page' => 1, 'last_page' => 1];
        }

        $request = Request::create('/', 'GET', array_filter([
            'q' => (string) ($args['q'] ?? ''), 'currency' => $currency, 'exchange_rate' => $rate,
        ], fn ($v) => $v !== null));
        $rows = app(QuoteController::class)->searchProducts($request)->getData(true);

        return [
            'data' => array_map(fn ($p) => [
                'value'    => $p['id'],
                'label'    => $p['name'],
                'subtitle' => $p['sku'],
                'price'    => $p['price'], // sin IVA, en la moneda del documento
                'currency' => $currency,
                'stock'    => $p['stock'],
            ], $rows),
            'current_page' => 1,
            'last_page'    => 1,
        ];
    }
}

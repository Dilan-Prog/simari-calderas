<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\Quote;
use App\Models\Products;
use App\Models\Setting;
use App\Models\ServicePage;
use App\Services\EmailTemplateService;
use App\Services\EmailTrackingService;
use App\Services\QuoteService;
use App\Services\ServiceMigration\ServiceIdService;
use App\Support\ServiceProductDetector;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuoteController extends Controller
{
    public function __construct(private QuoteService $quoteService) {}

    public function index(Request $request)
    {
        $query = Quote::with(['createdBy', 'lead:id,source'])->latest();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $like = '%' . addcslashes($search, '\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('quote_number', 'like', $like)
                  ->orWhere('guest_name', 'like', $like)
                  ->orWhere('guest_company', 'like', $like)
                  ->orWhere('guest_email', 'like', $like)
                  ->orWhere('guest_phone', 'like', $like)
                  // Cotizaciones ligadas a un cliente registrado (p. ej. las de la bandeja de leads).
                  ->orWhereHas('customer', function ($c) use ($like) {
                      $c->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])
                        ->orWhere('company', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $from = $this->parseFilterDate($request->input('date_from'));
        $to = $this->parseFilterDate($request->input('date_to'));
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from) {
            $query->where('created_at', '>=', $from->startOfDay());
        }
        if ($to) {
            // Incluye el día final completo.
            $query->where('created_at', '<=', $to->endOfDay());
        }

        $quotes = $query->paginate(15)->withQueryString();

        $visibleColumns = \App\Models\UserColumnPreference::where('user_id', auth()->id())
            ->where('table_key', 'quotes.index')
            ->value('columns');

        return view('admin.quotes.index', compact('quotes', 'visibleColumns'));
    }

    private function parseFilterDate($value): ?\Carbon\Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return \Carbon\Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function create(Request $request)
    {
        $customers = \App\Models\Customer::select('id', 'first_name', 'last_name', 'email', 'phone', 'rfc', 'company', 'tipo_persona')
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get();

        // Tipo de cambio USD→MXN vigente al momento de crear el formulario —
        // solo un valor por defecto para el campo editable; se guarda lo que
        // el usuario deje en el campo al momento de enviar el form, no esto.
        $defaultExchangeRate = Products::exchangeRate();

        // Cliente preseleccionado (p. ej. desde la Bandeja de leads): solo clientes activos.
        $prefillCustomer = $request->filled('customer_id')
            ? $customers->firstWhere('id', (int) $request->input('customer_id'))
            : null;

        // Texto predeterminado de términos y condiciones (Configuración ERP) para precargar el campo.
        $defaultTerms = (string) Setting::get(ErpSettingController::QUOTE_TERMS_KEY, '');
        $quoteTerms = \App\Models\QuoteTerm::active()->ordered()->get(['id', 'title', 'body', 'applies_to', 'is_default']);
        $selectedTermIds = $quoteTerms->where('is_default', true)->pluck('id')->values()->all();
        $customTerms = '';

        // Desde un correo de la Bandeja de leads: precarga las notas internas con el contexto del correo recibido.
        $prefillNotes = '';
        if ($request->filled('from_email') && $request->filled('from_lead')) {
            $mail = \App\Models\LeadInboundEmail::where('lead_id', (int) $request->input('from_lead'))
                ->whereKey((int) $request->input('from_email'))
                ->first();
            if ($mail) {
                $who = trim(($mail->from_name ? $mail->from_name . ' ' : '') . ($mail->from_email ?? ''));
                $when = ($mail->received_at ?? $mail->created_at)?->format('d/m/Y H:i');
                $prefillNotes = 'Solicitud por correo: ' . ($mail->subject ?: '(sin asunto)')
                    . ' (' . trim($who . ($when ? ', ' . $when : ''), ', ') . ')';
            }
        }

        return view('admin.quotes.create', compact('customers', 'defaultExchangeRate', 'prefillCustomer', 'defaultTerms', 'prefillNotes', 'quoteTerms', 'selectedTermIds', 'customTerms'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_id'      => 'required|exists:customers,id',
            'service_page_id'  => ['nullable', ServiceMigrationController::servicePageRule()],
            'guest_name'       => 'required|string|max:180',
            'guest_email'      => 'nullable|email|max:255',
            'guest_phone'      => 'nullable|string|max:30',
            'guest_company'    => 'nullable|string|max:255',
            'guest_rfc'        => 'nullable|string|max:20',
            'valid_until'      => 'nullable|date',
            'delivery_time'    => 'nullable|string|max:150',
            'delivery_date'    => 'nullable|date',
            'tax_rate'         => 'required|numeric|min:0|max:100',
            'discount_total'   => 'nullable|numeric|min:0',
            // FIX: ISR retention — only meaningful (and only enabled in the
            // UI) when the selected customer is persona moral, but always
            // validated as a plain optional percentage server-side.
            'isr_retention_rate' => 'nullable|numeric|min:0|max:100',
            'currency'         => 'required|in:MXN,USD',
            'exchange_rate'    => 'required|numeric|min:0.01',
            'notes'            => \App\Support\QuoteCatalogs::noteRule(\App\Support\QuoteCatalogs::NOTES_MAX),
            'terms_conditions' => 'nullable|string',
            'terms_present'    => 'nullable|boolean',
            'term_ids'         => 'nullable|array',
            'term_ids.*'       => 'integer|exists:quote_terms,id',
            'terms_custom'     => 'nullable|string|max:20000',
            'items_json'       => 'required|json',
            'deal_id'          => 'nullable|exists:deals,id',
            'embed'            => 'nullable|boolean',
        ] + \App\Support\QuoteCatalogs::rules(), \App\Support\QuoteCatalogs::messages());

        $items = json_decode($request->items_json, true);

        if (empty($items)) {
            return $this->itemsError($request, 'Debe agregar al menos un producto.');
        }
        if ($error = $this->normalizeV2Items($request, $items)) {
            return $this->itemsError($request, $error);
        }

        $data = $request->only([
            'customer_id', 'guest_name', 'guest_email', 'guest_phone', 'guest_company',
            'guest_rfc', 'valid_until', 'delivery_time', 'delivery_date', 'tax_rate', 'discount_total', 'isr_retention_rate',
            'currency', 'exchange_rate', 'notes', 'terms_conditions', 'service_page_id',
        ]) + \App\Support\QuoteCatalogs::extract($request);
        $data['items'] = $items;
        $this->applyTermsSelection($request, $data);

        // Modo nuevo: los servicios salen de las páginas de servicio y exigen Servicio ID.
        if ($errors = app(ServiceIdService::class)->newModeItemErrors($items, $data['service_page_id'] ?? null)) {
            return $this->itemsError($request, implode(' ', $errors));
        }

        $quote = $this->quoteService->store($data, auth()->id());
        $this->resolveVisitorUuidForQuote($quote);
        $this->linkProjectFromRequest($request, $quote, null);

        if ($request->filled('deal_id') && $deal = \App\Models\Deal::find($request->input('deal_id'))) {
            app(\App\Services\LeadDealService::class)->attachQuote($deal, $quote);
        }

        // Cotizaciones v2 (diseño SAP): guarda por AJAX y recibe JSON.
        if ($request->expectsJson()) {
            return $this->savedJson($quote, "Cotización {$quote->quote_number} creada como Borrador.", 201);
        }

        if ($request->boolean('embed')) {
            return redirect()->route('admin.quotes.embedded-saved', $quote);
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "Cotización {$quote->quote_number} creada exitosamente.");
    }

    /**
     * Si el formulario envia la seleccion de terminos (terms_present, term_ids o terms_custom), el servidor compone
     * terms_conditions con QuoteTermsComposer y guarda terms_selection. Si no, se respeta terms_conditions tal cual.
     */
    private function applyTermsSelection(Request $request, array &$data): void
    {
        if (!($request->has('terms_present') || $request->has('term_ids') || $request->has('terms_custom'))) {
            return;
        }
        $composer = app(\App\Services\QuoteTermsComposer::class);
        $ids = $composer->normalizeIds((array) $request->input('term_ids', []));
        $custom = trim((string) $request->input('terms_custom', ''));

        $data['terms_conditions'] = $composer->compose($ids, $custom) ?: null;
        $data['terms_selection'] = ['term_ids' => $ids, 'custom' => $custom];
    }

    /** Vista previa JSON del texto compuesto (misma logica que al guardar): ?term_ids[]=1&custom=... */
    public function termsPreview(Request $request)
    {
        $text = app(\App\Services\QuoteTermsComposer::class)
            ->compose((array) $request->input('term_ids', []), (string) $request->input('custom', ''));

        return response()->json(['text' => $text]);
    }

    /** Pantalla mínima (iframe) que avisa a la página padre que la cotización se guardó. */
    public function embeddedSaved(Quote $quote)
    {
        return view('admin.quotes.embedded-saved', compact('quote'));
    }

    /**
     * Resuelve y guarda visitor_uuid/visitor_uuid_confidence de una
     * cotización recién creada/editada, para atribución de conversiones de
     * Google Ads:
     *  - Cliente identificado con visitor_uuid propio -> copia exacta.
     *  - Invitado (guest_email/guest_phone) -> busca en carts un
     *    contact_email/contact_phone que coincida (normalizado) y que ya
     *    tenga visitor_uuid, tomando el más reciente si hay varios.
     *  - Sin match en ninguno de los dos casos: deja ambos campos en null,
     *    no es un error.
     */
    private function resolveVisitorUuidForQuote(Quote $quote): void
    {
        if ($quote->customer_id) {
            $customer = \App\Models\Customer::find($quote->customer_id);

            if ($customer && $customer->visitor_uuid !== null) {
                $quote->update([
                    'visitor_uuid'            => $customer->visitor_uuid,
                    'visitor_uuid_confidence' => 'exact',
                ]);
            }

            return;
        }

        $cart = null;

        if ($quote->guest_email) {
            $email = strtolower(trim($quote->guest_email));

            $cart = \App\Models\Cart::whereNotNull('visitor_uuid')
                ->whereRaw('LOWER(TRIM(contact_email)) = ?', [$email])
                ->latest('id')
                ->first();
        }

        if (!$cart && $quote->guest_phone) {
            $phone = preg_replace('/\D/', '', $quote->guest_phone);

            if ($phone !== '') {
                $cart = \App\Models\Cart::whereNotNull('visitor_uuid')
                    ->whereNotNull('contact_phone')
                    ->latest('id')
                    ->get()
                    ->first(fn ($c) => preg_replace('/\D/', '', $c->contact_phone) === $phone);
            }
        }

        if ($cart) {
            $quote->update([
                'visitor_uuid'            => $cart->visitor_uuid,
                'visitor_uuid_confidence' => 'matched_by_contact',
            ]);
        }
    }

    public function show(Quote $quote)
    {
        $quote->load('items', 'createdBy', 'customer', 'servicePage');

        $customers = $quote->customer_id ? collect() : \App\Models\Customer::select('id', 'first_name', 'last_name', 'company')
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get();

        $activities = $this->quoteActivities($quote);

        return view('admin.quotes.show', compact('quote', 'customers', 'activities'));
    }

    /**
     * Línea de tiempo de envíos de esta cotización, combinando dos fuentes
     * que no se tocan entre sí en el resto del código:
     *  - Envíos MANUALES (botón "Enviar por correo" o el selector "Cambiar
     *    Estado" -> Enviada): ambos terminan en el mismo $quote->update(...),
     *    que LogsActivity ya registra genéricamente en SystemLog como un
     *    'updated' -- se filtra por la presencia de 'sent_at' en new_value
     *    (la señal confiable de "aquí hubo un (re)envío", a diferencia de
     *    'status' que puede no cambiar si ya estaba en 'sent').
     *  - Recordatorios AUTOMÁTICOS (workflow tipo 'quote'): WorkflowEnrollment
     *    de esta cotización -> WorkflowEnrollmentLog con action_taken
     *    send_email/send_whatsapp_message.
     * No unifica en una sola tabla a propósito -- son dos mecanismos ya
     * existentes en el sistema, esto solo los combina para mostrarlos.
     */
    private function quoteActivities(Quote $quote): \Illuminate\Support\Collection
    {
        $manual = \App\Models\SystemLog::where('entity_type', 'quote')
            ->where('entity_id', $quote->id)
            ->where('action', 'updated')
            ->with('performedBy')
            ->get()
            ->filter(fn ($log) => array_key_exists('sent_at', $log->new_value ?? []))
            ->map(fn ($log) => [
                'type'      => 'manual',
                'label'     => 'Cotización enviada manualmente',
                'detail'    => $log->performedBy ? "por {$log->performedBy->full_name}" : null,
                'at'        => $log->performed_at,
                'preview'    => 'email',
                'preview_id' => null,
            ]);

        $enrollmentIds = \App\Models\WorkflowEnrollment::where('enrollable_type', Quote::class)
            ->where('enrollable_id', $quote->id)
            ->pluck('workflow_id', 'id');

        $automated = \App\Models\WorkflowEnrollmentLog::whereIn('enrollment_id', $enrollmentIds->keys())
            ->whereIn('action_taken', ['send_email', 'send_whatsapp_message'])
            ->with('enrollment.workflow')
            ->get()
            ->map(function ($log) {
                $channel = $log->action_taken === 'send_email' ? 'correo' : 'WhatsApp';
                $workflowName = $log->enrollment?->workflow?->name ?? 'Automatización';
                $resultLabel = match ($log->result) {
                    'success' => 'enviado',
                    'skipped' => 'omitido',
                    'failed'  => 'falló',
                    default   => $log->result,
                };

                return [
                    'type'       => 'automated',
                    'label'      => "Recordatorio automático por {$channel} — {$resultLabel}",
                    'detail'     => "{$workflowName}" . ($log->message ? " · {$log->message}" : ''),
                    'at'         => $log->logged_at,
                    'preview'    => $log->result === 'success' ? ($log->action_taken === 'send_email' ? 'email' : 'whatsapp') : null,
                    'preview_id' => $log->id,
                ];
            });

        return $manual->concat($automated)->sortByDesc('at')->values();
    }

    /**
     * Vista previa del correo ENVIADO MANUALMENTE (botón "Enviar por correo"
     * / "Marcar como Enviada"). QuoteMail no varía entre envíos -- siempre
     * renderiza con los datos ACTUALES de la cotización, así que no hace
     * falta un id de log específico, solo re-renderiza el mismo Mailable
     * que ya se usó para enviar.
     */
    public function previewManualEmail(Quote $quote)
    {
        $quote->load('items', 'createdBy', 'customer', 'servicePage');

        return $this->renderQuoteManualEmail($quote)['html'];
    }

    /**
     * Renderiza el correo de "Enviar cotización" a partir de la EmailTemplate
     * del sistema (system_key='quote_manual_send', ver migración
     * 2026_08_20_010001) -- el usuario la puede editar libremente desde
     * Email Marketing, pero no eliminar (EmailTemplateController::destroy()).
     */
    private function renderQuoteManualEmail(Quote $quote): array
    {
        $template = EmailTemplate::where('system_key', 'quote_manual_send')->firstOrFail();

        return app(EmailTemplateService::class)->render(
            $template,
            $quote->customer,
            null,
            $quote,
            $quote->customer ? null : $quote->guest_name,
            $quote->customer ? null : $quote->guest_email,
        );
    }

    /**
     * Vista previa del correo de un recordatorio AUTOMÁTICO específico,
     * reconstruido con el mismo mecanismo que SendMarketingEmailJob (mismo
     * template + mismos datos de destinatario), a partir del step que
     * generó el WorkflowEnrollmentLog indicado.
     */
    public function previewAutomatedEmail(Quote $quote, int $log)
    {
        $enrollmentLog = \App\Models\WorkflowEnrollmentLog::with('step', 'enrollment.enrollable')->findOrFail($log);
        $step = $enrollmentLog->step;
        $templateId = $step?->action_config['template_id'] ?? null;
        $template = $templateId ? \App\Models\EmailTemplate::find($templateId) : null;

        if (!$template) {
            abort(404, 'No se encontró la plantilla usada en este envío.');
        }

        $enrollable = $enrollmentLog->enrollment?->enrollable;
        $customer = $quote->customer;
        $isGuest = !$customer;

        $rendered = app(\App\Services\EmailTemplateService::class)->render(
            $template,
            $customer,
            null,
            $enrollable instanceof Quote ? $enrollable : $quote,
            $isGuest ? $quote->guest_name : null,
            $isGuest ? $quote->guest_email : null,
        );

        return $rendered['html'];
    }

    /**
     * Vista previa del texto de WhatsApp de un recordatorio automático
     * específico, con los mismos tokens ya resueltos (mismo resolver que
     * usa el motor al enviarlo de verdad).
     */
    public function previewAutomatedWhatsapp(Quote $quote, int $log)
    {
        $enrollmentLog = \App\Models\WorkflowEnrollmentLog::with('step', 'enrollment')->findOrFail($log);
        $step = $enrollmentLog->step;
        $text = $step?->action_config['text'] ?? null;

        $resolved = $enrollmentLog->enrollment
            ? app(\App\Services\WorkflowTokenResolver::class)->resolveTokens($text, $enrollmentLog->enrollment)
            : $text;

        return response()->json(['text' => $resolved]);
    }

    public function edit(Quote $quote)
    {
        if (!$quote->isEditable(auth()->user())) {
            return redirect()->route('admin.quotes.show', $quote)
                ->with('error', 'Esta cotización ya no se puede editar en su estatus actual — solo un administrador puede hacerlo.');
        }

        $customers = \App\Models\Customer::select('id', 'first_name', 'last_name', 'email', 'phone', 'rfc', 'company', 'tipo_persona')
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get();

        $quote->load('items');

        // Fallback para cotizaciones que aún no tienen exchange_rate guardado
        // (nullable, capturadas antes de esta fase) — el campo en la vista
        // sigue siendo editable, esto solo define qué se muestra por defecto.
        $defaultExchangeRate = Products::exchangeRate();

        $defaultTerms = (string) Setting::get(ErpSettingController::QUOTE_TERMS_KEY, '');
        $quoteTerms = \App\Models\QuoteTerm::active()->ordered()->get(['id', 'title', 'body', 'applies_to', 'is_default']);
        $sel = is_array($quote->terms_selection) ? $quote->terms_selection : null;
        $selectedTermIds = $sel ? array_values(array_map('intval', $sel['term_ids'] ?? [])) : [];
        // Cotizacion antigua (sin seleccion): el texto actual completo pasa como personalizado.
        $customTerms = $sel ? (string) ($sel['custom'] ?? '') : (string) $quote->terms_conditions;

        return view('admin.quotes.edit', compact('quote', 'customers', 'defaultExchangeRate', 'defaultTerms', 'quoteTerms', 'selectedTermIds', 'customTerms'));
    }

    public function update(Request $request, Quote $quote)
    {
        if (!$quote->isEditable(auth()->user())) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Esta cotización ya no se puede editar en su estatus actual — solo un administrador puede hacerlo.'], 403);
            }
            return redirect()->route('admin.quotes.show', $quote)
                ->with('error', 'Esta cotización ya no se puede editar en su estatus actual — solo un administrador puede hacerlo.');
        }

        $request->validate([
            'customer_id'      => 'nullable|exists:customers,id',
            'service_page_id'  => ['nullable', ServiceMigrationController::servicePageRule($quote->service_page_id)],
            'guest_name'       => 'required|string|max:180',
            'guest_email'      => 'nullable|email|max:255',
            'guest_phone'      => 'nullable|string|max:30',
            'guest_company'    => 'nullable|string|max:255',
            'guest_rfc'        => 'nullable|string|max:20',
            'valid_until'      => 'nullable|date',
            'delivery_time'    => 'nullable|string|max:150',
            'delivery_date'    => 'nullable|date',
            'tax_rate'         => 'required|numeric|min:0|max:100',
            'discount_total'   => 'nullable|numeric|min:0',
            'isr_retention_rate' => 'nullable|numeric|min:0|max:100',
            'currency'         => 'required|in:MXN,USD',
            'exchange_rate'    => 'required|numeric|min:0.01',
            'notes'            => \App\Support\QuoteCatalogs::noteRule(\App\Support\QuoteCatalogs::NOTES_MAX),
            'terms_conditions' => 'nullable|string',
            'terms_present'    => 'nullable|boolean',
            'term_ids'         => 'nullable|array',
            'term_ids.*'       => 'integer|exists:quote_terms,id',
            'terms_custom'     => 'nullable|string|max:20000',
            'items_json'       => 'required|json',
        ] + \App\Support\QuoteCatalogs::rules(), \App\Support\QuoteCatalogs::messages());

        // Cotizaciones v2: control optimista. Si otro usuario guardó después de abrir la pantalla → 409.
        if ($request->filled('expected_updated_at') && $quote->updated_at) {
            try {
                $expected = \Illuminate\Support\Carbon::parse((string) $request->input('expected_updated_at'));
            } catch (\Throwable $e) {
                $expected = null;
            }
            if ($expected && $quote->updated_at->getTimestamp() > $expected->getTimestamp()) {
                $lastBy = \App\Models\SystemLog::query()->where('entity_type', 'quote')->where('entity_id', $quote->id)->latest('id')->first();
                $who = $lastBy && $lastBy->performed_by_user_id ? \App\Services\Quotes\QuoteV2Presenter::userName(\App\Models\User::find($lastBy->performed_by_user_id)) : null;

                return response()->json([
                    'message' => 'Otro usuario guardó esta cotización después de que la abriste' . ($who ? " ({$who})" : '') . '. Recarga para ver sus cambios antes de guardar.',
                    'updated_by' => $who,
                    'updated_at' => $quote->updated_at->toIso8601String(),
                ], 409);
            }
        }

        $items = json_decode($request->items_json, true);

        if (empty($items)) {
            return $this->itemsError($request, 'Debe agregar al menos un producto.');
        }
        if ($error = $this->normalizeV2Items($request, $items)) {
            return $this->itemsError($request, $error);
        }

        $data = $request->only([
            'customer_id', 'guest_name', 'guest_email', 'guest_phone', 'guest_company',
            'guest_rfc', 'valid_until', 'delivery_time', 'delivery_date', 'tax_rate', 'discount_total', 'isr_retention_rate',
            'currency', 'exchange_rate', 'notes', 'terms_conditions', 'service_page_id',
        ]) + \App\Support\QuoteCatalogs::extract($request);
        $data['items'] = $items;
        $this->applyTermsSelection($request, $data);

        // Modo nuevo: los servicios salen de las páginas de servicio y exigen Servicio ID.
        $effectiveServiceId = $request->has('service_page_id') ? ($data['service_page_id'] ?? null) : $quote->service_page_id;
        if ($errors = app(ServiceIdService::class)->newModeItemErrors($items, $effectiveServiceId ? (int) $effectiveServiceId : null, $quote)) {
            return $this->itemsError($request, implode(' ', $errors));
        }

        $oldProjectId = $quote->project_id;
        $this->quoteService->update($quote, $data);
        $this->resolveVisitorUuidForQuote($quote->fresh());
        $this->linkProjectFromRequest($request, $quote->fresh(), $oldProjectId);

        if ($request->expectsJson()) {
            return $this->savedJson($quote->fresh(), "Cotización {$quote->quote_number} guardada.");
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "Cotización {$quote->quote_number} actualizada exitosamente.");
    }

    /**
     * Partidas de Cotizaciones v2: valida delivery_date (Y-m-d o vacío) y warehouse_id (almacén existente) de cada
     * posición. En el guardado JSON (vista SAP) las líneas de catálogo (product_id) toman el nombre del producto:
     * el texto breve no se edita ahí, así que se ignora el que mande el navegador. Las líneas libres, servicios y
     * flete se guardan como vienen. La vista clásica (formulario) conserva su comportamiento.
     */
    private function normalizeV2Items(Request $request, array &$items): ?string
    {
        $warehouseIds = [];
        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $pos = $i + 1;
            if (array_key_exists('delivery_date', $item) && trim((string) ($item['delivery_date'] ?? '')) !== ''
                && QuoteService::deliveryDate($item['delivery_date']) === null) {
                return "La fecha de entrega de la posición {$pos} no es válida.";
            }
            if (array_key_exists('warehouse_id', $item) && $item['warehouse_id'] !== null && $item['warehouse_id'] !== '') {
                if (! is_numeric($item['warehouse_id']) || (int) $item['warehouse_id'] <= 0) {
                    return "El almacén de la posición {$pos} no es válido.";
                }
                $warehouseIds[$pos] = (int) $item['warehouse_id'];
            }
        }
        if ($warehouseIds) {
            $known = \Illuminate\Support\Facades\DB::table('warehouses')->whereIn('id', array_unique($warehouseIds))->pluck('id')->map(fn ($v) => (int) $v)->all();
            foreach ($warehouseIds as $pos => $wid) {
                if (! in_array($wid, $known, true)) {
                    return "El almacén de la posición {$pos} no existe.";
                }
            }
        }

        if ($request->expectsJson()) {
            $pids = collect($items)->filter(fn ($it) => is_array($it) && ! empty($it['product_id']))->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values();
            $names = $pids->isEmpty() ? collect() : \App\Models\Products::withTrashed()->whereIn('id', $pids)->pluck('name', 'id');
            foreach ($items as $i => $item) {
                if (is_array($item) && ! empty($item['product_id']) && isset($names[(int) $item['product_id']])) {
                    $items[$i]['product_name'] = $names[(int) $item['product_id']];
                }
            }
        }

        return null;
    }

    /** Error de partidas: JSON 422 para la vista SAP (AJAX), regreso con error para el asistente clásico. */
    private function itemsError(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['items_json' => [$message]]], 422);
        }

        return back()->withErrors(['items_json' => $message])->withInput();
    }

    /** Respuesta de guardado de la vista SAP: folio, estatus, fecha para el control optimista y a dónde ir. */
    private function savedJson(Quote $quote, string $message, int $status = 200)
    {
        $v2 = \App\Support\SapQuotesUi::enabled(auth()->user());

        return response()->json([
            'ok' => true,
            'id' => $quote->id,
            'quote_number' => $quote->quote_number,
            'status' => $quote->status,
            'updated_at' => $quote->updated_at?->toIso8601String(),
            'total' => (float) $quote->total,
            'message' => $message,
            'redirect' => $v2 ? route('admin.quotes-v2.show', $quote) : route('admin.quotes.show', $quote),
            'edit_url' => $v2 ? route('admin.quotes-v2.edit', $quote) : route('admin.quotes.edit', $quote),
        ], $status);
    }

    /**
     * Proyecto de la cotización (vista SAP, «Proyecto › Ligar a un proyecto existente»): igual que la app móvil y
     * ProjectController::linkDocument — desasocia el anterior y asocia el nuevo. Solo si el request trae project_id.
     */
    private function linkProjectFromRequest(Request $request, Quote $quote, ?int $oldProjectId): void
    {
        if (!$request->exists('project_id')) {
            return;
        }
        $newId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        if ((int) $oldProjectId === (int) $newId) {
            return;
        }
        $projects = app(\App\Services\ProjectService::class);
        if ($oldProjectId && ($old = \App\Models\Project::find($oldProjectId))) {
            $projects->detach($old, $quote->refresh());
        }
        if ($newId) {
            $projects->attach(\App\Models\Project::findOrFail($newId), $quote->refresh());
        }
    }

    public function destroy(Request $request, Quote $quote)
    {
        $quoteNumber = $quote->quote_number;
        // «Eliminar» nunca borra: la cotización pasa a Rechazada (con su fecha, igual que Cambiar estado).
        $quote->update(['status' => 'rejected'] + ($quote->rejected_at ? [] : ['rejected_at' => now()]));

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => "Cotización {$quoteNumber} cancelada."]);
        }

        return redirect()->route('admin.quotes.index')
            ->with('success', "Cotización {$quoteNumber} cancelada.");
    }

    public function searchProducts(Request $request)
    {
        $q = $request->get('q', '');

        // Moneda del documento (Cotización) y tipo de cambio ACTUAL del
        // campo del formulario — no el global — para convertir cada línea
        // de producto USD antes de mostrarla. Si no vienen (compatibilidad
        // con llamadas antiguas), cae al tipo de cambio global vigente.
        $documentCurrency = $request->get('currency', 'MXN');
        $exchangeRate = $request->filled('exchange_rate')
            ? (float) $request->get('exchange_rate')
            : Products::exchangeRate();

        $products = Products::with(['category:id,name', 'brand:id,name'])
            ->where('is_active', 1)
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                      ->orWhere('sku', 'like', "%{$q}%")
                      ->orWhereHas('brand', fn($b) => $b->where('name', 'like', "%{$q}%"))
                      ->orWhereHas('category', fn($c) => $c->where('name', 'like', "%{$q}%"));
            })
            ->when(ServiceIdService::newMode(), fn ($query) => ServiceProductDetector::scopeExcludeServiceProducts($query, 'products.name', 'products.category_id'))
            ->select('id', 'name', 'sku', 'price', 'price_includes_tax', 'stock', 'cover_image_url', 'brand_id', 'category_id', 'currency', 'lead_time_text')
            ->take(12)
            ->get()
            ->map(function ($p) use ($documentCurrency, $exchangeRate) {
                // Precio base (sin IVA) en la moneda NATIVA del producto —
                // el % de IVA es agnóstico a la moneda, así que primero se
                // extrae el impuesto en la moneda propia del producto y solo
                // AL FINAL se convierte, si la moneda del documento difiere
                // de la del producto. No se reusa base_price (accessor):
                // ese siempre pasa por MXN con el tipo de cambio GLOBAL
                // horneado, lo que daba un resultado incorrecto tanto cuando
                // el documento ya era USD y el producto también (se
                // convertía de más) como cuando el documento era USD y el
                // producto MXN (no se convertía en absoluto).
                $rawPrice = (float) $p->price;
                $ivaRate = Products::ivaRate();
                $nativePrice = $p->price_includes_tax
                    ? round($rawPrice / (1 + $ivaRate / 100), 2)
                    : round($rawPrice, 2);

                if ($documentCurrency === $p->currency) {
                    $price = $nativePrice;
                } elseif ($documentCurrency === 'MXN' && $p->currency === 'USD') {
                    $price = round($nativePrice * $exchangeRate, 2);
                } else {
                    // $documentCurrency === 'USD' && $p->currency === 'MXN'
                    $price = round($nativePrice / $exchangeRate, 2);
                }

                return [
                    'id'        => $p->id,
                    'name'      => $p->name,
                    'sku'       => $p->sku,
                    // Siempre sin IVA — la cotización aplica su propio tax_rate
                    // encima, así que nunca se debe cobrar el impuesto dos veces.
                    'price'     => $price,
                    'stock'     => $p->stock,
                    'lead_time_text' => $p->lead_time_text,
                    'image_url' => $p->cover_image_url,
                    'category'  => $p->category?->name,
                    'brand'     => $p->brand?->name,
                ];
            });

        return response()->json($products);
    }

    /**
     * Buscador inline de Servicios (ServicePage) para agregar como línea de
     * cotización — análogo a searchProducts() pero sobre el catálogo de
     * servicios, que no maneja stock ni SKU.
     */
    public function searchServices(Request $request)
    {
        $q = $request->get('q', '');

        $services = ServicePage::where('is_active', 1)
            ->where('page_type', ServicePage::TYPE_SERVICE)
            ->where('name', 'like', "%{$q}%")
            ->select('id', 'name', 'price', 'cover_image_url')
            ->take(12)
            ->get()
            ->map(fn ($s) => [
                'id'        => $s->id,
                'name'      => $s->name,
                'price'     => (float) ($s->price ?? 0),
                'image_url' => $s->cover_image_url,
            ]);

        return response()->json($services);
    }

    public function downloadPdf(Quote $quote)
    {
        $quote->load('items', 'createdBy');
        $pdf = Pdf::loadView('admin.quotes.pdf', compact('quote'))
            ->setPaper('a4', 'portrait');

        return $pdf->download("{$quote->quote_number}.pdf");
    }

    public function previewPdf(Quote $quote)
    {
        $quote->load('items', 'createdBy');
        $pdf = Pdf::loadView('admin.quotes.pdf', compact('quote'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream("{$quote->quote_number}.pdf");
    }

    /**
     * Vista previa del PDF con los datos AÚN NO GUARDADOS del asistente (create/edit).
     * Recibe el mismo formulario que store()/update() (FormData del wizard) y arma un
     * Quote + QuoteItems en memoria — nunca se llama save()/create(), así que no hay
     * folio, eventos, bitácora ni automatizaciones. Por seguridad todo corre dentro de
     * una transacción que siempre se revierte. Validación laxa: con datos incompletos
     * igual se genera el PDF (lo que falte se muestra como "—").
     */
    public function pdfDraft(Request $request)
    {
        $num = fn ($v, $default = 0.0) => is_numeric($v) ? (float) $v : $default;
        $str = fn ($v) => is_scalar($v) && trim((string) $v) !== '' ? trim((string) $v) : null;

        // Edición: se toma el folio/fecha/autor de la cotización existente (solo lectura).
        $base = $request->filled('quote_id') ? Quote::find((int) $request->input('quote_id')) : null;

        $rawItems = json_decode((string) $request->input('items_json', '[]'), true);
        $rawItems = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];

        $taxRate = $num($request->input('tax_rate'), 16.0);
        $items = [];
        foreach ($rawItems as $i => $it) {
            $qty = $num($it['quantity'] ?? null, 1.0);
            $price = $num($it['unit_price'] ?? null);
            $disc = $num($it['discount_percent'] ?? null);
            $items[] = [
                'product_id'       => is_numeric($it['product_id'] ?? null) ? (int) $it['product_id'] : null,
                'service_page_id'  => is_numeric($it['service_page_id'] ?? null) ? (int) $it['service_page_id'] : null,
                'product_name'     => $str($it['product_name'] ?? null) ?? '—',
                'product_sku'      => $str($it['product_sku'] ?? null),
                'quantity'         => (int) $qty,
                'unit_price'       => $price,
                'discount_percent' => $disc,
                'tax_percent'      => $num($it['tax_percent'] ?? null, $taxRate),
                // Igual que store(): se usa el line_total del formulario; si falta, se recalcula como quotes.js.
                'line_total'       => $num($it['line_total'] ?? null, $qty * $price * (1 - $disc / 100)),
                'notes'            => $str($it['notes'] ?? null),
                'delivery_time'    => QuoteService::deliveryText($it['delivery_time'] ?? null),
                // Cotizaciones v2: fecha de entrega de la posición; el PDF la imprime en lugar del texto.
                'delivery_date'    => QuoteService::deliveryDate($it['delivery_date'] ?? null),
                'sort_order'       => $i,
            ];
        }

        $isrRate = $num($request->input('isr_retention_rate'));
        $totals = $this->quoteService->calculateTotals($items, $num($request->input('discount_total')), $taxRate, $isrRate);

        $data = ['terms_conditions' => $str($request->input('terms_conditions'))];
        $this->applyTermsSelection($request, $data); // solo lee el catálogo de términos

        $currency = in_array($request->input('currency'), ['MXN', 'USD'], true) ? $request->input('currency') : 'MXN';
        $validUntil = null;
        if ($str($request->input('valid_until'))) {
            try {
                $validUntil = \Carbon\Carbon::parse($request->input('valid_until'));
            } catch (\Throwable) {
                $validUntil = null;
            }
        }

        $pdfOutput = null;
        DB::beginTransaction();
        try {
            $quote = new Quote();
            $quote->forceFill([
                'quote_number'        => $base?->quote_number ?? 'COT-BORRADOR',
                'created_by_user_id'  => $base?->created_by_user_id ?? auth()->id(),
                'customer_id'         => is_numeric($request->input('customer_id')) ? (int) $request->input('customer_id') : $base?->customer_id,
                'service_page_id'     => is_numeric($request->input('service_page_id')) ? (int) $request->input('service_page_id') : $base?->service_page_id,
                'status'              => $base?->status ?? 'draft',
                'guest_name'          => $str($request->input('guest_name')) ?? '—',
                'guest_email'         => $str($request->input('guest_email')),
                'guest_phone'         => $str($request->input('guest_phone')),
                'guest_company'       => $str($request->input('guest_company')),
                'guest_rfc'           => $str($request->input('guest_rfc')),
                'currency'            => $currency,
                'exchange_rate'       => is_numeric($request->input('exchange_rate')) ? (float) $request->input('exchange_rate') : null,
                'subtotal'            => $totals['subtotal'],
                'discount_total'      => $totals['discount_total'],
                'tax_rate'            => $taxRate,
                'tax_total'           => $totals['tax_total'],
                'isr_retention_rate'  => $isrRate,
                'isr_retention_total' => $totals['isr_retention_total'],
                'total'               => $totals['total'],
                'valid_until'         => $validUntil,
                'delivery_time'       => QuoteService::deliveryText($request->input('delivery_time')),
                // Vista SAP: garantía y forma de pago salen en la franja de condiciones del PDF (decisión D7).
                'warranty'            => $str($request->input('warranty')) ?? $base?->warranty,
                'payment_terms'       => $str($request->input('payment_terms')) ?? $base?->payment_terms,
                'notes'               => $str($request->input('notes')),
                'terms_conditions'    => $data['terms_conditions'] ?? null,
                'terms_selection'     => $data['terms_selection'] ?? null,
                'created_at'          => $base?->created_at ?? now(),
                'updated_at'          => now(),
            ]);
            if ($base) {
                $quote->id = $base->id; // solo para plantillas que armen URLs; exists sigue en false
            }

            $quote->setRelation('items', collect($items)->map(fn ($row) => (new \App\Models\QuoteItem())->forceFill($row + ['quote_id' => $base?->id])));
            $quote->setRelation('createdBy', $base ? $base->createdBy : auth()->user());
            $quote->setRelation('customer', $quote->customer_id ? \App\Models\Customer::find($quote->customer_id) : null);

            $pdfOutput = Pdf::loadView('admin.quotes.pdf', ['quote' => $quote])
                ->setPaper('a4', 'portrait')
                ->output();
        } finally {
            DB::rollBack(); // nada de la vista previa se persiste
        }

        return response($pdfOutput, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vista-previa.pdf"',
            'Cache-Control'       => 'no-store, private',
        ]);
    }

    /**
     * "Regenerar PDF": versión mejorada del PDF (admin.quotes.pdf_v2) — las
     * descripciones largas continúan en varias páginas sin hojas en blanco ni
     * texto cortado, el formato Markdown pegado (tablas, negritas, viñetas)
     * se convierte y los términos salen en lista. Es opcional: descargar,
     * correo, portal y vista previa siguen usando el formato anterior
     * (admin.quotes.pdf) hasta que se decida adoptarlo por defecto.
     */
    public function regeneratedPdf(Request $request, Quote $quote)
    {
        $quote->load('items', 'createdBy');
        $pdf = Pdf::loadView('admin.quotes.pdf_v2', compact('quote'))
            ->setPaper('a4', 'portrait');

        // ?descargar=1 -> descarga; sin parámetro -> vista previa en el modal.
        return $request->boolean('descargar')
            ? $pdf->download("{$quote->quote_number}.pdf")
            : $pdf->stream("{$quote->quote_number}.pdf");
    }

    public function sendEmail(Quote $quote)
    {
        $quote->load('items', 'createdBy', 'customer', 'servicePage');

        $recipient = $quote->customer?->email ?: $quote->guest_email;

        $rendered = $this->renderQuoteManualEmail($quote);

        $pdf = Pdf::loadView('admin.quotes.pdf', ['quote' => $quote])->setPaper('a4', 'portrait');

        app(EmailTrackingService::class)->sendTracked($recipient, $rendered, [
            'customer_id' => $quote->customer_id,
            'guest_email' => $quote->customer ? null : $quote->guest_email,
            'guest_name'  => $quote->customer ? null : $quote->guest_name,
        ], [
            'content'  => $pdf->output(),
            'filename' => "{$quote->quote_number}.pdf",
            'mime'     => 'application/pdf',
        ]);

        // sent_at SIEMPRE se actualiza a "ahora" (no solo la primera vez):
        // un reenvío manual reinicia el reloj de 24h del recordatorio
        // automático de seguimiento (Workflow tipo 'quote', trigger stale),
        // igual que si la cotización se acabara de enviar por primera vez.
        $quote->update(['status' => 'sent', 'sent_at' => now()]);

        app(\App\Services\WorkflowEngineService::class)->resetCompletedFollowUps($quote, 'quote');

        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'status' => 'sent', 'recipient' => $recipient, 'message' => "Cotización {$quote->quote_number} enviada a {$recipient}."]);
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', 'Cotización enviada por correo exitosamente.');
    }

    public function updateStatus(Request $request, Quote $quote)
    {
        $request->validate([
            'status' => 'required|in:sent,accepted,rejected,expired',
        ]);

        // Guard de idempotencia: si ya estaba aceptada, un reenvío del mismo
        // cambio de estado no debe generar un segundo Pedido. Todo en una
        // transacción: si processAcceptance() falla, el cambio de estado se
        // revierte también, para no dejar la cotización marcada "accepted"
        // sin su Pedido y sin poder reintentar (el guard de arriba bloquearía
        // un segundo intento si el status ya hubiera quedado guardado).
        $wasAccepted = $quote->status === 'accepted';

        DB::transaction(function () use ($quote, $request, $wasAccepted) {
            $attributes = ['status' => $request->status];

            // Igual que sendEmail(): marcar manualmente "Enviada" reinicia el
            // reloj de 24h del seguimiento automático, como si se acabara de
            // enviar. No aplica al resto de estados.
            if ($request->status === 'sent') {
                $attributes['sent_at'] = now();
            }

            // Fecha exacta del cambio a aceptada/rechazada -- solo se marca
            // la primera vez (igual criterio que $wasAccepted de abajo, pero
            // aplicado también a "rechazada" para no pisar la fecha real si
            // alguien repite la acción).
            if ($request->status === 'accepted' && !$quote->accepted_at) {
                $attributes['accepted_at'] = now();
            }
            if ($request->status === 'rejected' && !$quote->rejected_at) {
                $attributes['rejected_at'] = now();
            }

            $quote->update($attributes);

            if ($request->status === 'sent') {
                app(\App\Services\WorkflowEngineService::class)->resetCompletedFollowUps($quote, 'quote');
            }

            if ($request->status === 'accepted' && !$wasAccepted) {
                $this->quoteService->processAcceptance($quote);

                $adVisit = $quote->visitor_uuid !== null ? $quote->adVisit : null;

                // Solo si de verdad hay gclid/wbraid que reportar -- una
                // visita solo con UTM (sin gclid/wbraid) no aporta nada útil
                // para subir a Google Ads, y crearía ruido en la tabla.
                if ($adVisit && ($adVisit->gclid || $adVisit->wbraid)) {
                    try {
                        \App\Models\GoogleConversion::create([
                            'gclid'            => $adVisit->gclid,
                            'wbraid'           => $adVisit->wbraid,
                            'conversion_name'  => 'Cotizado',
                            'conversion_value' => $quote->total,
                            'currency_code'    => $quote->currency ?? 'MXN',
                            'conversion_time'  => now(),
                            // Prefijo para no chocar con el order_id de
                            // StoreOrder en la unique constraint.
                            'order_id'         => 'QUOTE-' . $quote->quote_number,
                            'status'           => 'stored',
                        ]);
                    } catch (\Throwable $e) {
                        // silencioso a propósito -- no debe tronar el flujo
                        // real de aceptar la cotización (p. ej. reintento
                        // que choca con el unique de order_id).
                    }
                }
            }
        });

        if ($request->expectsJson()) {
            $fresh = $quote->fresh('salesOrders');

            return response()->json(['ok' => true, 'status' => $fresh->status, 'sales_orders' => $fresh->salesOrders->map(fn ($o) => ['id' => $o->id, 'number' => $o->order_number])->values(), 'message' => 'Estado de la cotización actualizado.']);
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', 'Estado de la cotización actualizado.');
    }

    // ── Vincular cliente (solo admin) ───────────────────────────────────────────
    // Para cotizaciones que quedaron sin cliente y ya no pueden editarse por su
    // estado (p. ej. aceptadas) — asigna únicamente el vínculo, sin tocar el
    // resto de la cotización.
    public function attachCustomer(Request $request, Quote $quote): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
        ]);

        $quote->update(['customer_id' => $validated['customer_id']]);

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', 'Cliente vinculado correctamente.');
    }
}

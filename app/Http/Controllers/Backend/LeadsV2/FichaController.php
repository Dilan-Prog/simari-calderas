<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Backend\Crm\LeadContactLookupController;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadNote;
use App\Models\LeadOutboundEmail;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Services\LeadService;
use App\Services\QuoteFollowUpService;
use App\Support\LeadsV2\LeadRow;
use App\Support\TrafficChannel;
use App\Models\AdVisit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bandeja de leads v2 — Ficha Ver / Crear / Editar (VentasCRM-leads-inbox.dc.html, pantallas ficha, crear y editar).
 * Misma ficha para la Bandeja de Leads, el Inbox de correo y el Inbox de entrada: ?inbox=correo|entrada solo cambia
 * título, ruta (padre «Bandeja de Leads»), el Origen por omisión (correo / manual) y los orígenes ofrecidos (entrada no
 * ofrece «Correo»). Pestañas del diseño: Conversación (bitácora + nota interna + cerrar), Contacto (editar contacto +
 * coincidencias), Lead (estado, responsable, origen + atribución de anuncios), Negocio (negocio + cotizaciones),
 * Notas y Tareas. Guardar pasa por LeadService (capture / updateContact / changeStatus / assign / closeInbox /
 * reopenInbox) y LeadNote, igual que la bandeja clásica.
 */
class FichaController extends Controller
{
    public const TABS = [
        'conversacion' => ['Conversación', 'msg'],
        'contacto' => ['Contacto', 'tag'],
        'lead' => ['Lead', 'info'],
        'negocio' => ['Negocio', 'flow'],
        'notas' => ['Notas', 'doc'],
        'tareas' => ['Tareas', 'ok'],
    ];

    public function __construct(private LeadService $leads)
    {
    }

    public function create(Request $request)
    {
        $inbox = $this->inbox($request);
        $lead = new Lead(['status' => 'nuevo', 'source' => $inbox === Lead::INBOX_CORREO ? 'correo' : 'manual']);
        $copyOf = null;
        if ($request->filled('copiar') && ($src = Lead::find((int) $request->query('copiar')))) {
            // M.copy del diseño: nombre + « (copia)», sin teléfono ni correo.
            $lead->fill([
                'contact_name' => trim(($src->contact_name ?: $src->display_name) . ' (copia)'),
                'contact_company' => $src->contact_company, 'contact_position' => $src->contact_position,
                'contact_website' => $src->contact_website, 'source' => $src->source, 'status' => 'nuevo',
                'assigned_to' => $src->assigned_to,
            ]);
            $copyOf = $src;
        }
        if ($inbox === Lead::INBOX_ENTRADA && $lead->source === 'correo') {
            $lead->source = 'manual';
        }

        return $this->page($lead, 'crear', $request, $copyOf);
    }

    public function show(Request $request, Lead $lead)
    {
        return $this->page($lead, 'ver', $request);
    }

    public function edit(Request $request, Lead $lead)
    {
        return $this->page($lead, 'editar', $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        if (($data['src'] ?? '') === 'correo' && $this->inbox($request) === Lead::INBOX_ENTRADA) {
            throw ValidationException::withMessages(['src' => 'En el Inbox de entrada el origen no puede ser «Correo».']);
        }

        // capture() devuelve el lead abierto si ya existía (mismo teléfono / correo); como recordInboundEmail, se
        // distingue por id (wasRecentlyCreated no sobrevive a su refresh).
        $maxBefore = (int) Lead::max('id');
        $lead = $this->leads->capture([
            'name' => $data['name'], 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
            'source' => $data['src'] ?? 'manual', 'skip_arrival_task' => true,
        ]);
        $merged = $lead->id <= $maxBefore;
        if (! $merged) {
            $this->applyForm($lead, $data, $request, true);
        }
        $lead->refresh();

        return response()->json([
            'ok' => true, 'id' => $lead->id, 'name' => $lead->display_name, 'merged' => $merged,
            'url' => $this->withInbox(LeadRow::showUrl($lead->id), $request),
            'edit_url' => $this->withInbox(LeadRow::showUrl($lead->id) . '/editar', $request),
            'message' => $merged
                ? 'Ya existía un lead abierto con ese teléfono o correo: se abrió «' . $lead->display_name . '» (no se duplicó).'
                : 'Lead registrado: «' . $lead->display_name . '»',
        ]);
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $data = $this->validated($request, $lead);
        $this->applyForm($lead, $data, $request, false);
        $lead->refresh();

        return response()->json([
            'ok' => true, 'id' => $lead->id, 'name' => $lead->display_name,
            'url' => $this->withInbox(LeadRow::showUrl($lead->id), $request),
            'updated_at' => $lead->updated_at?->toIso8601String(),
            'message' => 'Lead guardado: «' . $lead->display_name . '»',
        ]);
    }

    /** «Convertir a negocio» (menú de la fila / ficha): LeadService::convertToDeal + estado «Calificado», como la clásica. */
    public function convert(Request $request, Lead $lead): JsonResponse
    {
        $deal = $this->leads->convertToDeal($lead, $request->user());
        if (! $deal) {
            return response()->json(['message' => 'No hay un pipeline de Negocios activo con etapas para crear el negocio.'], 422);
        }
        $this->leads->changeStatus($lead, 'calificado');

        return response()->json([
            'ok' => true, 'deal_id' => $deal->id, 'folio' => $deal->folio,
            'url' => Route::has('admin.deals.show') ? route('admin.deals.show', $deal->id) : null,
            'message' => 'Negocio ' . $deal->folio . ' creado desde «' . $lead->display_name . '»',
        ]);
    }

    /** Nota interna suelta (pestaña Conversación en modo ver). */
    public function note(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:2000'], ['body.required' => 'Escribe la nota.']);
        $n = $this->addNote($lead, $data['body'], $request->user()?->id);

        return response()->json(['ok' => true, 'note' => $this->noteItem($n->load('author')), 'message' => 'Nota agregada']);
    }

    // ── Guardar ──────────────────────────────────────────────────────────────

    /** Valida con los mensajes del diseño (M.validate); campos: name, position, company, phone, wa, email, web, status, owner, src, note, closed. */
    private function validated(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:150',
            'position' => 'nullable|string|max:150',
            'company' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:40',
            'wa' => 'nullable|string|max:40',
            'email' => 'nullable|string|max:150',
            'web' => 'nullable|string|max:255',
            'status' => 'nullable|in:' . implode(',', array_keys(Lead::STATUSES)),
            'owner' => 'nullable|integer|exists:users,id',
            'src' => 'nullable|in:' . implode(',', array_keys(Lead::SOURCES)),
            'channel' => 'nullable|in:' . implode(',', array_keys(TrafficChannel::all())),
            'note' => 'nullable|string|max:2000',
            'closed' => 'nullable|boolean',
        ], [
            'status.in' => 'Elige un estado de la lista.',
            'owner.exists' => 'Ese responsable ya no existe.',
            'src.in' => 'Elige un origen de la lista.',
            'channel.in' => 'Elige una opción de «Llegó por».',
        ]);
        $s = fn ($k) => trim((string) ($data[$k] ?? ''));
        $errors = [];
        if ($s('name') === '') {
            $errors['name'] = 'El nombre del contacto es obligatorio.';
        }
        $digits = preg_replace('/\D+/', '', $s('phone'));
        if ($s('phone') !== '' && (strlen($digits) < 10 || ! LeadService::normalizePhone($s('phone')))) {
            $errors['phone'] = 'El teléfono debe tener 10 dígitos (sin lada se asume México +52).';
        }
        if ($s('wa') !== '' && ! LeadService::normalizePhone($s('wa'))) {
            $errors['wa'] = 'El WhatsApp debe tener 10 dígitos (sin lada se asume México +52).';
        }
        if ($s('email') !== '' && ! LeadService::normalizeEmail($s('email'))) {
            $errors['email'] = 'El correo no es válido.';
        }
        if ($s('phone') === '' && $s('email') === '') {
            $errors['phone'] = $errors['phone'] ?? 'Captura al menos teléfono o correo.';
        }
        if ($s('web') !== '' && ! LeadService::normalizeWebsite($s('web'))) {
            $errors['web'] = 'El sitio web no es válido.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    private function applyForm(Lead $lead, array $data, Request $request, bool $isNew): void
    {
        $s = fn ($k) => trim((string) ($data[$k] ?? ''));
        $phone = $s('phone');
        try {
            $this->leads->updateContact($lead, [
                'name' => $s('name'), 'company' => $s('company'), 'phone' => $phone,
                // «Vacío = el mismo que el teléfono» (pista del diseño).
                'whatsapp' => $s('wa') !== '' ? $s('wa') : $phone,
                'email' => $s('email'), 'website' => $s('web'),
            ]);
        } catch (ValidationException $e) {
            $map = ['whatsapp' => 'wa', 'website' => 'web'];
            $out = [];
            foreach ($e->errors() as $k => $msgs) {
                $out[$map[$k] ?? $k] = $msgs[0];
            }
            throw ValidationException::withMessages($out);
        }
        $lead->forceFill(['contact_position' => $s('position') ?: null]);
        if (array_key_exists('src', $data) && $data['src']) {
            $lead->source = $data['src'];
        }
        // La ficha solo lo manda si se cambió, para no marcar como corregido lo que detectó el sitio.
        if (array_key_exists('channel', $data) && AdVisit::supportsChannel()) {
            TrafficChannel::correct($lead, $data['channel']);
        }
        $lead->save();

        // Responsable primero (LeadService::assign pasa «nuevo» a «contactado»); luego el estado elegido.
        if (array_key_exists('owner', $data)) {
            $owner = $data['owner'] ? (int) $data['owner'] : null;
            if ((int) $lead->assigned_to !== (int) $owner) {
                $this->leads->assign($lead, $owner);
            }
        }
        if (! empty($data['status']) && $data['status'] !== $lead->status) {
            $this->leads->changeStatus($lead, $data['status']);
        }
        if ($s('note') !== '') {
            $this->addNote($lead, $s('note'), $request->user()?->id);
        }
        if (array_key_exists('closed', $data) && $data['closed'] !== null && Lead::supportsInboxClose()) {
            if ($data['closed'] && ! $lead->isInboxClosed()) {
                $this->leads->closeInbox($lead, $request->user()?->id);
            } elseif (! $data['closed'] && $lead->isInboxClosed()) {
                $this->leads->reopenInbox($lead);
            }
        }
    }

    private function addNote(Lead $lead, string $body, ?int $userId): LeadNote
    {
        $n = LeadNote::create(['lead_id' => $lead->id, 'user_id' => $userId, 'body' => trim($body)]);
        $lead->forceFill(['last_activity_at' => now()])->save();
        LeadService::clearReplyPending($lead);

        return $n;
    }

    // ── Página ───────────────────────────────────────────────────────────────

    private function page(Lead $lead, string $mode, Request $request, ?Lead $copyOf = null)
    {
        $exists = $lead->exists;
        $inbox = $this->inbox($request);
        if ($exists) {
            $lead->load(['assignee:id,first_name,last_name', 'deal.stage', 'tags:id,name,color', 'calls', 'noteEntries.author:id,first_name,last_name', 'tasks.assignee:id,first_name,last_name']);
        }
        $activeTab = (string) $request->query('tab', 'conversacion');
        if (! isset(self::TABS[$activeTab])) {
            $activeTab = 'conversacion';
        }
        $user = $request->user();

        $quotes = $exists ? app(QuoteFollowUpService::class)->quotesForLead($lead, 50) : collect();
        $notes = $exists ? $lead->noteEntries->sortByDesc('created_at')->values() : collect();
        $tasks = $exists ? $lead->tasks->sortBy(fn ($t) => [$t->status === 'closed' ? 1 : 0, $t->due_at?->timestamp ?? PHP_INT_MAX])->values() : collect();
        $deals = $exists ? $lead->deals()->count() + ($lead->deal_id && ! $lead->deals()->whereKey($lead->deal_id)->exists() ? 1 : 0) : 0;
        $sources = Lead::SOURCES;
        if ($inbox === Lead::INBOX_ENTRADA) {
            unset($sources['correo']);
            if ($lead->source === 'correo') {
                $sources = ['correo' => Lead::SOURCES['correo']] + $sources;
            }
        }

        return view('admin.leads-v2.ficha.show', [
            'lead' => $lead,
            'mode' => $mode,
            'inbox' => $inbox,
            'copyOf' => $copyOf,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'row' => $exists ? LeadRow::make($lead) : null,
            'values' => $this->formValues($lead),
            'timeline' => $exists ? $this->timeline($lead) : [],
            'matches' => $exists ? LeadContactLookupController::matchesFor($lead, true) : [],
            'attribution' => $this->attribution($lead),
            'deal' => $exists && $lead->deal ? $lead->deal : null,
            'quotes' => $this->quotesTable($quotes, $lead),
            'notes' => $notes->map(fn ($n) => $this->noteItem($n))->all(),
            'tasks' => $tasks->map(fn ($t) => $this->taskItem($t))->all(),
            'counts' => ['notas' => $notes->count(), 'negocios' => $deals, 'cotizaciones' => $quotes->count(), 'tareas' => $tasks->count()],
            'owners' => LeadRow::owners(),
            'sources' => $sources,
            'canEdit' => $user && $user->hasPermission('leads-inbox', 'edit'),
            'canCreate' => $user && $user->hasPermission('leads-inbox', 'create'),
            'canQuote' => $user && Route::has('admin.quotes.create') && $user->hasPermission('quotes', 'create'),
            'canTask' => $user && $user->hasPermission('leads-inbox', 'edit') && Route::has('admin.leads-inbox.task.store'),
        ]);
    }

    /** Valores del formulario (M.form del diseño) desde el lead real. */
    private function formValues(Lead $lead): array
    {
        $wa = (string) ($lead->contact_whatsapp ?? '');

        return [
            'name' => (string) ($lead->contact_name ?? ''),
            'position' => (string) ($lead->contact_position ?? ''),
            'company' => (string) ($lead->contact_company ?? ''),
            'phone' => (string) ($lead->contact_phone ?? ''),
            // «Vacío = el mismo que el teléfono»: si el WhatsApp es el mismo número, se muestra vacío.
            'wa' => $wa !== '' && $lead->whatsapp_normalized && $lead->whatsapp_normalized === $lead->phone_normalized ? '' : $wa,
            'email' => (string) ($lead->contact_email ?? ''),
            'web' => (string) ($lead->contact_website ?? ''),
            'status' => (string) ($lead->status ?: 'nuevo'),
            'owner' => $lead->assigned_to ? (string) $lead->assigned_to : '',
            'src' => (string) ($lead->source ?: 'manual'),
            'channel' => (string) ($lead->channel ?? ''),
            'note' => '',
            'closed' => $lead->exists && $lead->isInboxClosed(),
        ];
    }

    /** Atribución de anuncios (solo lectura): Fuente / medio, Campaña, Palabra clave, GCLID capturado. */
    private function attribution(Lead $lead): array
    {
        $srcMed = trim(implode(' / ', array_filter([(string) $lead->utm_source, (string) $lead->utm_medium], fn ($x) => $x !== '')));
        $click = $lead->click_identifier;

        return [
            'channelManual' => (bool) $lead->channel_manual,
            'channelFirst' => (string) TrafficChannel::label($lead->first_channel),
            'channelFrom' => implode(' → ', array_filter([$lead->channel_referrer, $lead->channel_page])),
            'clickIds' => TrafficChannel::clickIdsText($lead->click_ids),
            'utmSrc' => $srcMed,
            'camp' => (string) ($lead->utm_campaign ?? ''),
            'term' => (string) ($lead->utm_term ?? ''),
            'gclid' => (string) ($lead->gclid ?: ($click['value'] ?? '')),
        ];
    }

    /**
     * Bitácora (timeline del diseño): [cuándo, quién, qué] más reciente primero. WhatsApp, correos, llamadas, notas,
     * tareas y el alta del lead (misma fuente que la bandeja clásica).
     */
    private function timeline(Lead $lead): array
    {
        $who = $lead->display_name;
        $items = [];
        if ($lead->whatsapp_conversation_id && $lead->whatsappConversation) {
            foreach ($lead->whatsappConversation->messages()->latest('sent_at')->limit(30)->get() as $m) {
                if ($m->content === '[secretEncryptedMessage]') {
                    continue;
                }
                $in = $m->sender_type === 'contact';
                $txt = $m->content ? Str::limit(trim((string) $m->content), 160) : '(' . ($m->message_type ?: 'mensaje') . ')';
                $items[] = [$m->sent_at ?? $m->created_at, $in ? $who : 'Equipo', 'WhatsApp: «' . $txt . '»'];
            }
        }
        foreach (LeadInboundEmail::where('lead_id', $lead->id)->latest('id')->limit(30)->get() as $em) {
            $items[] = [$em->received_at ?? $em->created_at, $em->from_name ?: ($em->from_email ?: $who), 'Correo recibido: ' . ($em->subject ?: '(sin asunto)')];
        }
        foreach (LeadOutboundEmail::with('sentBy')->where('lead_id', $lead->id)->latest('id')->limit(30)->get() as $em) {
            $items[] = [$em->sent_at ?? $em->created_at, $em->sentBy ? LeadRow::userShort($em->sentBy) : 'Equipo', 'Correo: envió «' . ($em->subject ?: '(sin asunto)') . '»'];
        }
        foreach ($lead->calls as $c) {
            $dir = $c->direction === 'inbound' || $c->direction === 'entrante' ? 'entrante' : 'saliente';
            $min = $c->duration_seconds ? max(1, (int) round($c->duration_seconds / 60)) . ' min' : null;
            $items[] = [$c->started_at ?? $c->created_at, $dir === 'entrante' ? $who : 'Equipo', 'Llamada ' . $dir . ' ' . ($c->status ?: '') . ($min ? ' · ' . $min : '')];
        }
        foreach ($lead->noteEntries as $n) {
            $items[] = [$n->created_at, $n->author ? LeadRow::userShort($n->author) : 'Sistema', 'Nota: ' . Str::limit(trim((string) $n->body), 160)];
        }
        foreach ($lead->tasks as $t) {
            $items[] = [$t->created_at, $t->assignee ? LeadRow::userShort($t->assignee) : 'Sistema', 'Tarea: ' . $t->title];
        }
        $items[] = [$lead->created_at, 'Sistema', 'Lead creado desde ' . mb_strtolower(Lead::SOURCES[$lead->source] ?? 'manual')];

        usort($items, fn ($a, $b) => ($b[0]?->getTimestamp() ?? 0) <=> ($a[0]?->getTimestamp() ?? 0));

        return array_map(fn ($i) => ['when' => LeadRow::when($i[0]), 'who' => $i[1], 'what' => $i[2]], array_slice($items, 0, 80));
    }

    /** Tabla «Cotizaciones» (FOLIO, ESTADO) en x-sap.mini-table. */
    private function quotesTable($quotes, Lead $lead): array
    {
        $tones = ['draft' => 'neu', 'sent' => 'info', 'accepted' => 'ok', 'rejected' => 'bad', 'expired' => 'warn'];
        $rows = collect($quotes)->map(fn (Quote $q) => [
            'cells' => [
                ['v' => (string) ($q->quote_number ?: 'COT-' . $q->id), 'mono' => true],
                ['v' => Quote::statusLabel((string) $q->status), 'chip' => $tones[$q->status] ?? 'neu'],
            ],
            'url' => Route::has('admin.quotes.show') ? route('admin.quotes.show', $q->id) : null,
        ])->values()->all();
        $canQuote = auth()->user()?->hasPermission('quotes', 'create') && Route::has('admin.quotes.create');

        return [
            'id' => 'cotizaciones', 'title' => 'Cotizaciones', 'openLabel' => 'la cotización',
            'meta' => count($rows) ? count($rows) . ' en total' : null,
            'columns' => [['label' => 'FOLIO'], ['label' => 'ESTADO']],
            'rows' => $rows,
            'action' => $canQuote && $lead->exists && $lead->customer_id
                ? ['label' => '+ Crear cotización', 'url' => route('admin.quotes.create', ['customer_id' => $lead->customer_id, 'from_lead' => $lead->id])]
                : ($canQuote && $lead->exists ? ['label' => '+ Crear cotización', 'event' => 'leads:quote-needs-customer'] : null),
        ];
    }

    private function noteItem(LeadNote $n): array
    {
        return [
            'id' => $n->id,
            't' => Str::limit(trim((string) $n->body), 240),
            'sub' => ($n->author ? LeadRow::userShort($n->author) : 'Sistema') . ' · ' . LeadRow::date($n->created_at),
        ];
    }

    private function taskItem(Task $t): array
    {
        $open = $t->status !== 'closed';
        $due = $t->due_at ? ($t->due_at->isToday() ? 'Hoy ' . $t->due_at->format('G:i') : LeadRow::date($t->due_at) . ' ' . $t->due_at->format('H:i')) : 'Sin fecha';

        return [
            'id' => $t->id,
            't' => (string) $t->title,
            'sub' => $due . ' · ' . ($t->assignee ? LeadRow::userShort($t->assignee) : 'Sin asignar'),
            'chip' => $open ? ($t->due_at && $t->due_at->isPast() ? ['Vencida', 'bad'] : ['Próxima', 'warn']) : [Task::statusLabel((string) $t->status), 'neu'],
            'url' => Route::has('admin.tasks.show') ? route('admin.tasks.show', $t->id) : null,
        ];
    }

    private function inbox(Request $request): ?string
    {
        $v = (string) $request->input('inbox', '');

        return in_array($v, [Lead::INBOX_CORREO, Lead::INBOX_ENTRADA], true) ? $v : null;
    }

    private function withInbox(string $url, Request $request): string
    {
        $box = $this->inbox($request);

        return $box ? $url . '?inbox=' . $box : $url;
    }
}

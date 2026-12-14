<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\AdEvent;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadOutboundEmail;
use App\Models\LeadNote;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\EmailTemplateService;
use App\Services\LeadMailService;
use App\Services\LeadService;
use App\Services\QuoteFollowUpService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LeadInboxController extends Controller
{
    public function __construct(private LeadService $leads)
    {
    }

    /**
     * Bandeja activa: ?inbox=entrada|correo. Si no viene (avisos, redirecciones que solo traen ?lead=),
     * se deduce del origen de ese lead para que la lista y el menú queden en la bandeja correcta.
     */
    private function inboxFor(Request $request): string
    {
        $given = $request->input('inbox');
        if (in_array($given, [Lead::INBOX_ENTRADA, Lead::INBOX_CORREO], true)) {
            return $given;
        }
        if ($request->filled('lead')) {
            return Lead::inboxOf(Lead::whereKey((int) $request->input('lead'))->value('source'));
        }

        return Lead::INBOX_ENTRADA;
    }

    /**
     * @param bool $withStatus false para el tablero (las columnas ya son por estado)
     */
    private function filtered(Request $request, bool $withStatus = true, bool $withChip = true)
    {
        $inbox = $this->inboxFor($request);
        $q = Lead::query()->with(['assignee', 'customer', 'tags'])->inbox($inbox);
        // Filtro por etiqueta (?tag=ID) de la lista de la bandeja.
        if ($request->filled('tag') && ctype_digit((string) $request->input('tag'))) {
            $q->whereHas('tags', fn ($t) => $t->where('tags.id', (int) $request->input('tag')));
        }

        // Los canales (WhatsApp, llamadas, formulario) solo existen en la bandeja de entrada.
        if ($request->filled('source') && $inbox === Lead::INBOX_ENTRADA) {
            $q->where('source', $request->source);
        }
        if ($withStatus) {
            if ($request->filled('status')) {
                $q->where('status', $request->status);
            } elseif ($request->boolean('abiertos', true) && ! $request->filled('q') && ! $request->has('todos')) {
                // por defecto la bandeja muestra lo vivo (no descartados ni convertidos)
                $q->whereIn('status', Lead::OPEN_STATUSES);
            }
        }
        if ($request->filled('campaign')) {
            $q->where('utm_campaign', $request->campaign);
        }
        if ($request->filled('assigned_to')) {
            $request->assigned_to === 'sin'
                ? $q->whereNull('assigned_to')
                : $q->where('assigned_to', (int) $request->assigned_to);
        }
        // Conversaciones cerradas: fuera de la bandeja hasta que el cliente vuelva a escribir. Se ven con el
        // chip «Cerradas» y la búsqueda también las encuentra (para reabrir una a mano).
        if ($withChip && $request->input('chip') === 'cerradas') {
            $q->inboxClosed();
        } elseif (! $request->filled('q')) {
            $q->inboxActive();
        }
        if ($withChip) {
            match ($request->input('chip')) {
                'sin_atender' => $q->where('status', 'nuevo'),
                'mios'        => $q->where('assigned_to', $request->user()?->id ?? 0),
                'sin_asignar' => $q->whereNull('assigned_to'),
                'duplicados'  => app(\App\Services\LeadDuplicateService::class)->applyFilter($q, $inbox),
                default       => null,
            };
        }
        if ($request->filled('q')) {
            $term = trim($request->q);
            $q->where(function ($w) use ($term) {
                $w->where('contact_name', 'like', "%{$term}%")
                    ->orWhere('contact_email', 'like', "%{$term}%")
                    ->orWhere('contact_phone', 'like', "%{$term}%")
                    ->orWhere('phone_normalized', 'like', "%{$term}%")
                    ->orWhere('contact_whatsapp', 'like', "%{$term}%")
                    ->orWhere('whatsapp_normalized', 'like', "%{$term}%");
            });
        }

        return $q;
    }

    public function index(Request $request)
    {
        // Lead unificado en otro (enlace viejo, aviso, pestaña abierta): se abre el lead que se conservó.
        if ($merged = $this->mergedRedirect($request)) {
            return $merged;
        }

        $view = $request->input('view') === 'embudo' ? 'embudo' : 'bandeja';
        $inbox = $this->inboxFor($request);
        // El menú lateral lo lee para resaltar la bandeja correcta aunque la URL solo traiga ?lead=.
        $request->attributes->set('leads_inbox', $inbox);

        $leads = $this->filtered($request)->orderByDesc('last_activity_at')->orderByDesc('id')->limit(60)->get();
        $this->attachPreviews($leads);

        $selected = null;
        if ($leads->isNotEmpty() || $request->filled('lead')) {
            if ($request->filled('lead')) {
                $selected = $leads->firstWhere('id', (int) $request->lead) ?: Lead::find((int) $request->lead);
            }
            $selected = $selected ?: $leads->first();
        }

        $timeline = [];
        $nextTask = null;
        $openTasks = collect();
        $wa = null;
        $emailCompose = null;
        $leadQuotes = null; // null = sin permiso para ver cotizaciones (la sección no se muestra)
        if ($selected && $request->filled('lead')) {
            // Abrir el lead desde un aviso: lo marca como leído y quita el resaltado de "respuesta pendiente".
            \App\Models\AdminNotification::markSubjectRead($request->user()?->id, 'lead', $selected->id);
            LeadService::clearReplyPending($selected);
        }
        if ($selected) {
            $wa = $this->whatsappState($selected);
            $emailCompose = $this->emailCompose($selected);
            $selected->load(['assignee', 'customer', 'deal', 'deals.quotes', 'deals.stage', 'calls', 'tasks.assignee', 'whatsappConversation', 'noteEntries.author']);
            $timeline = $this->timeline($selected);
            $openTasks = $selected->tasks
                ->where('status', 'open')
                ->sortBy(fn ($t) => [$t->due_at ? 0 : 1, $t->due_at?->timestamp ?? 0, $t->id])
                ->values();
            $nextTask = $openTasks->first();
            if ($request->user()?->hasPermission('quotes')) {
                $leadQuotes = app(QuoteFollowUpService::class)->quotesForLead($selected);
            }
        }

        $bySource = Lead::inbox($inbox)->inboxActive()->open()->selectRaw('source, count(*) as c')->groupBy('source')->pluck('c', 'source');
        // Conteos de la bandeja activa. «correo» ya no es un canal de la entrada: tiene su propia bandeja.
        $channels = [
            'todos'      => (int) $bySource->sum(),
            'whatsapp'   => (int) ($bySource['whatsapp'] ?? 0),
            'llamada'    => (int) ($bySource['llamada'] ?? 0),
            'formulario' => (int) ($bySource['formulario'] ?? 0),
        ];

        $uid = $request->user()?->id ?? 0;
        $chipCounts = [
            'todos'       => $channels['todos'],
            'sin_atender' => Lead::inbox($inbox)->inboxActive()->where('status', 'nuevo')->count(),
            'mios'        => Lead::inbox($inbox)->inboxActive()->open()->where('assigned_to', $uid)->count(),
            'sin_asignar' => Lead::inbox($inbox)->inboxActive()->open()->whereNull('assigned_to')->count(),
            'cerradas'    => Lead::supportsInboxClose() ? Lead::inbox($inbox)->inboxClosed()->open()->count() : 0,
            'duplicados'  => Lead::supportsMerge()
                ? app(\App\Services\LeadDuplicateService::class)->applyFilter(Lead::inbox($inbox)->inboxActive()->open(), $inbox)->count()
                : 0,
        ];

        $times = Lead::inbox($inbox)->whereNotNull('first_contact_at')->where('created_at', '>=', now()->subDays(30))
            ->get(['created_at', 'first_contact_at'])
            ->map(fn ($l) => max(0, $l->created_at->diffInMinutes($l->first_contact_at, false)));
        $kpis = [
            'sin_atender'           => $chipCounts['sin_atender'],
            'primera_respuesta_min' => $times->isEmpty() ? null : (int) round($times->avg()),
        ];

        return view('admin.leads-inbox.index', [
            'view'       => $view,
            'inbox'      => $inbox,
            'inboxCounts' => [
                Lead::INBOX_ENTRADA => [
                    'abiertos' => Lead::inbox(Lead::INBOX_ENTRADA)->inboxActive()->open()->count(),
                    'nuevos'   => Lead::inbox(Lead::INBOX_ENTRADA)->inboxActive()->where('status', 'nuevo')->count(),
                ],
                Lead::INBOX_CORREO => [
                    'abiertos' => Lead::inbox(Lead::INBOX_CORREO)->inboxActive()->open()->count(),
                    'nuevos'   => Lead::inbox(Lead::INBOX_CORREO)->inboxActive()->where('status', 'nuevo')->count(),
                ],
            ],
            'chips'      => $this->activeChips($request),
            'leads'      => $leads,
            'selected'   => $selected,
            'timeline'   => $timeline,
            'nextTask'   => $nextTask,
            'openTasks'  => $openTasks,
            'wa'         => $wa,
            'emailCompose' => $emailCompose,
            'leadQuotes' => $leadQuotes,
            'channels'   => $channels,
            'chipCounts' => $chipCounts,
            'kpis'       => $kpis,
            'board'      => $view === 'embudo' ? $this->board($request) : [],
            'campaigns'  => Lead::whereNotNull('utm_campaign')->distinct()->orderBy('utm_campaign')->pluck('utm_campaign'),
            'users'      => User::where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'counts'     => [
                'nuevos'   => $chipCounts['sin_atender'],
                'abiertos' => $channels['todos'],
            ],
        ]);
    }

    /** Filtros activos como etiquetas removibles (compatibilidad con la vista). */
    private function activeChips(Request $request): array
    {
        $chips = [];
        $labels = ['source' => 'Origen', 'status' => 'Estado', 'campaign' => 'Campaña', 'q' => 'Búsqueda'];
        foreach ($labels as $key => $label) {
            if ($request->filled($key)) {
                $value = match ($key) {
                    'source' => Lead::SOURCES[$request->source] ?? $request->source,
                    'status' => Lead::STATUSES[$request->status] ?? $request->status,
                    default  => $request->input($key),
                };
                $chips[] = ['label' => $label, 'value' => $value, 'remove' => $request->fullUrlWithoutQuery([$key, 'page'])];
            }
        }
        if ($request->filled('tag')) {
            $chips[] = ['label' => 'Etiqueta', 'value' => \App\Models\Tag::whereKey((int) $request->input('tag'))->value('name') ?? '—', 'remove' => $request->fullUrlWithoutQuery(['tag', 'page'])];
        }
        if ($request->filled('assigned_to')) {
            $u = $request->assigned_to === 'sin' ? 'Sin asignar' : optional(User::find($request->assigned_to))->first_name;
            $chips[] = ['label' => 'Asignado', 'value' => $u, 'remove' => $request->fullUrlWithoutQuery(['assigned_to', 'page'])];
        }

        return $chips;
    }

    /** Columnas del embudo: una por estado, con total real y hasta 30 leads. */
    private function board(Request $request): array
    {
        $columns = [];
        foreach (['nuevo', 'contactado', 'calificado', 'convertido'] as $status) {
            $base = $this->filtered($request, false, false)->where('status', $status);
            $total = (clone $base)->count();
            $leads = $base->orderByDesc('last_activity_at')->orderByDesc('id')->limit(30)->get();
            $this->attachPreviews($leads);
            $columns[] = ['status' => $status, 'label' => Lead::STATUSES[$status], 'total' => $total, 'leads' => $leads];
        }

        return $columns;
    }

    /** Agrega ->preview y ->preview_at a cada lead con consultas por lote. */
    private function attachPreviews($leads): void
    {
        if ($leads->isEmpty()) {
            return;
        }
        $ids = $leads->pluck('id')->all();
        $convIds = $leads->pluck('whatsapp_conversation_id')->filter()->unique()->all();

        $latest = function (string $table, string $col, array $keys) {
            if (! $keys) {
                return collect();
            }
            $maxIds = DB::table($table)->whereIn($col, $keys)->groupBy($col)->selectRaw('max(id) as id')->pluck('id');

            return DB::table($table)->whereIn('id', $maxIds)->get()->keyBy($col);
        };

        $wa = $latest('whatsapp_messages', 'conversation_id', $convIds);
        $mail = $latest('lead_inbound_emails', 'lead_id', $ids);
        $call = $latest('lead_calls', 'lead_id', $ids);
        $note = $latest('lead_notes', 'lead_id', $ids);

        foreach ($leads as $lead) {
            $cands = [];
            if ($m = $wa[$lead->whatsapp_conversation_id] ?? null) {
                $cands[] = [$m->sent_at ?? $m->created_at, $m->content ?: '(' . $m->message_type . ')'];
            }
            if ($e = $mail[$lead->id] ?? null) {
                $cands[] = [$e->received_at ?? $e->created_at, trim(\App\Support\EmailBodyFormatter::preview($e->excerpt) ?: (string) $e->subject)];
            }
            if ($c = $call[$lead->id] ?? null) {
                $cands[] = [$c->started_at, 'Llamada ' . ($c->status === 'perdida' ? 'perdida' : 'contestada') . ($c->notes ? ' · ' . $c->notes : '')];
            }
            if ($n = $note[$lead->id] ?? null) {
                $cands[] = [$n->created_at, $n->body];
            }
            $cands = array_values(array_filter($cands, fn ($x) => filled($x[1])));
            usort($cands, fn ($a, $b) => strtotime((string) $b[0]) <=> strtotime((string) $a[0]));

            if ($cands) {
                [$at, $text] = $cands[0];
                $at = $at ? Carbon::parse($at) : null;
            } elseif (filled($lead->getAttribute('notes'))) {
                $at = null;
                $text = $lead->getAttribute('notes');
            } else {
                $at = null;
                $text = '';
            }

            $lead->preview = Str::limit(trim(preg_replace('/\s+/', ' ', (string) $text)), 109, '…');
            $lead->preview_at = $at ?: ($lead->last_activity_at ?: $lead->created_at);
        }
    }

    /** ?lead= de un lead unificado: redirige al lead conservado (misma bandeja y filtros) con un aviso. */
    private function mergedRedirect(Request $request)
    {
        if (! Lead::supportsMerge() || ! $request->filled('lead')) {
            return null;
        }
        $lead = Lead::find((int) $request->input('lead'));
        if (! $lead || ! $lead->isMerged()) {
            return null;
        }
        $target = $lead->mergeTarget();
        if ($target->is($lead)) {
            return null;
        }

        return redirect()->route('admin.leads-inbox.index', array_merge($request->query(), ['lead' => $target->id, 'inbox' => Lead::inboxOf($target->source)]))
            ->with('success', 'El lead #' . $lead->id . ' se unificó en el lead #' . $target->id . '.');
    }

    public function show(Lead $lead)
    {
        if ($lead->isMerged() && ! ($target = $lead->mergeTarget())->is($lead)) {
            return redirect()->route('admin.leads-inbox.show', $target)
                ->with('success', 'El lead #' . $lead->id . ' se unificó en el lead #' . $target->id . '.');
        }
        \App\Models\AdminNotification::markSubjectRead(auth()->id(), 'lead', $lead->id);
        LeadService::clearReplyPending($lead);
        $lead->load(['assignee', 'customer', 'deal', 'deals.quotes', 'deals.stage', 'whatsappConversation', 'poolCalculatorLead', 'calls', 'tasks', 'conversionUploads', 'noteEntries.author']);

        return view('admin.leads-inbox.show', [
            'lead'     => $lead,
            'timeline' => $this->timeline($lead),
            'emailCompose' => $this->emailCompose($lead),
            'users'    => User::where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }

    /** Línea de tiempo: mensajes, llamadas, visitas/eventos de anuncio y tareas. */
    private function timeline(Lead $lead): array
    {
        $items = [];

        if ($lead->whatsapp_conversation_id) {
            foreach ($lead->whatsappConversation?->messages()->latest('sent_at')->limit(50)->get() ?? [] as $m) {
                $items[] = [
                    'at'    => $m->sent_at ?? $m->created_at,
                    'type'  => 'whatsapp',
                    'out'   => $m->sender_type !== 'contact',
                    'title' => $m->sender_type === 'contact'
                        ? 'Mensaje de WhatsApp recibido'
                        : ($m->is_template ? 'Plantilla de WhatsApp enviada' : 'Mensaje de WhatsApp enviado'),
                    'body'  => $m->content ?: '(' . $m->message_type . ')',
                ];
            }
        }

        foreach ($lead->calls as $c) {
            $items[] = [
                'at'    => $c->started_at,
                'type'  => 'llamada',
                'title' => 'Llamada ' . $c->direction . ' · ' . $c->status,
                'body'  => $c->duration_seconds . ' s' . ($c->notes ? ' · ' . $c->notes : ''),
            ];
        }

        if ($lead->visitor_uuid) {
            $visit = $lead->adVisit;
            if ($visit) {
                foreach ($visit->events()->latest('occurred_at')->limit(30)->get() as $e) {
                    $items[] = [
                        'at'    => $e->occurred_at,
                        'type'  => 'anuncio',
                        'title' => 'Evento del sitio: ' . $e->event_type,
                        'body'  => $e->url,
                    ];
                }
                if ($visit->first_seen_at) {
                    $items[] = [
                        'at'    => $visit->first_seen_at,
                        'type'  => 'anuncio',
                        'title' => 'Primera visita' . ($visit->first_utm_campaign ? ' · ' . $visit->first_utm_campaign : ''),
                        'body'  => $visit->first_landing_url,
                    ];
                }
            }
        }

        if ($lead->poolCalculatorLead) {
            $items[] = [
                'at'    => $lead->poolCalculatorLead->created_at,
                'type'  => 'formulario',
                'title' => 'Calculadora de alberca · Ref ' . $lead->poolCalculatorLead->ref,
                'body'  => null,
            ];
        }

        foreach ($lead->tasks as $t) {
            $items[] = ['at' => $t->created_at, 'type' => 'tarea', 'title' => 'Tarea: ' . $t->title, 'body' => Task::statusLabel($t->status)];
        }

        $notes = $lead->relationLoaded('noteEntries') ? $lead->getRelation('noteEntries') : $lead->noteEntries()->with('author')->get();
        foreach ($notes as $n) {
            $items[] = [
                'at'    => $n->created_at,
                'type'  => 'nota',
                'out'   => true,
                'title' => 'Nota de ' . ($n->author?->first_name ?: 'sistema'),
                'body'  => $n->body,
            ];
        }

        $inboundEmails = LeadInboundEmail::where('lead_id', $lead->id)->latest('id')->limit(30)->get();
        $outboundEmails = LeadOutboundEmail::with('sentBy')->where('lead_id', $lead->id)->latest('id')->limit(30)->get();
        // Adjuntos: los guarda la Gestión de correos (IMAP); se cruzan por Message-ID.
        $mailFiles = \App\Http\Controllers\Backend\Crm\LeadEmailAttachmentController::attachmentsByMessageId(
            $inboundEmails->pluck('message_id')->merge($outboundEmails->pluck('message_id'))->all()
        );
        $filesFor = fn ($messageId) => $mailFiles[\App\Models\Mail\EmailMessage::hashMessageId($messageId)] ?? [];

        foreach ($inboundEmails as $em) {
            $items[] = [
                'files'    => $filesFor($em->message_id),
                'at'       => $em->received_at ?? $em->created_at,
                'type'     => 'correo',
                'title'    => 'Correo recibido: ' . ($em->subject ?: '(sin asunto)'),
                'body'     => $em->excerpt,
                'email_id' => $em->id,
                'dir'      => 'in',
                'sent_by'  => null,
                'source'   => null,
                'subject'  => $em->subject,
            ];
        }

        foreach ($outboundEmails as $m) {
            $items[] = [
                'files'    => $filesFor($m->message_id),
                'at'       => $m->sent_at ?? $m->created_at,
                'type'     => 'correo',
                'out'      => true,
                'title'    => 'Correo enviado: ' . ($m->subject ?: '(sin asunto)'),
                'body'     => Str::limit(trim((string) $m->body), 4000),
                'email_id' => $m->id,
                'dir'      => 'out',
                'sent_by'  => $m->sentBy?->full_name,
                'source'   => $m->source ?: LeadOutboundEmail::SOURCE_EXTERNAL,
                'subject'  => $m->subject,
            ];
        }

        $items[] = ['at' => $lead->created_at, 'type' => 'lead', 'title' => 'Lead creado (' . $lead->source_label . ')', 'body' => null];

        usort($items, fn ($a, $b) => ($b['at']?->timestamp ?? 0) <=> ($a['at']?->timestamp ?? 0));

        return $items;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'  => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'source' => 'required|in:' . implode(',', array_keys(Lead::SOURCES)),
            'notes' => 'nullable|string|max:2000',
        ]);

        if (empty($data['phone']) && empty($data['email'])) {
            return back()->withInput()->withErrors(['phone' => 'Captura al menos un teléfono o un correo.']);
        }

        $lead = $this->leads->capture($data);

        return redirect()->route('admin.leads-inbox.show', $lead)->with('success', 'Lead registrado.');
    }

    public function update(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status' => 'nullable|in:' . implode(',', array_keys(Lead::STATUSES)),
            'notes'  => 'nullable|string|max:5000',
        ]);

        if (array_key_exists('notes', $data)) {
            $lead->notes = $data['notes'];
            $lead->save();
        }
        if (! empty($data['status'])) {
            $this->leads->changeStatus($lead, $data['status']);
        }

        return back()->with('success', 'Lead actualizado.');
    }

    public function assign(Request $request, Lead $lead)
    {
        $data = $request->validate(['assigned_to' => 'nullable|exists:users,id']);
        $this->leads->assign($lead, $data['assigned_to'] ?? null);

        return back()->with('success', 'Responsable actualizado.');
    }

    public function convert(Request $request, Lead $lead)
    {
        $request->validate(['target' => 'required|in:deal,customer']);

        if ($request->target === 'customer') {
            $this->leads->convertToCustomer($lead);

            return back()->with('success', 'Cliente vinculado al lead.');
        }

        $deal = $this->leads->convertToDeal($lead, $request->user());
        if (! $deal) {
            return back()->with('error', 'No hay un pipeline de Negocios activo con etapas para crear el negocio.');
        }
        $this->leads->changeStatus($lead, 'calificado');

        return redirect()->route('admin.deals.show', $deal->id)->with('success', 'Negocio creado desde el lead.');
    }

    /**
     * «Cerrar conversación»: el lead sale de la bandeja (lista y conteos) hasta que el cliente vuelva a
     * escribir o llamar (LeadService::reopenInbox). No cambia su estado ni su etapa.
     */
    public function closeConversation(Request $request, Lead $lead)
    {
        if (! $this->leads->closeInbox($lead, $request->user()?->id)) {
            return back()->with('error', 'Falta aplicar la migración de «Cerrar conversación» (php artisan migrate).');
        }

        // De vuelta a la bandeja con los mismos filtros, sin el lead (ya no aparece en la lista). Dentro de la
        // Ficha del lead del Embudo (embed / from=embudo) se queda en el mismo lead, ahora marcado como cerrado.
        $params = $this->inboxReturnParams($request, $lead);
        if ($request->boolean('embed') || $request->input('from') === 'embudo') {
            $params['lead'] = $lead->id;
        }

        return redirect()->route('admin.leads-inbox.index', $params)
            ->with('success', 'Conversación cerrada. Volverá a la bandeja cuando el cliente escriba de nuevo.');
    }

    public function destroy(Request $request, Lead $lead)
    {
        $name = $lead->display_name;
        $inbox = Lead::inboxOf($lead->source);
        $this->leads->deleteLead($lead, $request->user());

        $message = 'Lead «' . $name . '» eliminado.';
        if ($request->boolean('embed')) {
            // Dentro de la Ficha del lead del Embudo (iframe): se recarga el tablero de fuera.
            return response()->view('admin.leads-inbox.deleted-embed', ['message' => $message]);
        }

        $params = $this->inboxReturnParams($request, $lead);
        $params['inbox'] = $inbox;

        return redirect()->route('admin.leads-inbox.index', $params)->with('success', $message);
    }

    public function reopenConversation(Request $request, Lead $lead)
    {
        $this->leads->reopenInbox($lead);

        $params = $this->inboxReturnParams($request, $lead);
        if (($params['chip'] ?? null) === 'cerradas') {
            unset($params['chip']);
        }

        return redirect()->route('admin.leads-inbox.index', $params + ['lead' => $lead->id])
            ->with('success', 'Conversación reabierta: vuelve a estar en la bandeja.');
    }

    /** Filtros de la bandeja que vienen del formulario (campos ocultos) para regresar a la misma vista. */
    private function inboxReturnParams(Request $request, Lead $lead): array
    {
        $params = array_filter(
            $request->only(['source', 'chip', 'q', 'assigned_to', 'campaign', 'status', 'from']),
            fn ($v) => is_scalar($v) && $v !== ''
        );

        return ['inbox' => Lead::inboxOf($lead->source)] + $params;
    }

    public function storeNote(Request $request, Lead $lead)
    {
        $data = $request->validate(['body' => 'required|string|max:2000']);

        LeadNote::create(['lead_id' => $lead->id, 'user_id' => $request->user()?->id, 'body' => $data['body']]);
        $lead->forceFill(['last_activity_at' => now()])->save();
        LeadService::clearReplyPending($lead);

        return redirect()->route('admin.leads-inbox.index', ['lead' => $lead->id])->with('success', 'Nota agregada.');
    }

    public function storeCall(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status'           => 'required|in:contestada,perdida',
            'direction'        => 'nullable|in:entrante,saliente',
            'duration_seconds' => 'nullable|integer|min:0|max:86400',
            'started_at'       => 'nullable|date',
            'notes'            => 'nullable|string|max:1000',
        ]);

        $this->leads->recordCall($data + ['lead_id' => $lead->id]);

        return back()->with('success', 'Llamada registrada.');
    }

    public function updateContact(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'name'     => 'nullable|string|max:150',
            'company'  => 'nullable|string|max:150',
            'phone'    => 'nullable|string|max:40',
            'whatsapp' => 'nullable|string|max:40',
            'email'    => 'nullable|string|max:150',
            'website'  => 'nullable|string|max:255',
            'position' => 'nullable|string|max:120',
        ]);

        $this->leads->updateContact($lead, $data);

        // Cargo del contacto (vacío = "Contacto").
        if ($request->has('position')) {
            $lead->forceFill(['contact_position' => trim((string) ($data['position'] ?? '')) ?: null])->save();
        }

        return redirect()->route('admin.leads-inbox.index', ['lead' => $lead->id])->with('success', 'Datos de contacto actualizados.');
    }

    // ── WhatsApp desde la bandeja ───────────────────────────────────────

    /** Cuenta de la API oficial con la que se escribe a este lead (la de su conversación o la primera activa). */
    private function whatsappAccountFor(Lead $lead): ?WhatsappAccount
    {
        $conversation = $lead->whatsappConversation;
        if ($conversation?->account?->is_active) {
            return $conversation->account;
        }

        // La cuenta elegida en Embudo de Venta > Configuración (si es de la API oficial) va primero.
        $preferred = WhatsappAccount::funnelDefault();
        if ($preferred && ($preferred->connection_type === null || $preferred->connection_type === 'meta_cloud_api')) {
            return $preferred;
        }

        return WhatsappAccount::active()
            ->where(fn ($q) => $q->whereNull('connection_type')->orWhere('connection_type', 'meta_cloud_api'))
            ->orderBy('id')
            ->first();
    }

    private function whatsappConversationFor(Lead $lead, WhatsappAccount $account): ?WhatsappConversation
    {
        $linked = $lead->whatsappConversation;
        if ($linked && (int) $linked->account_id === (int) $account->id) {
            return $linked;
        }

        $target = $lead->whatsapp_target;

        return $target ? app(WhatsappService::class)->findConversationByPhone($account, $target) : null;
    }

    /** @return array{ready:bool,reason:?string,number:?string,window_open:bool,window_until:?\Illuminate\Support\Carbon} */
    private function whatsappState(Lead $lead): array
    {
        $state = ['ready' => false, 'reason' => null, 'number' => $lead->whatsapp_display, 'window_open' => false, 'window_until' => null];

        if (! $lead->whatsapp_target) {
            $state['reason'] = 'Este lead no tiene número de WhatsApp ni teléfono. Captúralo en "Editar contacto".';

            return $state;
        }
        $account = $this->whatsappAccountFor($lead);
        if (! $account || ! $account->phone_number_id || ! $account->access_token) {
            $state['reason'] = 'No hay una cuenta de WhatsApp API activa con credenciales. Configúrala en Integraciones.';

            return $state;
        }

        $state['ready'] = true;
        $conversation = $this->whatsappConversationFor($lead, $account);
        $inbound = $conversation?->lastInboundMessage;
        if ($inbound?->sent_at && $inbound->sent_at->copy()->addHours(24)->isFuture()) {
            $state['window_open'] = true;
            $state['window_until'] = $inbound->sent_at->copy()->addHours(24);
        }

        return $state;
    }

    /** Plantillas aprobadas (Meta) para el selector; se piden al abrir la pestaña. */
    public function whatsappTemplates(Lead $lead, WhatsappService $service)
    {
        $account = $this->whatsappAccountFor($lead);
        if (! $account) {
            return response()->json(['templates' => []]);
        }

        return response()->json(['templates' => array_values($service->approvedTemplates($account))]);
    }

    public function sendWhatsapp(Request $request, Lead $lead, WhatsappService $service)
    {
        $data = $request->validate([
            'type'          => 'required|in:text,template',
            'text'          => 'required_if:type,text|nullable|string|max:4000',
            'template_name' => ['required_if:type,template', 'nullable', 'string', 'max:150', 'regex:/^[a-z0-9_]+$/'],
            'language'      => ['nullable', 'string', 'max:10', 'regex:/^[a-z]{2,3}(_[A-Za-z]{2})?$/'],
            'params'        => 'nullable|array|max:10',
            'params.*'      => 'nullable|string|max:1024',
        ]);

        $back = redirect()->route('admin.leads-inbox.index', ['lead' => $lead->id])->with('composer_tab', 'whatsapp');

        $state = $this->whatsappState($lead);
        if (! $state['ready']) {
            return $back->with('error', $state['reason']);
        }
        if ($data['type'] === 'text' && ! $state['window_open']) {
            return $back->withInput()->with('error', 'La ventana de 24 h está cerrada: solo puedes enviar una plantilla aprobada para reabrir la conversación.');
        }

        $account = $this->whatsappAccountFor($lead);
        $conversation = $this->whatsappConversationFor($lead, $account) ?? WhatsappConversation::create([
            'account_id'    => $account->id,
            'customer_id'   => $lead->customer_id,
            'contact_phone' => ltrim($lead->whatsapp_target, '+'),
            'status'        => 'open',
            'started_at'    => now(),
            'unread_count'  => 0,
        ]);

        if ($data['type'] === 'template') {
            $params = array_values(array_map('trim', $data['params'] ?? []));
            if (in_array('', $params, true)) {
                return $back->withInput()->with('error', 'Completa todos los parámetros de la plantilla.');
            }
            $message = $service->sendTemplateMessage($conversation, $data['template_name'], $params, $data['language'] ?? 'es_MX');
        } else {
            $message = $service->sendTextMessage($conversation, trim($data['text']));
        }

        if (! $message->external_message_id) {
            // Meta no aceptó el mensaje: no se deja en el historial como si se hubiera enviado.
            $message->delete();
            $detail = $service->lastError['message'] ?? null;
            $code = (int) ($service->lastError['code'] ?? 0);

            if ($code === 190) {
                return $back->withInput()->with('error', 'WhatsApp rechazó el token de acceso (expirado o inválido). Recibir mensajes sigue funcionando, pero para enviar hay que poner un Access Token vigente en Integraciones > WhatsApp API > Credenciales > Editar (usa un token permanente de usuario del sistema).');
            }

            return $back->withInput()->with('error', 'WhatsApp no aceptó el mensaje' . ($detail ? ': ' . $detail : '.') . ' Revisa Integraciones > WhatsApp API > Probar conexión.');
        }

        if ((int) $lead->whatsapp_conversation_id !== (int) $conversation->id) {
            $lead->whatsapp_conversation_id = $conversation->id;
        }
        $lead->last_activity_at = now();
        $lead->save();
        LeadService::clearReplyPending($lead);
        if ($lead->status === 'nuevo') {
            $this->leads->changeStatus($lead, 'contactado');
        }

        return $back->with('success', $data['type'] === 'template' ? 'Plantilla enviada por WhatsApp.' : 'Mensaje enviado por WhatsApp.');
    }

    // ── Correo desde la bandeja ─────────────────────────────────────────

    /**
     * Datos para el compositor de correo del lead.
     *
     * @return array{can_send:bool,reason:?string,to:?string,subject:string,signature:string,from:string,sender_address:string,uses_default_sender:bool,templates:array,quotes:array,open_task:?array,in_reply_to:?string}
     */
    public function emailCompose(Lead $lead): array
    {
        $mail = app(LeadMailService::class);

        $reason = null;
        if (! filter_var((string) $lead->contact_email, FILTER_VALIDATE_EMAIL)) {
            $reason = 'Este lead no tiene correo. Captúralo en "Editar contacto".';
        } else {
            $reason = $mail->smtpProblem();
        }

        $inbound = $mail->latestInbound($lead);
        $subject = trim((string) $inbound?->subject);
        if ($subject !== '' && ! preg_match('/^\s*(re|rv)\s*:/i', $subject)) {
            $subject = 'Re: ' . $subject;
        }

        $quotes = $lead->customer_id
            ? Quote::where('customer_id', $lead->customer_id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (Quote $q) => [
                    'id'           => $q->id,
                    'number'       => $q->quote_number,
                    'status_label' => Quote::statusLabel((string) $q->status),
                    'total_label'  => '$' . number_format((float) $q->total, 2) . ($q->currency ? ' ' . $q->currency : ''),
                ])->all()
            : [];

        $task = $mail->replyTask($lead);
        $sender = $mail->sender();
        $fromName = (string) $sender['name'];
        $fromAddress = $sender['address'];

        return [
            'can_send'    => $reason === null,
            'reason'      => $reason,
            'to'          => $lead->contact_email,
            'subject'     => $subject,
            'signature'   => $mail->signature(),
            'from'        => $fromName !== '' ? $fromName . ' <' . $fromAddress . '>' : $fromAddress,
            'sender_address'     => $fromAddress,
            'uses_default_sender' => $sender['uses_default'],
            'templates'  => EmailTemplate::orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all(),
            'quotes'      => $quotes,
            'open_task'   => $task ? ['id' => $task->id, 'title' => $task->title] : null,
            'in_reply_to' => $inbound?->message_id,
        ];
    }

    /** Plantilla de correo con los tokens resueltos para este lead (asunto + texto plano). */
    public function emailTemplate(Lead $lead, int $template, EmailTemplateService $service)
    {
        $tpl = EmailTemplate::findOrFail($template);

        $recipient = $lead->customer;
        if (! $recipient) {
            // Contacto del lead como destinatario temporal (no se guarda).
            $recipient = (new Customer())->forceFill([
                'first_name' => (string) $lead->contact_name,
                'last_name'  => '',
                'email'      => $lead->contact_email,
                'company'    => $lead->contact_company,
            ]);
        }

        $rendered = $service->render($tpl, $recipient);

        return response()->json([
            'subject' => trim((string) $rendered['subject']),
            'body'    => $this->htmlToPlainText((string) $rendered['html']),
        ]);
    }

    /** HTML a texto plano conservando saltos de línea, párrafos y enlaces. */
    private function htmlToPlainText(string $html): string
    {
        $html = preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '$2 ($1)', $html);
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<\/(p|div|tr|h[1-6]|li|table)>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/ *\n */', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    public function sendEmail(Request $request, Lead $lead, LeadMailService $mail)
    {
        $request->merge(['to' => trim((string) $request->input('to'))]);

        $data = $request->validate([
            'to'          => 'required|email|max:255',
            'cc'          => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) use ($mail, $request) {
                try {
                    $mail->parseCc($value, strtolower((string) $request->input('to')));
                } catch (RuntimeException $e) {
                    $fail($e->getMessage());
                }
            }],
            'subject'     => 'required|string|max:255',
            'body'        => 'required|string|max:20000',
            'quote_ids'   => 'nullable|array|max:10',
            'quote_ids.*' => 'integer',
            'files'       => 'nullable|array|max:3',
            'files.*'     => 'file|max:10240|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,zip',
            'close_task'  => 'nullable|boolean',
        ]);

        $back = redirect()->route('admin.leads-inbox.index', ['lead' => $lead->id])->with('composer_tab', 'correo');

        try {
            $cc = $mail->parseCc($data['cc'] ?? null, strtolower($data['to']));
            $email = $mail->send($lead, [
                'to'         => $data['to'],
                'cc'         => $cc,
                'subject'    => $data['subject'],
                'body'       => $data['body'],
                'quote_ids'  => $data['quote_ids'] ?? [],
                'files'      => $request->file('files', []),
                'close_task' => (bool) ($data['close_task'] ?? false),
            ], $request->user());
        } catch (RuntimeException $e) {
            return $back->withInput($request->except('files'))->with('error', $e->getMessage());
        }

        return $back->with('success', 'Correo enviado a ' . $email->to_email . '.');
    }
}

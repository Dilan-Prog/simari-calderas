<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Task;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use App\Services\LeadService;
use App\Support\LeadStages;
use App\Services\WhatsappBaileysService;
use App\Services\WhatsappGateway;
use App\Services\WhatsappService;
use Illuminate\Http\Request;

/**
 * "Embudo de Venta" (Fase 13 del plan): kanban de conversaciones de
 * WhatsApp agrupadas por etapa, sobre un Pipeline `channel='whatsapp'`
 * (Fase 12). Mover una conversación de etapa NUNCA toca el Deal vinculado
 * (decisión confirmada del plan — son dos tableros independientes que solo
 * comparten Customer/contacto de fondo).
 */
class WhatsappFunnelController extends Controller
{
    public function __construct(
        private WhatsappService $whatsappService,
        private DealService $dealService,
        private WhatsappGateway $gateway
    ) {}

    /**
     * Servicio de envío según el tipo de cuenta (WhatsappGateway): API oficial de Meta
     * (WhatsappService, ventana de 24 h y plantillas) o WhatsApp Web por QR
     * (WhatsappBaileysService, texto libre siempre y sin plantillas). Ambos exponen el
     * mismo contrato público, así que el resto del controlador no ramifica más allá de esto.
     */
    private function resolveService(WhatsappAccount $account): WhatsappService|WhatsappBaileysService
    {
        return $this->gateway->for($account);
    }

    /** Motivo por el que la cuenta no puede enviar ahora, o null si puede. */
    private function cannotSendReason(WhatsappAccount $account): ?string
    {
        if ($account->canSend()) {
            return null;
        }
        if (! $account->is_active) {
            return "La cuenta de WhatsApp «{$account->name}» está desactivada.";
        }

        return $account->isQr()
            ? "La sesión de WhatsApp QR «{$account->name}» está desconectada. Vincula el número en Integraciones > WhatsApp QR."
            : "La cuenta de WhatsApp API «{$account->name}» no tiene Phone Number ID o Access Token. Configúrala en Integraciones.";
    }

    /** Cuenta para conversaciones nuevas: la preferida del Embudo si puede enviar, luego cualquier activa que pueda. */
    private function defaultAccount(): ?WhatsappAccount
    {
        $preferred = WhatsappAccount::funnelDefault();
        if ($preferred?->canSend()) {
            return $preferred;
        }
        $active = WhatsappAccount::active()->orderBy('id')->get();

        return $active->first(fn (WhatsappAccount $a) => $a->canSend()) ?? $preferred ?? $active->first();
    }

    /**
     * Kanban principal. Acepta ?pipeline_id= para cambiar de embudo
     * (siempre restringido a pipelines channel='whatsapp'), y filtros
     * client-agnostic (search, agent_id, unread, stale) resueltos aquí en
     * servidor para no traer todas las conversaciones al cliente.
     */
    public function index(Request $request)
    {
        $pipelines = Pipeline::query()->whatsapp()->orderBy('name')->get();

        if ($request->filled('pipeline_id')) {
            $pipeline = $pipelines->firstWhere('id', (int) $request->pipeline_id);
        } else {
            $pipeline = $pipelines->firstWhere('is_default', true) ?? $pipelines->first();
        }

        $stages = collect();
        $conversationsByStage = collect();
        $leadsByStage = collect();
        $linkedLeads = collect();
        $tasksByLead = collect();

        if ($pipeline) {
            $stages = PipelineStage::where('pipeline_id', $pipeline->id)
                ->orderBy('order')
                ->get();

            // Se eager-carga messages() completo (ordenado ascendente, igual
            // que el modal) en vez de limitarlo por conversación — Eloquent
            // no soporta un limit() por-padre confiable en un eager load de
            // hasMany en este contexto; el volumen esperado por
            // conversación es bajo. La vista solo usa el último
            // (->messages->last()) para el preview de la tarjeta.
            $query = WhatsappConversation::with(['customer', 'assignedUser', 'deal', 'messages' => function ($q) {
                    $q->orderBy('sent_at');
                }])
                ->where('pipeline_id', $pipeline->id)
                ->open();

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('contact_phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('company', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->filled('agent_id')) {
                $query->where('assigned_user_id', $request->agent_id);
            }

            if ($request->boolean('unread')) {
                $query->where('unread_count', '>', 0);
            }

            if ($request->boolean('stale')) {
                $query->stale();
            }

            // Chat que solo tiene leads unificados en otro (el conservado se quedó con su propio chat): fuera del tablero.
            if (Lead::supportsMerge()) {
                $leadOf = fn ($q) => $q->selectRaw('1')->from('leads')->whereColumn('leads.whatsapp_conversation_id', 'whatsapp_conversations.id');
                $query->where(fn ($q) => $q
                    ->whereNotExists(fn ($s) => $leadOf($s)->whereNotNull('leads.merged_into_id'))
                    ->orWhereExists(fn ($s) => $leadOf($s)->whereNull('leads.merged_into_id')));
            }

            $conversations = $query->orderByDesc('last_message_at')->get();
            $conversationsByStage = $conversations->groupBy('pipeline_stage_id');

            // Lead de cada conversación: de ahí sale el responsable cuando la conversación no
            // tiene agente propio (el responsable se asigna desde la bandeja de leads).
            $linkedLeads = Lead::with(['assignee', 'deal', 'deals.stage'])
                ->whereIn('whatsapp_conversation_id', $conversations->pluck('id'))
                ->notMerged()
                ->get()
                ->keyBy('whatsapp_conversation_id');

            $leadsByStage = $this->leadsWithoutConversation($request, $pipeline, $stages);

            // Tareas abiertas de cada lead (la mas proxima sale en la tarjeta como "Hoy · Enviar ficha...").
            $leadIds = $linkedLeads->pluck('id')->merge($leadsByStage->flatten(1)->pluck('id'))->unique()->values();
            $tasksByLead = $leadIds->isEmpty() ? collect() : Task::open()
                ->where('taskable_type', Lead::class)
                ->whereIn('taskable_id', $leadIds)
                ->orderByRaw('due_at is null')
                ->orderBy('due_at')
                ->get()
                ->groupBy('taskable_id');
        }

        $agents = User::orderBy('first_name')->get();
        $accounts = WhatsappAccount::active()->orderBy('name')->get();
        // La cuenta elegida en Configuración va primero: es la que se preselecciona en chats nuevos y da las plantillas.
        if ($preferred = WhatsappAccount::funnelDefault()) {
            $accounts = $accounts->sortBy(fn ($a) => $a->id === $preferred->id ? 0 : 1)->values();
        }
        // Las plantillas solo existen en la API oficial: se toman de la primera cuenta Meta (las QR no tienen).
        $templateAccount = $accounts->first(fn (WhatsappAccount $a) => $this->gateway->supportsTemplates($a));
        $templates = $templateAccount
            ? $this->resolveService($templateAccount)->approvedTemplates($templateAccount)
            : config('whatsapp.approved_templates', []);
        $dealPipelines = Pipeline::query()->deals()->with('stages')->orderBy('name')->get();

        return view('admin.whatsapp-funnel.index', compact(
            'pipelines',
            'pipeline',
            'stages',
            'conversationsByStage',
            'leadsByStage',
            'linkedLeads',
            'tasksByLead',
            'agents',
            'accounts',
            'templates',
            'dealPipelines'
        ));
    }

    /**
     * Leads que no tienen conversación de WhatsApp (correo, formulario, llamada, manual), agrupados por
     * etapa, para que el Embudo muestre también esos contactos. Los que ya tienen conversación salen como
     * tarjeta de esa conversación. Con los filtros "Sin leer" / "Sin responder" no aplican (son de chat).
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Lead>>
     */
    private function leadsWithoutConversation(Request $request, Pipeline $pipeline, $stages)
    {
        if ($request->boolean('unread') || $request->boolean('stale')) {
            return collect();
        }

        $isDefault = (int) optional(LeadStages::defaultPipeline())->id === (int) $pipeline->id;
        $stageIds = $stages->pluck('id')->all();

        $query = Lead::with(['assignee', 'customer', 'deal', 'deals.stage'])
            ->notMerged()
            ->whereNull('whatsapp_conversation_id')
            ->where(function ($q) use ($stageIds, $isDefault) {
                $q->whereIn('pipeline_stage_id', $stageIds);
                if ($isDefault) {
                    $q->orWhereNull('pipeline_stage_id');
                }
            });

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('contact_name', 'like', "%{$s}%")
                    ->orWhere('contact_phone', 'like', "%{$s}%")
                    ->orWhere('contact_email', 'like', "%{$s}%");
            });
        }
        if ($request->filled('agent_id')) {
            $query->where('assigned_to', $request->agent_id);
        }

        $leads = $query->orderByDesc('last_activity_at')->orderByDesc('id')->limit(300)->get();

        // Último correo recibido de cada lead, para la vista previa de la tarjeta.
        $previews = LeadInboundEmail::whereIn('lead_id', $leads->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('lead_id')
            ->keyBy('lead_id');

        foreach ($leads as $lead) {
            $mail = $previews->get($lead->id);
            $lead->funnel_preview = $mail ? trim(($mail->subject ?: '') . ' ' . ($mail->excerpt ?: '')) : trim((string) $lead->notes);
            $lead->funnel_stage_id = LeadStages::current($lead, $stages)?->id;
        }

        return $leads->groupBy('funnel_stage_id');
    }

    /** Arrastre de una tarjeta de lead (sin conversación) a otra etapa: misma lógica que la bandeja. */
    public function moveLead(Request $request, Lead $lead)
    {
        $data = $request->validate(['to_stage_id' => 'required|exists:pipeline_stages,id']);

        $stage = PipelineStage::with('pipeline')->findOrFail($data['to_stage_id']);
        if ($stage->pipeline?->channel !== Pipeline::CHANNEL_WHATSAPP) {
            return response()->json(['errors' => ['to_stage_id' => ['Esa etapa no es del Embudo de Venta.']]], 422);
        }

        LeadStages::move($lead, $stage);

        return response()->json(['success' => true]);
    }

    /**
     * Abre la ficha del lead de una conversación. Si la conversación aún no tiene lead
     * (p. ej. un chat que solo tiene mensajes enviados), lo crea en ese momento con la
     * misma etapa del embudo, para que todo se trabaje desde la ficha y no desde el modal viejo.
     */
    public function openLead(Request $request, WhatsappConversation $conversation)
    {
        $lead = Lead::where('whatsapp_conversation_id', $conversation->id)->notMerged()->latest('id')->first()
            ?? Lead::where('whatsapp_conversation_id', $conversation->id)->latest('id')->first()?->mergeTarget();

        if (! $lead) {
            $lead = app(LeadService::class)->capture([
                'source'                   => 'whatsapp',
                'phone'                    => $conversation->contact_phone,
                'customer_id'              => $conversation->customer_id,
                'whatsapp_conversation_id' => $conversation->id,
                'at'                       => $conversation->last_message_at ?? now(),
                'skip_arrival_task'        => true,
            ]);
            if ($conversation->assigned_user_id && ! $lead->assigned_to) {
                $lead->forceFill(['assigned_to' => $conversation->assigned_user_id])->save();
            }
            LeadStages::syncLeadFromConversation($conversation);
        }

        $params = ['lead' => $lead->id, 'from' => 'embudo'];
        if ($request->boolean('embed')) {
            $params['embed'] = 1;
        }

        return redirect()->route('admin.leads-inbox.index', $params);
    }

    /**
     * Endpoint AJAX del drag&drop del kanban — solo actualiza
     * whatsapp_conversations.pipeline_stage_id (y pipeline_id, por si la
     * columna destino pertenece a otro embudo). Jamás toca
     * deals.pipeline_stage_id aunque la conversación tenga deal_id.
     */
    public function moveStage(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate([
            'to_stage_id' => 'required|exists:pipeline_stages,id',
        ]);

        $toStage = PipelineStage::findOrFail($data['to_stage_id']);

        $conversation->pipeline_stage_id = $toStage->id;
        $conversation->pipeline_id = $toStage->pipeline_id;
        $conversation->save();

        return response()->json([
            'success' => true,
            'conversation' => $conversation->fresh(['customer', 'assignedUser', 'deal']),
        ]);
    }

    /**
     * Carga el hilo completo para el modal de chat. Marca la conversación
     * como leída (unread_count=0) al abrirse — es el único lugar donde el
     * contador se resetea, ya que representa que un agente la revisó.
     */
    public function messages(WhatsappConversation $conversation)
    {
        $conversation->load(['messages' => function ($q) {
            $q->orderBy('sent_at');
        }, 'customer', 'assignedUser', 'deal', 'account']);

        if ($conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }

        $account = $conversation->account;
        $service = $account ? $this->resolveService($account) : $this->whatsappService;

        $templates = $account
            ? $service->approvedTemplates($account)
            : config('whatsapp.approved_templates', []);

        // Clip > «Cotización del cliente» (solo WhatsApp QR): cotizaciones del cliente de la conversación.
        $quoteCustomerId = $account?->isQr() ? $this->quoteCustomerId($conversation) : null;

        return response()->json([
            'conversation' => $conversation,
            'messages' => $conversation->messages,
            'within_window' => $service->isWithin24hWindow($conversation),
            'templates' => $templates,
            // Canal de la conversación: en QR no hay plantillas ni ventana de 24 h.
            'is_qr' => (bool) $account?->isQr(),
            'supports_templates' => $account ? $this->gateway->supportsTemplates($account) : true,
            'channel_label' => $account?->connectionLabel(),
            'send_blocked_reason' => $account?->isQr() ? $this->cannotSendReason($account) : null,
            'quotes_customer_id' => $quoteCustomerId,
            'customer_quotes' => app(\App\Services\QuotePdfService::class)->customerMenu($quoteCustomerId),
        ]);
    }

    /** Cliente cuyas cotizaciones se pueden mandar: el de la conversación o, si no tiene, el de su lead. */
    private function quoteCustomerId(WhatsappConversation $conversation): ?int
    {
        $id = $conversation->customer_id
            ?: Lead::where('whatsapp_conversation_id', $conversation->id)->whereNotNull('customer_id')->latest('id')->value('customer_id');

        return $id ? (int) $id : null;
    }

    /**
     * Envía un mensaje desde el modal de chat. type=text solo es válido
     * dentro de la ventana de 24h (WhatsappService no lo bloquea a nivel
     * HTTP, así que la regla se aplica aquí antes de llamar al servicio).
     * type=template siempre está permitido (es la única forma de reabrir
     * conversación fuera de ventana).
     */
    public function sendMessage(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate([
            'type' => 'required|in:text,template',
            'text' => 'nullable|string|max:4000',
            'file' => 'nullable|file|max:16384',
            'quote_id' => 'nullable|integer',
            'template_name' => 'required_if:type,template|nullable|string|max:150',
            'params' => 'nullable|array',
        ]);
        $upload = $request->file('file');
        $quoteId = !$upload && $data['type'] === 'text' ? (int) ($data['quote_id'] ?? 0) : 0;
        $quotePdfs = app(\App\Services\QuotePdfService::class);
        $quote = $quoteId ? $quotePdfs->forCustomer($this->quoteCustomerId($conversation), [$quoteId])->first() : null;
        if ($quoteId && !$quote) {
            return response()->json([
                'message' => 'La cotización seleccionada no pertenece al cliente de esta conversación.',
            ], 422);
        }
        if ($data['type'] === 'text' && !$upload && !$quote && trim((string) ($data['text'] ?? '')) === '') {
            return response()->json([
                'message' => 'Escribe un mensaje o adjunta un archivo.',
                'errors' => ['text' => ['Escribe un mensaje o adjunta un archivo.']],
            ], 422);
        }

        if (!$conversation->account) {
            return response()->json([
                'message' => 'Esta conversación no tiene una cuenta de WhatsApp asociada.',
            ], 422);
        }

        $account = $conversation->account;
        $service = $this->resolveService($account);

        if ($account->isQr()) {
            if ($data['type'] === 'template') {
                return response()->json([
                    'message' => 'Las plantillas solo existen en la API oficial de Meta. Por WhatsApp QR envía un mensaje de texto.',
                ], 422);
            }
            $service instanceof WhatsappBaileysService && $service->ensureReady($account);
            if ($reason = $this->cannotSendReason($account)) {
                return response()->json(['message' => $reason], 422);
            }
        }

        if ($data['type'] === 'text') {
            if ($this->gateway->requires24hWindow($account) && !$service->isWithin24hWindow($conversation)) {
                return response()->json([
                    'message' => 'La ventana de 24h para texto libre está cerrada. Usa una plantilla aprobada para reabrir la conversación.',
                ], 422);
            }

            if ($upload || $quote) {
                if (!$service instanceof WhatsappBaileysService) {
                    return response()->json([
                        'message' => 'Por ahora los archivos solo se pueden enviar por WhatsApp QR. En la API de Meta envía el mensaje como texto.',
                    ], 422);
                }
                $caption = trim((string) ($data['text'] ?? ''));
                $quotePdf = $quote ? $quotePdfs->temporaryUpload($quote) : null;
                try {
                    $message = $service->sendMediaMessage($conversation, $upload ?? $quotePdf, $caption !== '' ? $caption : null);
                } finally {
                    $quotePdfs->discard($quotePdf);
                }
            } else {
                $message = $service->sendTextMessage($conversation, $data['text']);
            }
        } else {
            $message = $service->sendTemplateMessage(
                $conversation,
                $data['template_name'],
                $data['params'] ?? []
            );
        }

        if (!$message->external_message_id && $account->isQr()) {
            // El microservicio QR no aceptó el mensaje: no se deja en el historial como enviado.
            $message->delete();
            $detail = $service->lastError['message'] ?? null;

            return response()->json([
                'message' => 'WhatsApp QR no aceptó el mensaje' . ($detail ? ': ' . $detail : '.') . ' Revisa que el número siga vinculado en Integraciones > WhatsApp QR.',
            ], 422);
        }

        if ($message->external_message_id) {
            // Respondió un usuario: los leads de esta conversación dejan de estar resaltados.
            \App\Models\Lead::where('whatsapp_conversation_id', $conversation->id)->whereNotNull('reply_pending_at')->update(['reply_pending_at' => null]);
        }

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }

    /**
     * Botón "Reasignar agente" del panel derecho del chat.
     */
    public function reassignAgent(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate([
            'assigned_user_id' => 'nullable|exists:users,id',
        ]);

        $conversation->update(['assigned_user_id' => $data['assigned_user_id'] ?? null]);

        // El responsable es el mismo en la bandeja de leads: se refleja en el lead de esta conversación.
        $leads = app(LeadService::class);
        foreach (Lead::where('whatsapp_conversation_id', $conversation->id)->get() as $lead) {
            $leads->assign($lead, $data['assigned_user_id'] ?? null);
        }

        return response()->json([
            'success' => true,
            'conversation' => $conversation->fresh(['assignedUser']),
        ]);
    }

    /**
     * Botón "Crear negocio" del panel derecho del chat. Reutiliza
     * DealService::create() (el flujo normal de alta de Deals) en vez de
     * duplicar la lógica de folio/historial de etapa — solo se encarga de
     * prellenar los datos de contacto desde la conversación/Customer y de
     * setear whatsapp_conversations.deal_id al terminar. El Deal resultante
     * es un negocio real y normal del módulo de Negocios, con su propio
     * pipeline/etapa, independiente del embudo de WhatsApp.
     */
    public function createDeal(Request $request, WhatsappConversation $conversation)
    {
        if ($conversation->deal_id) {
            return response()->json([
                'message' => 'Esta conversación ya tiene un negocio vinculado.',
            ], 422);
        }

        $data = $request->validate([
            'pipeline_id' => 'required|exists:pipelines,id',
            'pipeline_stage_id' => 'nullable|exists:pipeline_stages,id',
            'name' => 'required|string|max:255',
            'amount' => 'nullable|numeric|min:0',
            'owner_id' => 'nullable|exists:users,id',
        ]);

        $customer = $conversation->customer;

        $dealData = array_merge($data, [
            'customer_id' => $customer?->id,
            'company_snapshot' => $customer?->company,
            'contact_snapshot_name' => $customer
                ? trim($customer->first_name . ' ' . $customer->last_name)
                : null,
            'contact_snapshot_email' => $customer?->email,
            'contact_snapshot_phone' => $conversation->contact_phone,
            'source' => 'whatsapp',
        ]);

        $deal = $this->dealService->create($dealData);

        $conversation->update(['deal_id' => $deal->id]);

        return response()->json([
            'success' => true,
            'deal' => $deal,
            'redirect' => route('admin.deals.show', $deal),
        ]);
    }

    /**
     * Quick action "WhatsApp" de la tarjeta de Deal en Negocios (Fase 14):
     * busca o crea la WhatsappConversation vinculada a este Deal (a través
     * de su customer_id) y devuelve la URL del Embudo de Venta con
     * ?pipeline_id=&open_conversation= para que whatsapp-funnel-board.js
     * abra el modal de chat ya existente sobre ella — nunca se duplica el
     * modal, solo se reutiliza vía este parámetro.
     */
    public function fromDeal(Deal $deal)
    {
        $deal->loadMissing('customer');

        $conversation = WhatsappConversation::where('deal_id', $deal->id)->first();

        if (!$conversation && $deal->customer_id) {
            $conversation = WhatsappConversation::where('customer_id', $deal->customer_id)
                ->whereNull('deal_id')
                ->orderByDesc('last_message_at')
                ->first();

            if ($conversation) {
                $conversation->update(['deal_id' => $deal->id]);
            }
        }

        if (!$conversation) {
            $phone = $deal->customer?->phone ?: $deal->contact_snapshot_phone;

            if (!$phone) {
                return response()->json([
                    'message' => 'Este negocio no tiene un teléfono de contacto registrado (ni en el cliente vinculado ni en el negocio).',
                ], 422);
            }

            $pipeline = Pipeline::query()->whatsapp()->where('is_default', true)->first()
                ?? Pipeline::query()->whatsapp()->first();

            if (!$pipeline) {
                return response()->json([
                    'message' => 'No hay ningún pipeline de tipo Embudo de Venta configurado todavía. Crea uno en Pipelines.',
                ], 422);
            }

            // API oficial o WhatsApp QR: la preferida del Embudo si puede enviar, si no cualquier activa.
            $account = $this->defaultAccount();

            if (!$account) {
                return response()->json([
                    'message' => 'No hay ninguna cuenta de WhatsApp activa configurada todavía.',
                ], 422);
            }

            // El contacto pudo haber escrito antes (p. ej. por QR) sin quedar ligado al cliente: se reusa ese chat.
            $conversation = $this->whatsappService->findConversationByPhone($account, $phone);
            if ($conversation) {
                $conversation->update(array_filter([
                    'deal_id' => $conversation->deal_id ? null : $deal->id,
                    'customer_id' => $conversation->customer_id ? null : $deal->customer_id,
                    'pipeline_id' => $conversation->pipeline_id ? null : $pipeline->id,
                    'pipeline_stage_id' => $conversation->pipeline_stage_id
                        ? null
                        : PipelineStage::where('pipeline_id', $conversation->pipeline_id ?: $pipeline->id)->orderBy('order')->value('id'),
                ]));
            }
        }

        if (!$conversation) {
            $stage = PipelineStage::where('pipeline_id', $pipeline->id)
                ->orderBy('order')
                ->first();

            $conversation = WhatsappConversation::create([
                'customer_id' => $deal->customer_id,
                'account_id' => $account->id,
                'pipeline_id' => $pipeline->id,
                'pipeline_stage_id' => $stage?->id,
                'deal_id' => $deal->id,
                'contact_phone' => $phone,
                'status' => 'open',
                'started_at' => now(),
                'unread_count' => 0,
            ]);
        }

        return response()->json([
            'success' => true,
            'conversation_id' => $conversation->id,
            'redirect' => route('admin.whatsapp-funnel.index', [
                'pipeline_id' => $conversation->pipeline_id,
                'open_conversation' => $conversation->id,
            ]),
        ]);
    }

    /**
     * "+ Nuevo chat": inicia una conversación saliente. En la API oficial WhatsApp no
     * permite abrir conversación con texto libre — siempre se envía una plantilla
     * aprobada vía WhatsappService::sendTemplateMessage(). En WhatsApp QR no hay
     * plantillas ni esa restricción: se manda `text` (o, por compatibilidad, lo que
     * llegue en template_name) como texto libre.
     */
    public function newChat(Request $request)
    {
        $data = $request->validate([
            'account_id' => 'required|exists:whatsapp_accounts,id',
            'contact_phone' => 'required|string|max:30',
            'name' => 'nullable|string|max:180',
            'company' => 'nullable|string|max:255',
            'pipeline_stage_id' => 'required|exists:pipeline_stages,id',
            'assigned_user_id' => 'nullable|exists:users,id',
            'template_name' => 'nullable|string|max:150',
            'text' => 'nullable|string|max:4000',
            'params' => 'nullable|array',
        ]);

        $account = WhatsappAccount::findOrFail($data['account_id']);
        $toStage = PipelineStage::findOrFail($data['pipeline_stage_id']);

        $qrText = null;
        if ($account->isQr()) {
            app(WhatsappBaileysService::class)->ensureReady($account);
            if ($reason = $this->cannotSendReason($account)) {
                return response()->json(['message' => $reason], 422);
            }
            $qrText = trim((string) ($data['text'] ?? '')) ?: trim((string) ($data['template_name'] ?? ''));
            if ($qrText === '') {
                return response()->json(['message' => 'Escribe el mensaje con el que se abre el chat.', 'errors' => ['text' => ['Escribe el mensaje con el que se abre el chat.']]], 422);
            }
        } elseif (blank($data['template_name'] ?? null)) {
            return response()->json(['message' => 'Elige una plantilla aprobada para abrir la conversación.', 'errors' => ['template_name' => ['Elige una plantilla aprobada para abrir la conversación.']]], 422);
        }

        $customer = Customer::where('phone', $data['contact_phone'])->first();

        $conversation = WhatsappConversation::create([
            'customer_id' => $customer?->id,
            'account_id' => $data['account_id'],
            'pipeline_id' => $toStage->pipeline_id,
            'pipeline_stage_id' => $toStage->id,
            'assigned_user_id' => $data['assigned_user_id'] ?? null,
            'contact_phone' => $data['contact_phone'],
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $service = $this->resolveService($account);

        if ($account->isQr()) {
            $message = $service->sendTextMessage($conversation, $qrText);

            if (!$message->external_message_id) {
                // El microservicio QR no aceptó el mensaje: no queda ni el mensaje ni el chat vacío.
                $message->delete();
                $conversation->delete();
                $detail = $service->lastError['message'] ?? null;

                return response()->json([
                    'message' => 'WhatsApp QR no aceptó el mensaje' . ($detail ? ': ' . $detail : '.') . ' Revisa que el número siga vinculado en Integraciones > WhatsApp QR.',
                ], 422);
            }
        } else {
            $service->sendTemplateMessage(
                $conversation,
                $data['template_name'],
                $data['params'] ?? []
            );
        }

        return response()->json([
            'success' => true,
            'conversation' => $conversation->fresh(['customer', 'assignedUser']),
        ]);
    }
}

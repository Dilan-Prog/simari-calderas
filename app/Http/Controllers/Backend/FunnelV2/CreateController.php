<?php

namespace App\Http\Controllers\Backend\FunnelV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use App\Services\LeadService;
use App\Services\WhatsappBaileysService;
use App\Services\WhatsappGateway;
use App\Support\LeadStages;
use App\Support\SapLeadsUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Embudo de Venta · Crear v2: pantalla «crear» de VentasCRM-sales-funnel.dc.html (ficha en modo crear con las
 * pestañas Conversación, Ficha del lead, Negocio, Cotizaciones e Historial). Contrato: contratos-audiencias-config-
 * embudo-sap.md (Round 2, CREA).
 *
 * Guardar hace lo mismo que «Nuevo chat» del tablero (WhatsappFunnelController::newChat): con una cuenta de WhatsApp
 * elegida abre la conversación en la etapa elegida y manda el primer mensaje (QR: texto; API: plantilla aprobada con
 * sus parámetros). Además deja el lead listo con los datos del diseño, con los servicios de siempre:
 *  - LeadService::capture (no duplica si ya hay un lead abierto con ese teléfono o correo), empresa y responsable
 *    (LeadService::assign, que también asigna la conversación);
 *  - LeadStages::move a la etapa elegida (mueve también la conversación y el estado interno del lead);
 *  - Producto de interés + Valor → negocio ligado al lead (DealService::create, como «Crear negocio» del tablero);
 *  - Próxima actividad + Fecha y hora → tarea del lead (Tareas).
 * Sin cuenta («Sin chat · solo lead») crea solo el lead en la etapa, como los leads de correo o manuales del tablero.
 */
class CreateController extends Controller
{
    public function __construct(private WhatsappGateway $gateway) {}

    public function create(Request $request)
    {
        $stages = $this->stageOptions();
        $pipelineId = (int) $request->query('pipeline_id');
        $stageId = (int) $request->query('stage');
        if (! $stages->firstWhere('id', $stageId)) {
            $pick = $pipelineId ? $stages->where('pipelineId', $pipelineId) : collect();
            if ($pick->isEmpty()) {
                $default = LeadStages::defaultPipeline();
                $pick = $stages->where('pipelineId', $default?->id);
            }
            $first = $pick->first(fn ($s) => ! $s['won'] && ! $s['lost']) ?? $pick->first() ?? $stages->first();
            $stageId = $first['id'] ?? 0;
        }

        $accounts = $this->accounts();
        $accountId = (int) $request->query('account');
        if (! $accounts->firstWhere('id', $accountId)) {
            $accountId = (int) ($accounts->firstWhere('preferred', true)['id'] ?? ($accounts->first()['id'] ?? 0));
        }

        $users = User::orderBy('first_name')->get();
        $agentId = (int) $request->query('agent');
        if (! $users->firstWhere('id', $agentId)) {
            $agentId = 0;
        }

        $stage = $stages->firstWhere('id', $stageId);
        $boardUrl = route('admin.funnel-v2.index', $stage ? ['pipeline_id' => $stage['pipelineId']] : []);

        return view('admin.funnel-v2.create.index', [
            'stages' => $stages->values()->all(),
            'multiPipeline' => $stages->pluck('pipelineId')->unique()->count() > 1,
            'accounts' => $accounts->values()->all(),
            'templates' => $this->templates($accounts),
            'agents' => $users->map(fn (User $u) => ['id' => $u->id, 'name' => $this->userName($u)])->values()->all(),
            'values' => [
                'name' => '', 'company' => '', 'phone' => '', 'email' => '', 'product' => '',
                'stage' => $stageId ? (string) $stageId : '', 'value' => '', 'agent' => $agentId ? (string) $agentId : '',
                'acct' => $accountId ? (string) $accountId : '', 'next' => '', 'nextDate' => '', 'msg' => '', 'template' => '',
            ],
            'boardUrl' => $boardUrl,
            'canQuote' => (bool) $request->user()?->hasPermission('quotes', 'create'),
            'hasDealPipeline' => (bool) Pipeline::defaultForDeals(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $stage = PipelineStage::with('pipeline')->findOrFail($data['stage']);
        $account = ! empty($data['acct']) ? WhatsappAccount::active()->find($data['acct']) : null;
        $agentId = ! empty($data['agent']) ? (int) $data['agent'] : null;
        $phone = trim($data['phone']);

        // 1) Conversación + primer mensaje: mismo flujo que WhatsappFunnelController::newChat.
        $conversation = null;
        if ($account) {
            $qr = $account->isQr();
            if ($qr) {
                app(WhatsappBaileysService::class)->ensureReady($account);
                if ($reason = $this->cannotSendReason($account->fresh())) {
                    return response()->json(['message' => $reason, 'errors' => ['acct' => [$reason]]], 422);
                }
            }

            $conversation = WhatsappConversation::create([
                'customer_id' => Customer::where('phone', $phone)->value('id'),
                'account_id' => $account->id,
                'pipeline_id' => $stage->pipeline_id,
                'pipeline_stage_id' => $stage->id,
                'assigned_user_id' => $agentId,
                'contact_phone' => $phone,
                'status' => 'open',
                'started_at' => now(),
                'unread_count' => 0,
            ]);

            $service = $this->gateway->for($account);
            if ($qr) {
                $message = $service->sendTextMessage($conversation, trim($data['msg']));
                if (! $message->external_message_id) {
                    // El microservicio QR no aceptó el mensaje: no queda ni el mensaje ni el chat vacío.
                    $message->delete();
                    $conversation->delete();
                    $detail = $service->lastError['message'] ?? null;

                    return response()->json([
                        'message' => 'WhatsApp QR no aceptó el mensaje' . ($detail ? ': ' . $detail : '.') . ' Revisa que el número siga vinculado en Integraciones > WhatsApp QR.',
                    ], 422);
                }
            } else {
                $service->sendTemplateMessage($conversation, $data['template'], array_values($data['params'] ?? []));
            }
        }

        // 2) Lead, etapa, negocio y próxima actividad.
        $warnings = [];
        $result = DB::transaction(function () use ($data, $stage, $conversation, $agentId, $phone, $request, &$warnings) {
            $leads = app(LeadService::class);
            $maxBefore = (int) Lead::max('id');
            $lead = $leads->capture([
                'name' => trim($data['name']),
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'source' => $conversation ? 'whatsapp' : 'manual',
                'customer_id' => $conversation?->customer_id,
                'whatsapp_conversation_id' => $conversation?->id,
                'skip_arrival_task' => true,
            ]);
            $merged = $lead->id <= $maxBefore;

            $company = trim((string) ($data['company'] ?? ''));
            if ($company !== '' && ! $lead->contact_company) {
                $lead->contact_company = $company;
                $lead->save();
            }
            if ($agentId !== null) {
                $leads->assign($lead, $agentId);
            }
            LeadStages::move($lead->fresh(), $stage);
            $lead = $lead->fresh();

            $product = trim((string) ($data['product'] ?? ''));
            $value = $this->number($data['value'] ?? null);
            $deal = null;
            if ($product !== '' || $value !== null) {
                $deal = $lead->deal_id ? $lead->deal()->first() : null;
                if ($deal && ! $merged) {
                    // Negocio automático recién creado por capture() (crm.lead_auto_deal): toma producto y valor.
                    $deal->update(array_filter(['name' => $product ?: null, 'amount' => $value], fn ($v) => $v !== null));
                } elseif ($deal) {
                    $warnings[] = 'El lead ya tenía el negocio ' . ($deal->folio ?: '#' . $deal->id) . ': no se cambió su producto ni su valor.';
                } elseif ($pipeline = Pipeline::defaultForDeals()) {
                    $deal = app(DealService::class)->create([
                        'pipeline_id' => $pipeline->id,
                        'name' => $product !== '' ? $product : 'Lead: ' . $lead->display_name,
                        'amount' => $value ?? 0,
                        'currency' => 'MXN',
                        'owner_id' => $lead->assigned_to ?? $request->user()?->id,
                        'customer_id' => $lead->customer_id,
                        'lead_id' => $lead->id,
                        'company_snapshot' => $lead->contact_company,
                        'contact_snapshot_name' => $lead->contact_name,
                        'contact_snapshot_email' => $lead->contact_email,
                        'contact_snapshot_phone' => $lead->phone_normalized ?: $lead->contact_phone,
                        'source' => $lead->source,
                        'status' => 'open',
                    ]);
                    $lead->update(['deal_id' => $deal->id]);
                    if ($conversation) {
                        WhatsappConversation::whereKey($conversation->id)->whereNull('deal_id')->update(['deal_id' => $deal->id]);
                    }
                } else {
                    $warnings[] = 'No hay un embudo de Negocios con etapas: no se guardó el producto ni el valor.';
                }
            }

            $task = null;
            $next = trim((string) ($data['next'] ?? ''));
            if ($next !== '') {
                $task = Task::create([
                    'taskable_type' => Lead::class,
                    'taskable_id' => $lead->id,
                    'assigned_to' => $lead->assigned_to ?? $request->user()?->id,
                    'title' => mb_substr($next, 0, 255),
                    'due_at' => Carbon::parse($data['nextDate']),
                    'type' => $conversation ? 'whatsapp' : null,
                    'priority' => 'media',
                    'status' => 'open',
                ]);
            }

            return compact('lead', 'merged', 'deal', 'task');
        });

        /** @var Lead $lead */
        $lead = $result['lead'];
        $name = $lead->display_name;
        $message = ($conversation ? 'Conversación creada' : 'Lead creado') . ': «' . $name . '» en ' . $stage->name
            . ($conversation ? ' por ' . $account->name : '');
        if ($result['merged']) {
            $message .= ' · ya existía un lead abierto con ese teléfono o correo: se usó ese (no se duplicó)';
        }

        return response()->json([
            'ok' => true,
            'id' => $lead->id,
            'conversation_id' => $conversation?->id,
            'deal_id' => $result['deal']?->id,
            'task_id' => $result['task']?->id,
            'merged' => $result['merged'],
            'name' => $name,
            'message' => $message,
            'warnings' => $warnings,
            'lead_url' => $this->leadUrl($lead),
            'board_url' => route('admin.funnel-v2.index', ['pipeline_id' => $stage->pipeline_id]),
        ]);
    }

    // ── Validación (mensajes del diseño, M.validate) ─────────────────────────

    private function validated(Request $request): array
    {
        $msg = [
            'name.required' => 'El nombre del contacto es obligatorio.',
            'stage.required' => 'Etapa es obligatorio.',
            'stage.exists' => 'Esa etapa no existe.',
            'email.email' => 'El correo del lead no es válido.',
            'acct.exists' => 'Esa cuenta de WhatsApp no existe.',
            'agent.exists' => 'Ese agente no existe.',
        ];
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'company' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'product' => 'nullable|string|max:255',
            'stage' => 'required|integer|exists:pipeline_stages,id',
            'value' => 'nullable',
            'agent' => 'nullable|integer|exists:users,id',
            'acct' => 'nullable|integer|exists:whatsapp_accounts,id',
            'next' => 'nullable|string|max:255',
            'nextDate' => 'nullable|string|max:40',
            'msg' => 'nullable|string|max:4000',
            'template' => 'nullable|string|max:150',
            'params' => 'nullable|array',
            'params.*' => 'nullable|string|max:500',
        ], $msg);

        $errors = [];
        if (strlen(preg_replace('/\D+/', '', (string) ($data['phone'] ?? ''))) < 10) {
            $errors['phone'] = 'El número de WhatsApp debe tener al menos 10 dígitos.';
        }
        $v = $data['value'] ?? null;
        if ($v !== null && $v !== '' && $this->number($v) === null) {
            $errors['value'] = 'El valor debe ser un número en MXN.';
        }
        if (trim((string) ($data['next'] ?? '')) !== '') {
            if (trim((string) ($data['nextDate'] ?? '')) === '') {
                $errors['nextDate'] = 'La próxima actividad necesita fecha y hora.';
            } else {
                try {
                    Carbon::parse($data['nextDate']);
                } catch (\Throwable $e) {
                    $errors['nextDate'] = 'La fecha y hora no es válida.';
                }
            }
        }
        $stage = PipelineStage::with('pipeline')->find($data['stage']);
        if (! $stage || $stage->pipeline?->channel !== Pipeline::CHANNEL_WHATSAPP) {
            $errors['stage'] = 'Esa etapa no pertenece al Embudo de Venta.';
        }
        if (! empty($data['acct'])) {
            $account = WhatsappAccount::find($data['acct']);
            if (! $account || ! $account->is_active) {
                $errors['acct'] = 'Esa cuenta de WhatsApp está desactivada.';
            } elseif ($account->isQr()) {
                if (trim((string) ($data['msg'] ?? '')) === '') {
                    $errors['msg'] = 'Escribe el primer mensaje: WhatsApp QR no usa plantillas.';
                }
            } elseif (trim((string) ($data['template'] ?? '')) === '') {
                $errors['template'] = 'Elige una plantilla aprobada para abrir la conversación.';
            } else {
                $tpl = collect($this->templates(collect([['id' => $account->id, 'isQr' => false]])))->firstWhere('name', $data['template']);
                $miss = $tpl ? collect($tpl['params'])->filter(fn ($p, $i) => trim((string) (($data['params'] ?? [])[$i] ?? '')) === '')->values()->all() : [];
                if ($miss) {
                    $errors['params'] = 'Completa los parámetros de la plantilla: ' . implode(', ', $miss) . '.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    private function number($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace([',', '$', ' '], '', (string) $v);

        return is_numeric($s) && (float) $s >= 0 ? (float) $s : null;
    }

    // ── Datos de las listas (selects F4) ─────────────────────────────────────

    /** Etapas de los embudos de WhatsApp (Embudo de Venta), en orden: [id, name, prob, pipelineId, pipeline, won, lost]. */
    private function stageOptions(): Collection
    {
        $pipelines = Pipeline::query()->whatsapp()->orderByDesc('is_default')->orderBy('name')->get();
        $out = collect();
        foreach ($pipelines as $p) {
            foreach (PipelineStage::where('pipeline_id', $p->id)->orderBy('order')->get() as $s) {
                $out->push([
                    'id' => $s->id, 'name' => $s->name, 'prob' => (int) ($s->probability ?? 0),
                    'pipelineId' => $p->id, 'pipeline' => $p->name, 'won' => (bool) $s->is_won, 'lost' => (bool) $s->is_lost,
                ]);
            }
        }

        return $out;
    }

    /** Cuentas activas (la preferida del Embudo primero), igual que el diálogo «Nuevo chat» del tablero. */
    private function accounts(): Collection
    {
        $accounts = WhatsappAccount::active()->orderBy('name')->get();
        $preferred = WhatsappAccount::funnelDefault();
        if ($preferred) {
            $accounts = $accounts->sortBy(fn ($a) => $a->id === $preferred->id ? 0 : 1)->values();
        }

        return $accounts->map(fn (WhatsappAccount $a) => [
            'id' => $a->id,
            'name' => $a->name,
            'phone' => $a->phone_number,
            'isQr' => $a->isQr(),
            'label' => $a->connectionLabel(),
            'canSend' => $a->canSend(),
            'preferred' => $preferred && $preferred->id === $a->id,
        ])->values();
    }

    /** Plantillas aprobadas: de la primera cuenta de la API oficial (igual que el tablero y el clásico). */
    private function templates(Collection $accounts): array
    {
        $first = $accounts->first(fn ($a) => empty($a['isQr']));
        $account = $first ? WhatsappAccount::find($first['id']) : null;
        $templates = $account
            ? $this->gateway->for($account)->approvedTemplates($account)
            : config('whatsapp.approved_templates', []);

        return array_values(array_map(fn ($t) => [
            'name' => (string) ($t['name'] ?? ''),
            'label' => (string) ($t['label'] ?? ($t['name'] ?? '')),
            'params' => array_values((array) ($t['params'] ?? [])),
            'body' => isset($t['body']) && is_string($t['body']) ? $t['body'] : null,
        ], (array) $templates));
    }

    private function userName(User $u): string
    {
        $n = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));

        return $n !== '' ? $n : (string) ($u->name ?? $u->email);
    }

    private function cannotSendReason(WhatsappAccount $account): ?string
    {
        if ($account->canSend()) {
            return null;
        }
        if (! $account->is_active) {
            return "La cuenta de WhatsApp «{$account->name}» está desactivada.";
        }

        return "La sesión de WhatsApp QR «{$account->name}» está desconectada. Vincula el número en Integraciones > WhatsApp QR.";
    }

    /** Ficha del lead: la v2 si la Bandeja de leads v2 está encendida para el usuario; si no, la clásica. */
    private function leadUrl(Lead $lead): string
    {
        if (Route::has('admin.leads-v2.show') && SapLeadsUi::enabled()) {
            return route('admin.leads-v2.show', $lead->id);
        }

        return route('admin.leads-inbox.index', ['lead' => $lead->id]);
    }
}

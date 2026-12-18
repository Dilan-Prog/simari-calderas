<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\DealCustomerRegistrar;
use App\Services\DealService;
use App\Support\DealsV2\DealRow;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ficha de negocio estilo SAP (Negocios v2): Ver /admin/negocios-v2/{deal}, Crear /crear, Editar /{deal}/editar.
 * Porte literal de VentasCRM-deals.dc.html (pantallas crear / editar). Guarda con DealService y los mismos
 * nombres de campo que el DealController clásico (la app móvil y la vista clásica no cambian):
 *  - cambiar la Etapa → DealService::moveStage (historial); cambiar Estado o Pipeline → DealService::update
 *    (también pasa por moveStage). Perdido exige motivo del catálogo config('deals.lost_reasons').
 *  - control optimista: expected_updated_at más viejo que deals.updated_at → 409.
 * Responde JSON {message, errors?} a fetch().
 */
class FichaController extends Controller
{
    public const TABS = [
        'detalle' => 'Detalle',
        'cliente' => 'Cliente y contacto',
        'cotizaciones' => 'Cotizaciones',
        'contactos' => 'Contactos',
        'tareas' => 'Tareas',
        'actividad' => 'Actividad',
    ];

    public function __construct(private DealService $deals)
    {
    }

    /** Fecha corta de la ficha: DD/MM/AAAA de la capa SAP (App\Support\SapDate), «—» si no hay. */
    public static function shortDate($d): string
    {
        return SapDate::d($d, '—');
    }

    // ------------------------------------------------------------------ pantallas

    public function create(Request $request)
    {
        $deal = new Deal(['currency' => 'MXN', 'status' => 'open', 'amount' => 0]);

        $pipeline = $request->filled('pipeline_id') ? Pipeline::query()->deals()->find((int) $request->query('pipeline_id')) : null;
        $pipeline = $pipeline ?: Pipeline::defaultForDeals();
        if ($pipeline) {
            $deal->pipeline_id = $pipeline->id;
            $stage = $request->filled('stage_id') ? PipelineStage::where('pipeline_id', $pipeline->id)->find((int) $request->query('stage_id')) : null;
            $stage = $stage ?: PipelineStage::where('pipeline_id', $pipeline->id)->where('is_won', false)->where('is_lost', false)->orderBy('order')->first();
            $deal->pipeline_stage_id = $stage?->id;
            if ($stage && ($stage->is_won || $stage->is_lost)) {
                $deal->status = $stage->is_won ? 'won' : 'lost';
            }
        }

        if ($request->filled('lead_id') && ($lead = Lead::find((int) $request->query('lead_id')))) {
            $deal->lead_id = $lead->id;
            $deal->customer_id = $lead->customer_id;
            $deal->company_snapshot = $lead->contact_company;
            $deal->contact_snapshot_name = $lead->contact_name;
            $deal->contact_snapshot_email = $lead->contact_email;
            $deal->contact_snapshot_phone = $lead->contact_phone;
            $deal->source = Lead::SOURCES[$lead->source] ?? $lead->source;
        }
        if ($request->filled('customer_id') && Customer::whereKey((int) $request->query('customer_id'))->exists()) {
            $deal->customer_id = (int) $request->query('customer_id');
        }
        $deal->owner_id = $request->user()->id;

        // «Copiar» (Ctrl+D) de la ficha: el diseño (M.copy) deja «<nombre> (copia)», Estado Abierto, la primera
        // etapa abierta y sin motivo de pérdida; lo demás se copia. No hereda el lead (el lead apunta al original).
        $copyOf = null;
        if ($request->filled('copiar') && ($src = Deal::find((int) $request->query('copiar')))) {
            $copyOf = $src;
            $deal = new Deal($src->only([
                'pipeline_id', 'amount', 'currency', 'expected_close_date', 'owner_id', 'customer_id', 'contact_id',
                'company_snapshot', 'contact_snapshot_name', 'contact_snapshot_email', 'contact_snapshot_phone', 'source', 'notes',
            ]));
            $deal->name = $src->name . ' (copia)';
            $deal->status = 'open';
            $deal->lost_reason = null;
            $deal->pipeline_stage_id = $src->pipeline_id
                ? PipelineStage::where('pipeline_id', $src->pipeline_id)->where('is_won', false)->where('is_lost', false)->orderBy('order')->value('id')
                : null;
        }

        return view('admin.deals-v2.ficha.show', $this->viewData($deal, 'crear', $request) + ['copyOf' => $copyOf]);
    }

    public function show(Request $request, Deal $deal)
    {
        return view('admin.deals-v2.ficha.show', $this->viewData($deal, 'ver', $request));
    }

    public function edit(Request $request, Deal $deal)
    {
        return view('admin.deals-v2.ficha.show', $this->viewData($deal, 'editar', $request));
    }

    // ------------------------------------------------------------------ guardar

    public function store(Request $request): JsonResponse
    {
        [$data, $ctx] = $this->validated($request, null);

        $registered = $this->registerCustomer($request, $data);

        $eff = $ctx['status'];
        $stage = $ctx['stage'];
        if ($eff !== 'open' && (! $stage || ValueHelpController::stageKind($stage) !== $eff)) {
            $stage = $this->deals->stageForStatus((int) $data['pipeline_id'], $eff) ?? $stage;
        }
        $data['pipeline_stage_id'] = $stage?->id;
        $data['status'] = $eff;
        $data['closed_at'] = $eff !== 'open' ? now() : null;

        $deal = DB::transaction(function () use ($data, $registered) {
            $deal = $this->deals->create($data);
            if ($registered) {
                app(DealCustomerRegistrar::class)->linkLeadOf($deal, $registered['customer']);
            }

            return $deal;
        });

        return response()->json($this->payload($deal, 'Negocio creado: «' . $deal->name . '» · ' . now()->format('H:i') . $this->registeredNote($registered), $registered), 201);
    }

    public function update(Request $request, Deal $deal): JsonResponse
    {
        if ($conflict = $this->staleConflict($deal, $request)) {
            return $conflict;
        }

        [$data, $ctx] = $this->validated($request, $deal);
        $registered = $this->registerCustomer($request, $data);
        $user = $request->user() instanceof User ? $request->user() : null;

        try {
            DB::transaction(function () use ($deal, $data, $ctx, $user, $registered) {
                if ($ctx['stageChanged']) {
                    // La Etapa manda: moveStage deja Pipeline y Estado coherentes y registra el historial.
                    unset($data['pipeline_id'], $data['status']);
                    $deal->fill($data);
                    $this->deals->moveStage($deal, $ctx['stage'], $user);
                } else {
                    $data['status'] = $ctx['status'];
                    $this->deals->update($deal, $data, $user);
                }
                if ($registered) {
                    app(DealCustomerRegistrar::class)->linkLeadOf($deal, $registered['customer']);
                }
            });
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first() ?: 'No se guardó.', 'errors' => $e->errors()], 422);
        }

        return response()->json($this->payload($deal->fresh(), 'Negocio guardado · ' . now()->format('H:i') . $this->registeredNote($registered), $registered));
    }

    /**
     * Valida con los mensajes del diseño y resuelve la etapa y el estado efectivos.
     *
     * @return array{0: array, 1: array{stage: ?PipelineStage, stageChanged: bool, status: string}}
     */
    private function validated(Request $request, ?Deal $deal): array
    {
        $input = $request->all();
        $amount = $input['amount'] ?? null;
        if (is_string($amount)) {
            $amount = trim(str_replace(['$', ',', ' '], '', $amount));
        }
        $input['amount'] = ($amount === '' || $amount === null) ? null : $amount;
        foreach (['pipeline_stage_id', 'customer_id', 'contact_id', 'owner_id', 'lead_id', 'expected_close_date', 'status', 'lost_reason'] as $k) {
            if (array_key_exists($k, $input) && $input[$k] === '') {
                $input[$k] = null;
            }
        }

        $reasons = config('deals.lost_reasons', []);
        if ($deal && $deal->lost_reason && ! in_array($deal->lost_reason, $reasons, true)) {
            $reasons[] = $deal->lost_reason; // un motivo antiguo (texto libre) se puede conservar al editar
        }

        $v = Validator::make($input, [
            'pipeline_id' => ['required', Rule::exists('pipelines', 'id')->where('channel', Pipeline::CHANNEL_DEALS)],
            'pipeline_stage_id' => 'nullable|exists:pipeline_stages,id',
            'name' => 'required|string|max:255',
            'amount' => 'nullable|numeric|min:0|max:9999999999',
            'currency' => 'nullable|in:MXN,USD',
            'expected_close_date' => 'nullable|date',
            'owner_id' => 'nullable|exists:users,id',
            'customer_id' => 'nullable|exists:customers,id',
            'contact_id' => 'nullable|exists:customer_contacts,id',
            'lead_id' => 'nullable|exists:leads,id',
            'company_snapshot' => 'nullable|string|max:255',
            'contact_snapshot_name' => 'nullable|string|max:180',
            'contact_snapshot_email' => 'nullable|email|max:255',
            'contact_snapshot_phone' => 'nullable|string|max:30',
            'source' => 'nullable|string|max:100',
            'status' => 'nullable|in:open,won,lost',
            'lost_reason' => ['nullable', 'string', Rule::in($reasons)],
            'notes' => 'nullable|string',
            'register_customer' => 'nullable|boolean',
        ], [
            'name.required' => 'El nombre del negocio es obligatorio.',
            'pipeline_id.required' => 'Selecciona un pipeline.',
            'pipeline_id.exists' => 'Selecciona un pipeline.',
            'amount.numeric' => 'El monto no puede ser negativo ni llevar letras.',
            'amount.min' => 'El monto no puede ser negativo ni llevar letras.',
            'amount.max' => 'El monto es demasiado grande.',
            'contact_snapshot_email.email' => 'El email de contacto no es válido.',
            'lost_reason.in' => 'Elige un motivo de pérdida de la lista.',
            'currency.in' => 'Elige MXN o USD.',
            'expected_close_date.date' => 'La fecha estimada de cierre no es válida.',
        ]);

        $ctx = ['stage' => null, 'stageChanged' => false, 'status' => 'open'];
        $v->after(function ($v) use ($input, $deal, &$ctx) {
            $errors = $v->errors();
            $pipelineId = (int) ($input['pipeline_id'] ?? 0);

            if (empty($input['customer_id']) && trim((string) ($input['contact_snapshot_name'] ?? '')) === '' && trim((string) ($input['company_snapshot'] ?? '')) === '') {
                $errors->add('contact_snapshot_name', 'Sin cliente registrado: captura al menos el nombre de contacto o la empresa.');
            }

            $stage = ! empty($input['pipeline_stage_id']) ? PipelineStage::find((int) $input['pipeline_stage_id']) : null;
            if ($stage && $pipelineId && (int) $stage->pipeline_id !== $pipelineId) {
                $errors->add('pipeline_stage_id', 'La etapa no pertenece al pipeline elegido.');
                $stage = null;
            }

            if (! empty($input['contact_id'])) {
                $contact = CustomerContact::find((int) $input['contact_id']);
                if ($contact && (int) $contact->customer_id !== (int) ($input['customer_id'] ?? 0)) {
                    $errors->add('contact_id', 'El contacto no es del cliente elegido.');
                }
            }

            $stageChanged = $stage && (! $deal || (int) $stage->id !== (int) $deal->pipeline_stage_id);
            $status = $input['status'] ?? null;
            if ($deal) {
                $eff = $stageChanged ? ValueHelpController::stageKind($stage) : ($status ?: ($deal->status ?: 'open'));
            } else {
                $kind = $stage ? ValueHelpController::stageKind($stage) : 'open';
                $eff = $kind !== 'open' ? $kind : ($status ?: 'open');
            }
            if ($eff === 'lost' && trim((string) ($input['lost_reason'] ?? '')) === '') {
                $errors->add('lost_reason', 'Si el estado es Perdido, indica el motivo de pérdida.');
            }
            $ctx = ['stage' => $stage, 'stageChanged' => (bool) $stageChanged, 'status' => $eff];
        });

        if ($v->fails()) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'message' => $this->errorSummary($v->errors()->toArray()),
                'errors' => $v->errors()->toArray(),
            ], 422));
        }

        $data = $v->validated();
        $data['amount'] = $data['amount'] === null ? 0 : $data['amount']; // deals.amount es NOT NULL default 0
        $data['currency'] = $data['currency'] ?? 'MXN';
        unset($data['status']);

        // Contacto del cliente (customer_contacts): se guarda contact_id y se copian sus datos al negocio.
        if (empty($data['customer_id'])) {
            $data['contact_id'] = null;
        } elseif (! empty($data['contact_id']) && ($contact = CustomerContact::find($data['contact_id']))) {
            $data['contact_snapshot_name'] = $contact->name;
            $data['contact_snapshot_email'] = $contact->email;
            $data['contact_snapshot_phone'] = $contact->phone;
        }
        if (! $deal && array_key_exists('lead_id', $data) && $data['lead_id'] === null) {
            unset($data['lead_id']);
        }

        return [$data, $ctx];
    }

    /** «No se guardó: N errores…» como el banner del diseño (las pestañas las agrega el navegador). */
    private function errorSummary(array $errors): string
    {
        $n = count($errors);
        $first = collect($errors)->flatten()->first();

        return $n === 1 ? 'No se guardó: 1 error — ' . $first : 'No se guardó: ' . $n . ' errores. Guardar revisa todas las pestañas.';
    }

    /** «Registrar como cliente al guardar»: mismo criterio que el DealController clásico (no duplica). */
    private function registerCustomer(Request $request, array &$data): ?array
    {
        $registered = null;
        if ($request->boolean('register_customer') && DealCustomerRegistrar::canRegister($data)) {
            $registered = app(DealCustomerRegistrar::class)->fromContact($data);
            $data['customer_id'] = $registered['customer']->id;
        }
        unset($data['register_customer']);

        return $registered;
    }

    private function registeredNote(?array $registered): string
    {
        if (! $registered) {
            return '';
        }
        $name = trim($registered['customer']->first_name . ' ' . $registered['customer']->last_name);

        return $registered['created'] ? " · Se registró al cliente {$name}." : " · Se ligó al cliente existente {$name}.";
    }

    private function payload(Deal $deal, string $message, ?array $registered): array
    {
        $row = DealRow::make(DealRow::query()->findOrFail($deal->id));

        return [
            'message' => $message,
            'deal' => $row,
            'redirect' => route('admin.deals-v2.show', $deal->id),
            'updated_at' => $deal->fresh()->updated_at?->toIso8601String(),
            'registered' => $registered ? ['id' => $registered['customer']->id, 'created' => $registered['created']] : null,
        ];
    }

    /** Control optimista igual que Productos v2 (ProductController::staleEditConflict). */
    private function staleConflict(Deal $deal, Request $request): ?JsonResponse
    {
        if (! $request->filled('expected_updated_at') || ! $deal->updated_at) {
            return null;
        }
        try {
            $expected = Carbon::parse((string) $request->input('expected_updated_at'));
        } catch (\Throwable $e) {
            return null;
        }
        if ($deal->updated_at->getTimestamp() <= $expected->getTimestamp()) {
            return null;
        }

        $last = SystemLog::with('performedBy:id,first_name,last_name')
            ->where('entity_type', 'deal')->where('entity_id', $deal->id)->latest('id')->first();
        $who = $last?->performedBy ? trim($last->performedBy->first_name . ' ' . $last->performedBy->last_name) : null;

        return response()->json([
            'message' => 'Otro usuario guardó antes este negocio' . ($who ? " ({$who})" : '') . ' a las ' . $deal->updated_at->format('H:i')
                . ', después de que lo abriste. Recarga la ficha para ver sus cambios antes de guardar.',
            'updated_by' => $who,
            'updated_at' => $deal->updated_at->toIso8601String(),
        ], 409);
    }

    // ------------------------------------------------------------------ datos de la pantalla

    private function viewData(Deal $deal, string $mode, Request $request): array
    {
        $deal->loadMissing(['pipeline', 'stage', 'owner', 'customer', 'contact', 'lead']);
        $exists = $deal->exists;
        $stage = $deal->stage ?? ($deal->pipeline_stage_id ? PipelineStage::find($deal->pipeline_stage_id) : null);
        $pipeline = $deal->pipeline ?? ($deal->pipeline_id ? Pipeline::find($deal->pipeline_id) : null);
        $customer = $deal->customer ?? ($deal->customer_id ? Customer::find($deal->customer_id) : null);
        $prob = (int) ($stage?->probability ?? 0);
        $amount = (float) ($deal->amount ?? 0);

        $quotes = $exists ? $deal->quotes()->orderByDesc('quotes.created_at')->get(['quotes.id', 'quote_number', 'quotes.status', 'total', 'quotes.currency', 'quotes.created_at']) : collect();
        $tasks = $exists ? $deal->tasks()->with('assignee:id,first_name,last_name')
            ->orderByRaw("status = 'closed'")->orderByRaw('due_at is null')->orderBy('due_at')->get() : collect();
        $openTasks = $tasks->where('status', '!=', 'closed')->count();

        $u = $request->user();
        $can = fn ($a) => $u && $u->hasPermission('deals', $a);

        return [
            'deal' => $deal,
            'mode' => $mode,
            'tabs' => self::TABS,
            'pipelineName' => $pipeline?->name,
            'stage' => $stage,
            'stageLabel' => $stage ? ValueHelpController::stageLabel($stage) : null,
            'prob' => $prob,
            'customer' => $customer,
            'customerLabel' => $customer ? ValueHelpController::customerRow($customer)['label'] : null,
            'contact' => $deal->contact,
            'ownerName' => $deal->owner ? trim($deal->owner->first_name . ' ' . $deal->owner->last_name) : ($deal->owner_id ? optional(User::find($deal->owner_id), fn ($o) => trim($o->first_name . ' ' . $o->last_name)) : null),
            'amount' => $amount,
            'amountInput' => $amount > 0 ? rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') : '',
            'weighted' => $deal->status === 'won' ? $amount : ($deal->status === 'lost' ? 0 : round($amount * $prob / 100)),
            'closeLabel' => $deal->expected_close_date ? self::shortDate($deal->expected_close_date) : '—',
            'quotes' => $quotes,
            'quoteRows' => $this->quoteRows($quotes),
            'contactRows' => $exists ? $this->contactRows($deal, $customer) : [],
            'taskRows' => $tasks->map(fn ($t) => TaskController::row($t))->values()->all(),
            'openTasks' => $openTasks,
            'activity' => $exists ? $this->activity($deal) : [],
            'lostReasons' => config('deals.lost_reasons', []),
            'canCreate' => $can('create'),
            'canEdit' => $can('edit'),
            'canDelete' => $can('delete'),
            'canQuote' => $u && $u->hasPermission('quotes', 'create'),
        ];
    }

    private function quoteRows(Collection $quotes): array
    {
        $tone = ['draft' => 'neu', 'sent' => 'info', 'accepted' => 'ok', 'rejected' => 'bad', 'expired' => 'warn'];

        return $quotes->map(fn ($q) => [
            'url' => \Illuminate\Support\Facades\Route::has('admin.quotes.show') ? route('admin.quotes.show', $q->id) : null,
            'cells' => [
                ['v' => (string) $q->quote_number, 'mono' => true],
                ['v' => self::shortDate($q->created_at), 'sort' => $q->created_at?->toDateString()],
                ['v' => Quote::statusLabel((string) $q->status), 'chip' => $tone[$q->status] ?? 'neu'],
                ['v' => '$' . number_format((float) $q->total, 2), 'n' => (float) $q->total],
            ],
        ])->values()->all();
    }

    /** «Contactos asociados»: deal_contacts (otros clientes ligados) + personas de contacto del cliente. */
    private function contactRows(Deal $deal, ?Customer $customer): array
    {
        $rows = [];
        foreach ($deal->contacts()->get() as $c) {
            $rows[] = ['cells' => [
                ['v' => trim($c->first_name . ' ' . $c->last_name) . ($c->company ? ' · ' . $c->company : ''), 'bold' => true],
                (string) ($c->pivot->role ?? ''), (string) $c->email, (string) $c->phone,
            ]];
        }
        if ($customer) {
            foreach (CustomerContact::where('customer_id', $customer->id)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('name')->get() as $c) {
                $rows[] = ['cells' => [
                    ['v' => $c->name . ((int) $deal->contact_id === (int) $c->id ? ' · contacto del negocio' : ''), 'bold' => true],
                    (string) $c->position, (string) $c->email, (string) $c->phone,
                ]];
            }
        }

        return $rows;
    }

    private const FIELD_LABELS = [
        'name' => 'Nombre', 'amount' => 'Monto', 'currency' => 'Moneda', 'expected_close_date' => 'Fecha estimada de cierre',
        'owner_id' => 'Responsable', 'customer_id' => 'Cliente', 'contact_id' => 'Contacto', 'company_snapshot' => 'Empresa',
        'contact_snapshot_name' => 'Nombre de contacto', 'contact_snapshot_email' => 'Email de contacto',
        'contact_snapshot_phone' => 'Teléfono de contacto', 'source' => 'Origen', 'lost_reason' => 'Motivo de pérdida',
        'notes' => 'Notas internas', 'lead_id' => 'Lead',
    ];

    /** «Movimientos de etapa y actividad»: deal_stage_history + system_logs (entity_type 'deal'), lo más nuevo arriba. */
    private function activity(Deal $deal): array
    {
        $who = fn ($u) => $u ? trim($u->first_name . ' ' . mb_substr((string) $u->last_name, 0, 1) . '.') : 'Sistema';
        $items = [];

        foreach ($deal->stageHistory()->with(['fromStage:id,name', 'toStage:id,name', 'movedByUser:id,first_name,last_name'])->get() as $h) {
            $items[] = [
                'at' => $h->moved_at,
                'what' => $h->from_stage_id
                    ? 'Movió de «' . ($h->fromStage->name ?? 'etapa eliminada') . '» a «' . ($h->toStage->name ?? 'etapa eliminada') . '»'
                    : 'Creó el negocio en «' . ($h->toStage->name ?? '—') . '»' . ($deal->lead_id ? ' desde la Bandeja de leads' : ''),
                'who' => $who($h->movedByUser),
            ];
        }

        $logs = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', 'deal')->where('entity_id', $deal->id)
            ->latest('id')->limit(200)->get();
        foreach ($logs as $log) {
            $what = null;
            if ($log->action === 'updated') {
                $fields = array_keys(array_intersect_key((array) $log->new_value, self::FIELD_LABELS));
                if ($fields) {
                    $what = 'Editó: ' . implode(', ', array_map(fn ($f) => self::FIELD_LABELS[$f], $fields));
                }
            } elseif ($log->action === 'deleted') {
                $what = 'Envió el negocio a la papelera';
            } elseif ($log->action === 'restored') {
                $what = 'Restauró el negocio';
            }
            if ($what) {
                $items[] = ['at' => $log->performed_at ?? $log->created_at, 'what' => $what, 'who' => $who($log->performedBy)];
            }
        }

        usort($items, fn ($a, $b) => Carbon::parse($b['at'])->getTimestamp() <=> Carbon::parse($a['at'])->getTimestamp());

        return array_map(fn ($i) => ['what' => $i['what'], 'who' => $i['who'], 'when' => SapDate::dt($i['at'], '—')], $items);
    }
}


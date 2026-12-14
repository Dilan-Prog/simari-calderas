<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskActions;
use App\Support\LeadStages;
use App\Support\SapDate;
use App\Support\TasksV2\TaskRow;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ficha de tarea estilo SAP (Tareas v2): Ver /admin/tareas-v2/{task} (también las eliminadas, en solo lectura),
 * Crear /crear y Editar /{task}/editar. Porte de TareaVer.dc.html (Ver: 6 indicadores y pestañas Resumen, Notas,
 * Relacionado, Registro) y de VentasCRM-tasks.dc.html (Crear / Editar: pestaña General con «Recordatorio y nota»).
 *
 * Guardar escribe task_events con el mismo texto que el TaskController clásico: estado, responsable, fecha límite,
 * prioridad y notas pasan por App\Services\Tasks\TaskActions; título, tipo, descripción y «Relacionado con» se
 * registran aquí igual que el clásico. Abrir la ficha marca leídas sus notificaciones y, la primera vez que la abre
 * su responsable, registra «Vista por su responsable (…)» como el show() clásico.
 * Responde JSON {message, errors?} a fetch(); redirige en formularios normales.
 */
class FichaController extends Controller
{
    public const VIEW_TABS = ['resumen' => 'Resumen', 'notas' => 'Notas', 'relacionado' => 'Relacionado', 'registro' => 'Registro'];

    public const FORM_TABS = ['general' => 'General', 'notas' => 'Notas', 'relacionado' => 'Relacionado', 'registro' => 'Registro'];


    /** Colores de pastilla [texto, fondo, punto]. */
    public const STATUS_PILL = [
        'open' => ['#1d4ed8', '#e8effd', '#2563eb'],
        'pending' => ['#a16207', '#fef3c7', '#f59e0b'],
        'in_progress' => ['#c2410c', '#fff4ec', '#f97316'],
        'in_review' => ['#1d4ed8', '#e8effd', '#2563eb'],
        'closed' => ['#15803d', '#e6f4ea', '#16a34a'],
    ];

    public const PRIORITY_PILL = [
        'alta' => ['#b91c1c', '#fde8e8', '#dc2626'],
        'media' => ['#a16207', '#fef3c7', '#f59e0b'],
        'baja' => ['#4b5563', '#f0f1f3', '#9ca3af'],
    ];

    private const TIME_RE = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private TaskActions $actions)
    {
    }

    // ------------------------------------------------------------------ formatos

    /** «12/12/2026 18:00» (formato único de la capa SAP: App\Support\SapDate). */
    public static function dateLabel($d): string
    {
        if (! $d) {
            return '—';
        }
        $d = $d instanceof Carbon ? $d : Carbon::parse($d);

        return SapDate::dt($d, '—');
    }

    /** Antes «12 dic · 18:00»; hoy «12/12/2026 18:00» como toda la capa SAP. */
    public static function shortLabel($d): string
    {
        if (! $d) {
            return '—';
        }
        $d = $d instanceof Carbon ? $d : Carbon::parse($d);

        return SapDate::dt($d, '—');
    }

    /** «12/12/2026». */
    public static function dayLabel($d): string
    {
        if (! $d) {
            return '—';
        }
        $d = $d instanceof Carbon ? $d : Carbon::parse($d);

        return SapDate::d($d, '—');
    }

    /** Lapso legible: «25 min», «16 h», «3 días». */
    public static function span(Carbon $a, Carbon $b): string
    {
        $min = (int) abs($a->diffInMinutes($b));
        if ($min < 60) {
            return max(1, $min) . ' min';
        }
        $h = intdiv($min, 60);
        if ($h < 48) {
            return $h . ' h';
        }
        $d = intdiv($h, 24);

        return $d . ($d === 1 ? ' día' : ' días');
    }

    // ------------------------------------------------------------------ pantallas

    public function create(Request $request)
    {
        $task = new Task(['status' => 'open', 'priority' => 'media', 'remind_via' => 'panel', 'assigned_to' => $request->user()?->id]);
        // Copiar (Ctrl+D en la vista general): mismos datos, título «… (copia)» y estado Abierto (M.copy del diseño).
        $copyFrom = ctype_digit((string) $request->query('copy', '')) ? Task::withTrashed()->find((int) $request->query('copy')) : null;
        if ($copyFrom) {
            $task->fill([
                'title' => $copyFrom->title . ' (copia)',
                'type' => $copyFrom->type,
                'priority' => $copyFrom->priority ?: 'media',
                'due_at' => $copyFrom->due_at,
                'assigned_to' => $copyFrom->assigned_to,
                'description' => $copyFrom->description,
                'related_reference' => $copyFrom->related_reference,
                'remind_offset' => $copyFrom->remind_offset,
                'remind_via' => $copyFrom->remind_via ?: 'panel',
            ]);
            if ($copyFrom->taskable_type && $copyFrom->taskable_id && TaskRow::relatedKey($copyFrom->taskable_type) !== 'carrito' && $copyFrom->taskable) {
                $task->taskable_type = $copyFrom->taskable_type;
                $task->taskable_id = $copyFrom->taskable_id;
                $task->setRelation('taskable', $copyFrom->taskable);
            }
        }
        if ($rel =ValueHelpController::resolveRelated((string) $request->query('related', ''))) {
            $task->taskable_type = TaskRow::RELATED[$rel[0]][0];
            $task->taskable_id = $rel[1]->getKey();
            $task->setRelation('taskable', $rel[1]);
        }

        return view('admin.tasks-v2.ficha.show', $this->viewData($task, 'crear', $request)
            + ['copyOf' => $copyFrom ? $copyFrom->folio . ' · ' . $copyFrom->title : null]);
    }

    public function show(Request $request, Task $task)
    {
        // Abrir la tarea marca como leídas sus notificaciones y, la primera vez que la ve su responsable, lo registra.
        $viewer = $request->user();
        AdminNotification::markSubjectRead($viewer?->id, 'task', $task->id);
        if (! $task->trashed() && $viewer && (int) $task->assigned_to === (int) $viewer->id && ! $task->events()->where('type', 'viewed')->exists()) {
            $task->logEvent('viewed', 'Vista por su responsable (' . $viewer->full_name . ')', $viewer->id);
        }

        return view('admin.tasks-v2.ficha.show', $this->viewData($task, 'ver', $request));
    }

    public function edit(Request $request, Task $task)
    {
        return view('admin.tasks-v2.ficha.show', $this->viewData($task, 'editar', $request));
    }

    // ------------------------------------------------------------------ guardar

    public function store(Request $request)
    {
        [$data, $rel] = $this->validated($request, null);
        $actor = $request->user() instanceof User ? $request->user() : null;

        $attrs = [
            'title' => trim($data['title']),
            'type' => $data['type'] ?? null,
            'priority' => $data['priority'] ?? 'media',
            'status' => $data['status'] ?? 'open',
            'due_at' => $data['_due'] ?? null,
            'assigned_to' => (int) $data['assigned_to'],
            'description' => $data['description'] ?? null,
            'related_reference' => $data['related_reference'] ?? null,
            'remind_offset' => $data['remind_offset'] ?? null,
            'remind_via' => $data['remind_via'] ?? 'panel',
        ];
        if ($rel) {
            $attrs['taskable_type'] = TaskRow::RELATED[$rel[0]][0];
            $attrs['taskable_id'] = $rel[1]->getKey();
        } elseif (($ref = trim((string) $attrs['related_reference'])) !== '' && ($quote = Quote::where('quote_number', $ref)->first())) {
            // Igual que el clásico: si la referencia es el folio de una cotización, queda ligada a ella.
            $attrs['taskable_type'] = Quote::class;
            $attrs['taskable_id'] = $quote->id;
        }
        if ($attrs['status'] === 'closed') {
            $attrs['closed_at'] = now();
        }

        $task = DB::transaction(function () use ($attrs, $data, $actor) {
            $task = Task::create($attrs);
            $task->logEvent('created', 'Tarea creada', $actor?->id);
            if (trim((string) ($data['note'] ?? '')) !== '') {
                $this->actions->addNote($task, $data['note'], $actor);
            }

            return $task;
        });

        $message = 'Tarea creada: «' . $task->title . '» · ' . $task->folio;
        if (! $request->expectsJson()) {
            return redirect()->route('admin.tasks-v2.show', $task)->with('success', $message);
        }

        return response()->json($this->payload($task, $message), 201);
    }

    public function update(Request $request, Task $task)
    {
        if ($conflict = $this->staleConflict($task, $request)) {
            return $conflict;
        }
        [$data, $rel] = $this->validated($request, $task);
        $actor = $request->user() instanceof User ? $request->user() : null;
        $uid = $actor?->id;
        $has = fn (string $k) => array_key_exists($k, $data);

        $before = $task->only(['title', 'description', 'related_reference', 'type', 'remind_offset', 'remind_via']);
        $beforeRel = $this->relatedText($task);
        $beforeRemind = $task->remind_offset;

        $changes = 0;
        DB::transaction(function () use ($task, $data, $rel, $actor, $uid, $has, $before, $beforeRel, $beforeRemind, &$changes) {
            $fill = [];
            foreach (['title', 'type', 'description', 'related_reference', 'remind_offset', 'remind_via'] as $f) {
                if ($has($f)) {
                    $v = $data[$f];
                    $fill[$f] = is_string($v) ? (trim($v) === '' ? null : ($f === 'description' ? $v : trim($v))) : $v;
                }
            }
            if (array_key_exists('remind_via', $fill) && ! $fill['remind_via']) {
                $fill['remind_via'] = 'panel';
            }
            $relChanged = false;
            if ($has('related')) {
                $newType = $rel ? TaskRow::RELATED[$rel[0]][0] : null;
                $newId = $rel ? $rel[1]->getKey() : null;
                if ($newType !== $task->taskable_type || (int) $newId !== (int) $task->taskable_id) {
                    $fill['taskable_type'] = $newType;
                    $fill['taskable_id'] = $newId;
                    $relChanged = true;
                }
            }
            $task->fill($fill);
            if ($task->isDirty()) {
                $task->save();
            }

            $dash = fn ($v) => ($v === null || $v === '') ? '—' : $v;
            $label = fn (array $map, $v) => $v ? ($map[$v] ?? $v) : null;
            $changed = fn (string $f) => array_key_exists($f, $fill) && ($before[$f] ?? null) != $task->{$f};
            $log = function (string $type, string $title) use ($task, $uid, &$changes) {
                $task->logEvent($type, $title, $uid);
                $changes++;
            };

            // Mismo orden y texto que TaskController::update clásico.
            if ($changed('title')) {
                $log('edited', 'Título cambiado: «' . $before['title'] . '» → «' . $task->title . '»');
            }
            if ($changed('related_reference')) {
                $log('edited', 'Relacionado con cambiado: «' . $dash($before['related_reference']) . '» → «' . $dash($task->related_reference) . '»');
            }
            if ($changed('type')) {
                $log('edited', 'Tipo cambiado: ' . $dash($label(Task::TYPES, $before['type'])) . ' → ' . $dash($label(Task::TYPES, $task->type)));
            }
            if ($has('priority') && $this->actions->setPriority($task, $data['priority'] ?: null, $actor)) {
                $changes++;
            }
            if (array_key_exists('_due', $data) && $this->actions->setDue($task, $data['_due'], $actor)) {
                $changes++;
            }
            if ($changed('description')) {
                $prev = trim((string) ($before['description'] ?? ''));
                $log('edited', $prev === '' ? 'Descripción editada' : 'Descripción editada (antes: «' . Str::limit($prev, 200) . '»)');
            }
            if ($has('status') && $data['status'] && $this->actions->setStatus($task, $data['status'], $actor)) {
                $changes++;
            }
            if ($has('assigned_to') && $this->actions->reassign($task, $data['assigned_to'] ? (int) $data['assigned_to'] : null, $actor)) {
                $changes++;
            }
            // Propias de v2 (el clásico no tiene registro ligado por F4 ni recordatorio).
            if ($relChanged) {
                $task->unsetRelation('taskable');
                $log('edited', 'Registro relacionado cambiado: «' . $beforeRel . '» → «' . $this->relatedText($task) . '»');
            }
            if ($changed('remind_offset')) {
                $r = fn ($v) => $v ? (Task::REMINDERS[$v][0] ?? $v) : 'Sin recordatorio';
                $log('edited', 'Recordatorio cambiado: ' . $r($beforeRemind) . ' → ' . $r($task->remind_offset));
            }
            if (trim((string) ($data['note'] ?? '')) !== '') {
                $this->actions->addNote($task, $data['note'], $actor);
                $changes++;
            }
        });

        $message = $changes ? 'Tarea guardada · ' . $task->folio . ' · ' . now()->format('H:i') : 'Sin cambios: ' . $task->folio . ' ya estaba así';
        if (! $request->expectsJson()) {
            return redirect()->route('admin.tasks-v2.show', $task)->with('success', $message);
        }

        return response()->json($this->payload($task, $message) + ['changes' => $changes]);
    }

    /** «Cliente · Hospital San Rafael» o «—». */
    private function relatedText(Task $task): string
    {
        if (! $task->taskable_type) {
            return '—';
        }
        $r = TaskRow::related($task);

        return trim(($r['kind'] ?? '') . ($r['label'] ? ' · ' . $r['label'] : ' #' . $task->taskable_id));
    }

    /**
     * Valida con los mensajes del diseño (cfg/tasks.js · validate). Devuelve [datos, [clave, modelo]|null];
     * datos['_due'] trae la fecha límite ya armada (fecha + hora 24 h) cuando la petición la manda.
     */
    private function validated(Request $request, ?Task $task): array
    {
        $creating = $task === null;
        $input = $request->all();
        foreach (['title', 'due_time', 'related', 'related_reference', 'note'] as $k) {
            if (isset($input[$k]) && is_string($input[$k])) {
                $input[$k] = trim($input[$k]);
                if ($input[$k] === '') {
                    $input[$k] = null;
                }
            }
        }

        $v = Validator::make($input, [
            'title' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(Task::TYPES))],
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'status' => ['nullable', Rule::in(array_keys(Task::STATUSES))],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'regex:' . self::TIME_RE],
            'assigned_to' => [$creating ? 'required' : 'sometimes', 'required', 'integer', Rule::exists('users', 'id')],
            'related' => ['nullable', 'string', 'max:40'],
            'related_reference' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'remind_offset' => ['nullable', Rule::in(array_keys(Task::REMINDERS))],
            'remind_via' => ['nullable', Rule::in(array_keys(Task::REMIND_VIA))],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'title.required' => 'El título de la tarea es obligatorio.',
            'title.max' => 'El título admite hasta 255 caracteres.',
            'assigned_to.required' => 'Elige un responsable (F4).',
            'assigned_to.integer' => 'Elige un responsable (F4).',
            'assigned_to.exists' => 'Elige un responsable (F4).',
            'due_time.regex' => 'La hora debe ir en formato 24 h, de 00:00 a 23:59.',
            'due_date.date_format' => 'La fecha de vencimiento no es válida.',
            'type.in' => 'Elige un tipo de la lista (F4).',
            'priority.in' => 'Elige una prioridad de la lista (F4).',
            'status.in' => 'Elige un estado de la lista (F4).',
            'remind_offset.in' => 'Elige un recordatorio de la lista.',
            'remind_via.in' => 'Elige «Notificación en el panel» o «Correo». WhatsApp no está disponible: solo se envía a clientes desde sus conversaciones.',
            'note.max' => 'La nota admite hasta 2000 caracteres.',
            'related_reference.max' => 'La referencia admite hasta 255 caracteres.',
        ]);

        $rel = null;
        $v->after(function ($v) use ($input, $task, &$rel) {
            $errors = $v->errors();
            if (! empty($input['related'])) {
                $rel = ValueHelpController::resolveRelated((string) $input['related']);
                if (! $rel) {
                    $errors->add('related', 'El registro relacionado ya no existe; elige otro (F4).');
                }
            }
            if (! empty($input['remind_offset'])) {
                $hasDate = array_key_exists('due_date', $input) ? ! empty($input['due_date']) : (bool) $task?->due_at;
                if (! $hasDate) {
                    $errors->add('remind_offset', 'Para programar un recordatorio indica la fecha de vencimiento.');
                }
            }
            if (! empty($input['due_time']) && array_key_exists('due_date', $input) && empty($input['due_date']) && ! $errors->has('due_time')) {
                $errors->add('due_date', 'Indica la fecha de vencimiento para esa hora.');
            }
        });

        if ($v->fails()) {
            if (! $request->expectsJson()) {
                throw new ValidationException($v);
            }
            throw new HttpResponseException(response()->json([
                'message' => $this->errorSummary($v->errors()->toArray()),
                'errors' => $v->errors()->toArray(),
            ], 422));
        }

        $data = $v->validated();
        foreach (['related', 'note'] as $k) {
            if (array_key_exists($k, $input)) {
                $data[$k] = $input[$k];
            }
        }
        if (array_key_exists('due_date', $input)) {
            $data['_due'] = ! empty($input['due_date'])
                ? Carbon::createFromFormat('Y-m-d H:i', $input['due_date'] . ' ' . (! empty($input['due_time']) ? $input['due_time'] : '09:00'))->startOfMinute()
                : null;
        }
        unset($data['due_date'], $data['due_time']);

        return [$data, $rel];
    }

    /** «No se guardó: 1 error — …» como el banner del diseño. */
    private function errorSummary(array $errors): string
    {
        $n = count($errors);
        $first = collect($errors)->flatten()->first();

        return $n === 1 ? 'No se guardó: 1 error — ' . $first : 'No se guardó: ' . $n . ' errores. Guardar revisa todos los campos.';
    }

    private function payload(Task $task, string $message): array
    {
        $fresh = TaskRow::query(true)->findOrFail($task->id);

        return [
            'message' => $message,
            'task' => TaskRow::make($fresh, TaskRow::emailTaskIds(collect([$fresh]))),
            'redirect' => route('admin.tasks-v2.show', $task->id),
            'updated_at' => $fresh->updated_at?->toIso8601String(),
        ];
    }

    /** Control optimista igual que Negocios v2: si alguien guardó después de abrir el formulario → 409. */
    private function staleConflict(Task $task, Request $request): ?JsonResponse
    {
        if (! $request->filled('expected_updated_at') || ! $task->updated_at) {
            return null;
        }
        try {
            $expected = Carbon::parse((string) $request->input('expected_updated_at'));
        } catch (\Throwable $e) {
            return null;
        }
        if ($task->updated_at->getTimestamp() <= $expected->getTimestamp()) {
            return null;
        }
        $last = $task->events()->with('actor')->latest('id')->first();
        $who = $last?->actor?->full_name;

        return response()->json([
            'message' => 'Otro usuario guardó antes esta tarea' . ($who ? " ({$who})" : '') . ' a las ' . $task->updated_at->format('H:i')
                . ', después de que la abriste. Recarga la ficha para ver sus cambios antes de guardar.',
            'updated_by' => $who,
            'updated_at' => $task->updated_at->toIso8601String(),
        ], 409);
    }

    // ------------------------------------------------------------------ datos de la pantalla

    private function viewData(Task $task, string $mode, Request $request): array
    {
        $exists = $task->exists;
        if ($exists) {
            $task->load([
                'taskable' => fn (MorphTo $m) => $m->morphWith([Quote::class => ['customer'], Deal::class => ['stage', 'owner', 'customer']]),
                'assignee', 'createdByWorkflow', 'deletedBy',
            ]);
        }
        $email = $exists ? LeadInboundEmail::where('task_id', $task->id)->first() : null;
        $origin = TaskRow::origin($task, $email ? [(int) $task->id] : []);
        $related = TaskRow::related($task);
        $relKey = $related['key'];
        $relValue = ($relKey && $task->taskable && isset(TaskRow::RELATED[$relKey])) ? ValueHelpController::relatedRow($relKey, $task->taskable) : null;
        $owner = $task->assignee ?? ($task->assigned_to ? User::find($task->assigned_to) : null);
        $ownerName = $owner?->full_name;

        $notes = $exists ? $task->notes()->with('author')->get()->map(fn ($n) => [
            'id' => $n->id, 'who' => $n->author?->full_name ?? 'Sistema', 'when' => self::dateLabel($n->created_at), 'body' => $n->body,
            'ini' => self::initials($n->author?->full_name ?? 'Sistema'),
        ])->values()->all() : [];

        $events = $exists ? $task->events()->with(['actor', 'outboundEmail.sentBy'])->get() : collect();
        $timeline = $exists ? $this->timeline($task, $events, $email, $origin) : [];
        $viewed = $events->where('type', 'viewed')->sortBy('id')->first();
        $deleted = $exists && $task->trashed();

        $data = [
            'task' => $task,
            'mode' => $mode,
            'tabs' => $mode === 'ver' ? self::VIEW_TABS : ($exists ? self::FORM_TABS : ['general' => 'General']),
            'origin' => $origin,
            'email' => $email,
            'related' => $related,
            'relValue' => $relValue,
            'ownerName' => $ownerName,
            'notes' => $notes,
            'timeline' => $timeline,
            'deleted' => $deleted,
            'deletedBy' => $task->deletedBy?->full_name,
            'deletedAt' => $deleted ? self::dateLabel($task->deleted_at) : null,
            'counts' => ['notas' => count($notes), 'registro' => count($timeline)],
            'statusPill' => self::STATUS_PILL[$task->status ?: 'open'] ?? self::STATUS_PILL['open'],
            'priorityPill' => self::PRIORITY_PILL[$task->priority ?: 'media'] ?? self::PRIORITY_PILL['media'],
            'dueState' => TaskRow::dueState($task),
            'relCard' => $exists || $task->taskable ? $this->relatedCard($task, $related) : null,
            'others' => $exists && $task->taskable_type && $task->taskable_id ? $this->otherTasks($task) : [],
            'updatedLabel' => $exists ? self::dateLabel($task->updated_at) : null,
            'updatedBy' => $events->sortByDesc('id')->first()?->actor?->full_name ?? 'Sistema',
        ];

        if ($exists) {
            $data['tiles'] = $this->tiles($task, $origin, $related, $ownerName, $viewed);
            $data['genRows'] = $this->generalRows($task, $origin, $related, $ownerName);
            $data['why'] = $this->why($task, $origin, $email);
            $data['remRows'] = $this->reminderRows($task);
            $data['audRows'] = $this->auditRows($task, $events, $origin);
            [$data['statusText'], $data['statusTone']] = $this->statusLine($task, $deleted);
        }

        return $data;
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2)))) ?: '?';
    }

    /** Fila de la tabla etiqueta/valor del diseño (tvR): l, v, pill, href, tab, sub, mono, fg, fw. */
    private static function kv(string $l, $v, array $o = []): array
    {
        return ['l' => $l, 'v' => $v === null ? '' : (string) $v] + $o;
    }

    /** Indicadores del encabezado: Estado, Prioridad, Vence, Responsable, Origen, Relacionado. */
    private function tiles(Task $task, array $origin, array $related, ?string $ownerName, $viewed): array
    {
        $now = now();
        $closed = $task->status === 'closed';
        $state = TaskRow::dueState($task);

        if (! $task->due_at) {
            $due = ['v' => 'Sin fecha', 's' => 'Sin fecha límite', 'c' => '#4b5563', 'bd' => '#e6e8eb'];
        } elseif ($closed) {
            $late = $task->closed_at && $task->closed_at->gt($task->due_at);
            $due = ['v' => self::shortLabel($task->due_at), 's' => $late ? 'Cerrada después de vencer' : 'Cerrada a tiempo', 'c' => '#17191c', 'bd' => '#e6e8eb'];
        } elseif ($state === 'overdue') {
            $due = ['v' => self::shortLabel($task->due_at), 's' => 'Vencida hace ' . self::span($task->due_at, $now), 'c' => '#b91c1c', 'bd' => '#fca5a5'];
        } else {
            $due = ['v' => self::shortLabel($task->due_at), 's' => $state === 'today' ? 'Vence hoy · en ' . self::span($now, $task->due_at) : 'Vence en ' . self::span($now, $task->due_at),
                'c' => $state === 'today' ? '#a16207' : '#17191c', 'bd' => $state === 'today' ? '#fde68a' : '#e6e8eb'];
        }

        $originUrl = null;
        $originSub = 'Creada a mano';
        $originV = 'Manual';
        if ($origin['key'] === 'auto') {
            $originV = 'Automatización';
            $originSub = $task->createdByWorkflow?->name ?? 'Workflow #' . $origin['workflow_id'];
            $originUrl = Route::has('admin.workflows.show') && $task->createdByWorkflow ? route('admin.workflows.show', $origin['workflow_id'])
                : (Route::has('admin.workflows.index') ? route('admin.workflows.index') : null);
        } elseif ($origin['key'] === 'correo') {
            $originV = 'Correo N8N';
            $originSub = 'Correo entrante';
        }

        return [
            ['l' => 'Estado', 'v' => Task::statusLabel((string) $task->status), 'pill' => self::STATUS_PILL[$task->status] ?? self::STATUS_PILL['open'],
                's' => $closed && $task->closed_at ? 'Cerrada ' . self::shortLabel($task->closed_at) : 'Desde ' . self::dayLabel($task->created_at),
                'tip' => 'Estado de la tarea', 'tab' => 'resumen', 'id' => 'tv2fTStatus'],
            ['l' => 'Prioridad', 'v' => $task->priority ? (Task::PRIORITIES[$task->priority] ?? $task->priority) : '—', 'pill' => $task->priority ? (self::PRIORITY_PILL[$task->priority] ?? null) : null,
                's' => 'Alta · Media · Baja', 'tip' => 'Prioridad', 'tab' => 'resumen'],
            ['l' => 'Vence', 'v' => $due['v'], 's' => $due['s'], 'c' => $due['c'], 'bd' => $due['bd'], 'tip' => 'Fecha límite', 'tab' => 'resumen', 'id' => 'tv2fTDue'],
            ['l' => 'Responsable', 'v' => $ownerName ? self::shortName($ownerName) : 'Sin asignar', 'c' => $ownerName ? '#17191c' : '#a16207',
                's' => ! $ownerName ? 'Reasignar desde la barra' : ($viewed ? 'Vista ' . self::shortLabel($viewed->created_at) : 'Sin abrir todavía'),
                'tip' => $ownerName ? 'Responsable: ' . $ownerName . ' · clic para reasignar' : 'Sin responsable · clic para reasignar', 'action' => 'reassign', 'id' => 'tv2fTOwner'],
            ['l' => 'Origen', 'v' => $originV, 's' => $originSub, 'c' => $origin['key'] === 'manual' ? '#17191c' : '#1d4ed8',
                'tip' => $origin['key'] === 'auto' ? 'Origen: workflow #' . $origin['workflow_id'] : 'Origen de la tarea', 'href' => $originUrl],
            ['l' => 'Relacionado', 'v' => $related['kind'] ?: ($related['label'] ? 'Referencia' : '—'), 's' => $related['label'] ?: 'Sin registro', 'c' => '#c2410c',
                'tip' => 'Abrir la pestaña Relacionado', 'tab' => 'relacionado'],
        ];
    }

    /** «Mariana R.». */
    public static function shortName(string $full): string
    {
        $p = preg_split('/\s+/u', trim($full)) ?: [];

        return count($p) > 1 ? $p[0] . ' ' . mb_substr($p[1], 0, 1) . '.' : $full;
    }

    private function generalRows(Task $task, array $origin, array $related, ?string $ownerName): array
    {
        $closed = $task->status === 'closed';
        $over = TaskRow::dueState($task) === 'overdue';
        $originHref = $origin['key'] === 'auto' && Route::has('admin.workflows.show') && $task->createdByWorkflow ? route('admin.workflows.show', $origin['workflow_id']) : null;

        return [
            self::kv('Folio', $task->folio, ['mono' => true, 'fw' => '600']),
            self::kv('Tipo', $task->type ? (Task::TYPES[$task->type] ?? $task->type) : ''),
            self::kv('Título', $task->title, ['fw' => '600']),
            self::kv('Prioridad', $task->priority ? (Task::PRIORITIES[$task->priority] ?? $task->priority) : '', ['pill' => $task->priority ? (self::PRIORITY_PILL[$task->priority] ?? null) : null]),
            self::kv('Estado', Task::statusLabel((string) $task->status), ['pill' => self::STATUS_PILL[$task->status] ?? self::STATUS_PILL['open']]),
            self::kv('Responsable', $ownerName ?? 'Sin asignar', $ownerName ? [] : ['fg' => '#a16207']),
            self::kv('Vence', $task->due_at ? self::dateLabel($task->due_at) : '', $over && ! $closed ? ['fg' => '#b91c1c', 'fw' => '600', 'sub' => '· vencida'] : []),
            self::kv('Cerrada el', $task->closed_at && $closed ? self::dateLabel($task->closed_at) : ''),
            self::kv('Relacionado con', $related['key'] && $related['label'] ? $related['kind'] . ' · ' . $related['label'] : '', ['href' => $related['url'] ?? null, 'tab' => $related['url'] ? null : 'relacionado']),
            self::kv('Referencia', $task->related_reference),
            self::kv('Origen', $origin['label'], $originHref ? ['href' => $originHref] : []),
            self::kv('Creada', self::dateLabel($task->created_at)),
        ];
    }

    /** Fila «Se cierra sola» (TaskAutoClose); vacía si la tarea no se cierra sola. */
    private function autoCloseRow(Task $task): array
    {
        if ($task->auto_closed_at) {
            $v = $task->auto_close_on ? 'Cerrada automáticamente el ' . self::dateLabel($task->auto_closed_at) : 'Desactivado (se reabrió)';
        } elseif ($task->auto_close_on) {
            $v = 'Al recibir ' . (\App\Services\Tasks\TaskAutoClose::CHANNEL_LABELS[$task->auto_close_on] ?? $task->auto_close_on);
        } else {
            return [];
        }

        return [self::kv('Se cierra sola', $v)];
    }

    /** Tarjeta «Por qué existe esta tarea» (solo automatización o correo N8N). */
    private function why(Task $task, array $origin, ?LeadInboundEmail $email): ?array
    {
        if ($origin['key'] === 'auto') {
            $wf = $task->createdByWorkflow;
            $name = $wf?->name ?? 'Workflow #' . $origin['workflow_id'];
            $url = $wf && Route::has('admin.workflows.show') ? route('admin.workflows.show', $wf->id) : (Route::has('admin.workflows.index') ? route('admin.workflows.index') : null);
            $trigger = $wf ? (trim((string) $wf->description) ?: (is_array($wf->enrollment_trigger) ? (string) ($wf->enrollment_trigger['type'] ?? $wf->enrollment_trigger['event'] ?? '') : '')) : '';

            // Filas del diseño (whyRows): Automatización, Disparador, Canal del lead, Se cierra sola; después el estado del flujo.
            $lead = $task->taskable instanceof Lead ? $task->taskable : null;
            $close = $this->autoCloseRow($task) ?: [self::kv('Se cierra sola', 'No · se cierra con «Completar»')];

            return [
                'text' => 'La automatización «' . $name . '» (workflow #' . $origin['workflow_id'] . ') creó esta tarea el ' . self::dateLabel($task->created_at) . '.',
                'link' => $url ? ['label' => 'Ver automatización', 'url' => $url] : null,
                'rows' => [
                    self::kv('Automatización', $name . ' (#' . $origin['workflow_id'] . ')', $url ? ['href' => $url] : []),
                    self::kv('Disparador', $trigger),
                    self::kv('Canal del lead', $lead ? $lead->source_label : ''),
                    ...$close,
                    self::kv('Estado del flujo', $wf ? ($wf->is_active ? 'Activo' : 'Pausado') : 'Eliminado'),
                ],
            ];
        }
        if ($origin['key'] === 'correo' && $email) {
            $lead = $email->lead_id ? Lead::find($email->lead_id) : null;

            return [
                'text' => 'El flujo de correos entrantes (N8N) creó esta tarea al recibir un correo de ' . ($email->from_name ?: $email->from_email) . '.',
                'link' => null,
                'rows' => [
                    self::kv('De', trim(($email->from_name ? $email->from_name . ' · ' : '') . $email->from_email)),
                    self::kv('Asunto', $email->subject),
                    self::kv('Recibido', self::dateLabel($email->received_at ?? $email->created_at)),
                    self::kv('Lead', $lead?->display_name, $lead ? ['sub' => $email->is_new_lead ? '· lead nuevo' : null] : []),
                ],
                'excerpt' => $email->excerpt,
            ];
        }

        return null;
    }

    private function reminderRows(Task $task): array
    {
        $at = $task->remindAt();
        // «Correo» siempre llega también al panel; sin responsable o sin correo solo queda el panel.
        $email = $task->remind_via === 'correo' ? $task->assignee?->email : null;
        $byMail = (bool) $email;
        if ($task->remind_via === 'correo') {
            $via = $email ? 'Correo (a ' . $email . ')' : 'Correo';
            $viaSub = $email ? 'y notificación en el panel' : ($task->assigned_to ? 'El responsable no tiene correo: solo panel' : 'Sin responsable: solo panel');
        } else {
            $via = Task::REMIND_VIA[$task->remind_via ?: 'panel'] ?? 'Notificación en el panel';
            $viaSub = null;
        }
        if (! $task->remind_offset) {
            $state = 'Sin recordatorio';
        } elseif (! $task->due_at) {
            $state = 'Sin fecha límite: no se envía';
        } elseif ($task->reminded_at) {
            // El movimiento del último envío dice si el correo salió (si falló, quedó solo en el panel).
            $sentTitle = $task->events()->where('type', 'reminder')->latest('id')->value('title');
            $mailed = $sentTitle !== null ? str_starts_with($sentTitle, 'Recordatorio enviado por correo') : $byMail;
            $state = 'Enviado ' . self::shortLabel($task->reminded_at) . ($mailed ? ' por correo' : ' en el panel');
        } elseif ($task->status === 'closed') {
            $state = 'No se envía: la tarea está cerrada';
        } elseif ($at && $at->isFuture()) {
            $state = 'Programado';
        } else {
            $state = 'Pendiente de envío';
        }

        return [
            self::kv('Recordatorio', $task->remind_offset ? (Task::REMINDERS[$task->remind_offset][0] ?? $task->remind_offset) : 'Sin recordatorio', $at ? ['sub' => self::shortLabel($at)] : []),
            self::kv('Avisar por', $via, $viaSub ? ['sub' => $viaSub] : []),
            self::kv('Estado', $state),
        ];
    }

    /** Movimientos: task_events + correo recibido + creación y cierre derivados, igual que TaskController::show clásico. */
    private function timeline(Task $task, $events, ?LeadInboundEmail $email, array $origin): array
    {
        $originName = $task->createdByWorkflow?->name ?? ($email ? 'Correo N8N' : 'Manual');
        $items = $events->map(function ($e) {
            $mail = $e->outboundEmail;

            return [
                'what' => $e->title,
                'who' => $mail ? ($mail->sentBy?->full_name ?: ($e->actor?->full_name ?: ($mail->from_email ?: 'Correo enviado'))) : ($e->actor?->full_name ?? 'Sistema'),
                'at' => $mail?->sent_at ?? $e->created_at,
                'body' => null,
                'id' => $e->id,
            ];
        });
        if (! $events->contains('type', 'created')) {
            $items->push(['what' => 'Tarea creada · ' . $originName, 'who' => 'Sistema', 'at' => $task->created_at, 'body' => null, 'id' => 0]);
        }
        if ($email) {
            $items->push([
                'what' => 'Correo recibido' . ($email->subject ? ': ' . $email->subject : ''),
                'who' => $email->from_name ?: $email->from_email,
                'at' => $email->received_at ?? $email->created_at,
                'body' => $email->excerpt,
                'id' => 0,
            ]);
        }
        if ($task->closed_at && ! $events->contains(fn ($e) => $e->type === 'status' && str_contains($e->title, 'Cerrada'))) {
            $items->push(['what' => 'Tarea cerrada', 'who' => 'Sistema', 'at' => $task->closed_at, 'body' => null, 'id' => 0]);
        }

        return $items->sortBy([fn ($a, $b) => Carbon::parse($b['at'])->getTimestamp() <=> Carbon::parse($a['at'])->getTimestamp(), fn ($a, $b) => $b['id'] <=> $a['id']])
            ->values()->map(fn ($i) => ['when' => self::dateLabel($i['at']), 'who' => $i['who'], 'what' => $i['what'], 'body' => $i['body']])->all();
    }

    private function auditRows(Task $task, $events, array $origin): array
    {
        $created = $events->firstWhere('type', 'created');
        $by = $created?->actor?->full_name
            ?? ($origin['key'] === 'auto' ? 'Sistema · workflow #' . $origin['workflow_id'] : ($origin['key'] === 'correo' ? 'Sistema · Correo N8N' : 'Sistema'));
        $last = $events->sortByDesc('id')->first();

        return [
            self::kv('ID', (string) $task->id, ['mono' => true]),
            self::kv('Creada', self::dateLabel($task->created_at)),
            self::kv('Creada por', $by),
            self::kv('Modificada', self::dateLabel($task->updated_at) . ($last ? ' · ' . ($last->actor?->full_name ?? 'Sistema') : '')),
            self::kv('Cerrada el', $task->closed_at ? self::dateLabel($task->closed_at) . ($task->status !== 'closed' ? ' · reabierta después' : '') : ''),
            self::kv('Eliminada', $task->trashed() ? self::dateLabel($task->deleted_at) . ' · por ' . ($task->deletedBy?->full_name ?? 'Sistema') : '', $task->trashed() ? ['fg' => '#b91c1c', 'fw' => '600'] : []),
        ];
    }

    /** Mensaje inicial de la barra de estado (como el diseño). */
    private function statusLine(Task $task, bool $deleted): array
    {
        if ($deleted) {
            return [$task->folio . ' eliminada por ' . ($task->deletedBy?->full_name ?? 'Sistema') . ' · solo lectura. «Restaurar» la regresa tal como estaba.', 'warn'];
        }
        if ($task->status === 'closed') {
            return [$task->folio . ' cerrada' . ($task->closed_at ? ' el ' . self::dateLabel($task->closed_at) : '') . ' · solo lectura. «Reabrir» la regresa a «Abierto».', 'ok'];
        }
        if (TaskRow::dueState($task) === 'overdue') {
            return ['Tarea vencida hace ' . self::span($task->due_at, now()) . ' · ' . $task->folio . ' · solo lectura. «Completar» la cierra; «Editar» abre el formulario.', 'warn'];
        }

        return [$task->folio . ($task->due_at ? ' · vence ' . self::dateLabel($task->due_at) : ' · sin fecha límite') . ' · solo lectura. «Completar» la cierra; «Editar» abre el formulario.', 'info'];
    }

    /** Tarjeta del registro relacionado con sus datos clave. */
    private function relatedCard(Task $task, array $related): ?array
    {
        $m = $task->taskable;
        $key = $related['key'];
        if (! $key || ! $m) {
            $ref = trim((string) $task->related_reference);

            return [
                'kind' => $key ? $related['kind'] : 'Registro', 'empty' => true,
                'title' => $key ? $related['kind'] . ' relacionado' : 'Registro relacionado',
                'name' => $key ? 'El registro ' . mb_strtolower((string) $related['kind']) . ' #' . $task->taskable_id . ' ya no existe' : ($ref !== '' ? $ref : 'Sin registro relacionado'),
                'sub' => $ref !== '' && ! $key ? 'Referencia de texto libre (no está ligada a un registro)' : 'Elige uno en «Relacionado con» desde Editar (F4 busca en leads, clientes, negocios y cotizaciones).',
                'rows' => [], 'actions' => [], 'state' => null, 'note' => null, 'ini' => '?',
            ];
        }
        $url = $related['url'];
        $money = fn ($v, $cur = 'MXN') => '$' . number_format((float) $v, 2) . ' ' . ($cur ?: 'MXN');
        $actions = $url ? [['label' => 'Abrir ' . mb_strtolower($related['kind']), 'url' => $url, 'primary' => true]] : [];
        $note = null;

        switch ($key) {
            case 'lead':
                $stage = null;
                try {
                    $stage = LeadStages::current($m);
                } catch (\Throwable $e) {
                }
                $funnel = Route::has('admin.whatsapp-funnel.index') ? route('admin.whatsapp-funnel.index') : null;
                $deal = $m->deal_id ? Deal::withTrashed()->find($m->deal_id) : null;
                $rows = [
                    self::kv('Teléfono', $m->contact_phone, ['mono' => true]),
                    self::kv('WhatsApp', $m->contact_whatsapp ?: $m->contact_phone, ['mono' => true]),
                    self::kv('Correo', $m->contact_email ?: 'Sin correo', $m->contact_email ? [] : ['fg' => '#b91c1c', 'fw' => '600']),
                    self::kv('Origen', $m->source_label),
                    self::kv('Etapa del Embudo', $stage?->name, $stage && $funnel ? ['href' => $funnel] : []),
                    self::kv('Negocio', $deal ? trim(($deal->folio ? $deal->folio . ' · ' : '') . $deal->name) : '', $deal ? ['href' => \App\Support\SapDealsUi::enabled() ? route('admin.deals-v2.show', $deal->id) : route('admin.deals.show', $deal->id)] : []),
                ];
                if ($funnel) {
                    $actions[] = ['label' => 'Ver en el Embudo', 'url' => $funnel];
                }
                if (Route::has('admin.leads-inbox.index')) {
                    $actions[] = ['label' => 'Bandeja de leads', 'url' => route('admin.leads-inbox.index', ['lead' => $m->id])];
                }
                $note = 'En el Embudo de Venta y en la Bandeja de leads las tareas abiertas del lead se muestran en su tarjeta y, si pasan su fecha límite, suman al contador «Tareas vencidas».';

                return ['kind' => 'Lead', 'title' => 'Lead relacionado', 'state' => $m->status_label, 'name' => $m->display_name, 'ini' => self::initials($m->display_name),
                    'sub' => implode(' · ', array_filter([$m->contact_position, $m->contact_company])), 'url' => $url, 'rows' => $rows, 'actions' => $actions, 'note' => $note];

            case 'cliente':
                $contact = trim($m->first_name . ' ' . $m->last_name);
                $rows = [
                    self::kv('Contacto', $contact),
                    self::kv('Correo', $m->email),
                    self::kv('Teléfono', $m->phone, ['mono' => true]),
                    self::kv('WhatsApp', $m->whatsapp, ['mono' => true]),
                    self::kv('RFC', $m->rfc, ['mono' => true]),
                    self::kv('Origen', $m->source),
                ];

                return ['kind' => 'Cliente', 'title' => 'Cliente relacionado', 'state' => $m->status === 'active' ? 'Activo' : 'Inactivo', 'name' => TaskRow::customerName($m),
                    'ini' => self::initials(TaskRow::customerName($m)), 'sub' => $m->company ? $contact : '', 'url' => $url, 'rows' => $rows, 'actions' => $actions, 'note' => null];

            case 'negocio':
                $status = ['open' => 'Abierto', 'won' => 'Ganado', 'lost' => 'Perdido'][$m->status] ?? $m->status;
                $customer = $m->customer ? TaskRow::customerName($m->customer) : ($m->company_snapshot ?: $m->contact_snapshot_name);
                $rows = [
                    self::kv('Folio', $m->folio, ['mono' => true]),
                    self::kv('Etapa', $m->stage?->name),
                    self::kv('Monto', $money($m->amount, $m->currency)),
                    self::kv('Estado', $status),
                    self::kv('Cliente', $customer),
                    self::kv('Responsable', $m->owner ? trim($m->owner->first_name . ' ' . $m->owner->last_name) : ''),
                    self::kv('Cierre estimado', $m->expected_close_date ? self::dayLabel($m->expected_close_date) : ''),
                ];

                return ['kind' => 'Negocio', 'title' => 'Negocio relacionado', 'state' => $m->stage?->name ?? $status, 'name' => $m->name, 'ini' => self::initials((string) $m->name),
                    'sub' => implode(' · ', array_filter([$m->folio, $customer])), 'url' => $url, 'rows' => $rows, 'actions' => $actions, 'note' => null];

            case 'cotizacion':
                $customer = TaskRow::customerName($m->customer) ?: (string) ($m->guest_company ?: $m->guest_name);
                $rows = [
                    self::kv('Folio', $m->quote_number, ['mono' => true]),
                    self::kv('Estado', Quote::statusLabel((string) $m->status)),
                    self::kv('Total', $money($m->total, $m->currency)),
                    self::kv('Cliente', $customer),
                    self::kv('Vigencia', $m->valid_until ? self::dayLabel($m->valid_until) : ''),
                    self::kv('Enviada', $m->sent_at ? self::dateLabel($m->sent_at) : ''),
                ];

                return ['kind' => 'Cotización', 'title' => 'Cotización relacionada', 'state' => Quote::statusLabel((string) $m->status), 'name' => (string) $m->quote_number,
                    'ini' => 'COT', 'sub' => $customer, 'url' => $url, 'rows' => $rows, 'actions' => $actions, 'note' => null];
        }

        return ['kind' => $related['kind'] ?? 'Registro', 'title' => ($related['kind'] ?? 'Registro') . ' relacionado', 'state' => null, 'name' => (string) $related['label'],
            'ini' => '#', 'sub' => '', 'url' => $url, 'rows' => [], 'actions' => $actions, 'note' => null];
    }

    /** «Otras tareas de este registro» (incluye esta, marcada). */
    private function otherTasks(Task $task): array
    {
        return Task::query()->where('taskable_type', $task->taskable_type)->where('taskable_id', $task->taskable_id)
            ->orderByRaw("status = 'closed'")->orderByRaw('due_at is null')->orderBy('due_at')->limit(30)->get()
            ->map(function (Task $t) use ($task) {
                $state = TaskRow::dueState($t);

                return [
                    'id' => $t->id, 'folio' => $t->folio, 'title' => $t->title, 'current' => $t->id === $task->id,
                    'status' => Task::statusLabel((string) $t->status), 'pill' => self::STATUS_PILL[$t->status] ?? self::STATUS_PILL['open'],
                    'due' => $t->due_at ? self::shortLabel($t->due_at) : '—', 'late' => $state === 'overdue',
                    'url' => route('admin.tasks-v2.show', $t->id),
                ];
            })->values()->all();
    }
}

<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\AdVisit;
use App\Models\Lead;
use App\Models\Tag;
use App\Models\User;
use App\Services\LeadService;
use App\Support\ContactTags;
use App\Support\LeadsV2\LeadRow;
use App\Support\TrafficChannel;
use App\Support\SapLeadsUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bandeja de leads v2 — Vista general (VentasCRM-leads-inbox.dc.html, pantalla listado: hoja ALV en formato
 * «Productos»). La hoja (SAP.Grid) pide sus filas a data(): búsqueda (nombre, teléfono o correo), Bandeja, Origen,
 * Etiqueta, Conversación (abiertas / cerradas), Atención (sin atender), filtros por columna, orden y paginación
 * en base de datos. En celda se editan Estado (LeadService::changeStatus) y Responsable (LeadService::assign).
 * Lote: Tomar lead, Asignar responsable, Cerrar conversación, Agregar etiqueta (mismos servicios que la clásica).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'leads-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    public const QKEYS = ['q', 'box', 'src', 'channel', 'tag', 'closed', 'unatt'];

    public function __construct(private LeadService $leads)
    {
    }

    public function index(Request $request)
    {
        $kpis = $this->kpis();
        $user = $request->user();
        $repliesUrl = Route::has('admin.leads-v2.quick-replies.index') && SapLeadsUi::repliesEnabled($user)
            ? route('admin.leads-v2.quick-replies.index')
            : (Route::has('admin.leads-inbox.quick-replies.index') ? route('admin.leads-inbox.quick-replies.index') : null);

        // M.subs del diseño: «Administrar inbox de correo / inbox de entrada / respuestas rápidas» (ligas del encabezado
        // de la tarjeta). Solo las pantallas v2 encendidas para el usuario.
        $subs = [];
        foreach ([Lead::INBOX_CORREO => 'Inbox de correo', Lead::INBOX_ENTRADA => 'Inbox de entrada'] as $box => $n) {
            if (Route::has('admin.leads-v2.inbox') && SapLeadsUi::inboxEnabled($box, $user)) {
                $subs[] = ['n' => $n, 'href' => route('admin.leads-v2.inbox', ['box' => $box])];
            }
        }
        if ($repliesUrl) {
            $subs[] = ['n' => 'Respuestas rápidas', 'href' => $repliesUrl];
        }

        return view('admin.leads-v2.index', [
            'kpis' => $kpis,
            'repliesUrl' => $repliesUrl,
            'subs' => $subs,
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => $this->can('edit'),
                'canCreate' => $this->can('create'),
                'canDelete' => $this->can('edit'),
                'filters' => $this->filterDefs(),
                'variants' => [
                    ['slug' => 'entrada', 'name' => 'Entrada', 'desc' => 'Conversaciones abiertas de la bandeja de entrada', 'query' => ['box' => 'entrada', 'closed' => '0']],
                    ['slug' => 'correo', 'name' => 'Correo', 'desc' => 'Bandeja de correo', 'query' => ['box' => 'correo']],
                    ['slug' => 'sin-atender', 'name' => 'Sin atender', 'desc' => 'Esperan primera respuesta', 'query' => ['unatt' => '1']],
                    ['slug' => 'cerradas', 'name' => 'Cerradas', 'desc' => 'Se reabren solas si el cliente escribe', 'query' => ['closed' => '1']],
                    ['slug' => 'todas', 'name' => 'Todas', 'desc' => 'Sin filtros', 'query' => new \stdClass()],
                ],
                'kpis' => $kpis,
                'owners' => collect(LeadRow::owners())->map(fn ($l, $id) => ['value' => (string) $id, 'label' => $l])->values()->all(),
                'me' => $user ? ['id' => $user->id, 'label' => LeadRow::userShort($user)] : null,
                'urls' => [
                    'data' => route('admin.leads-v2.data'),
                    'save' => route('admin.leads-v2.cells'),
                    'bulk' => route('admin.leads-v2.bulk'),
                    'layouts' => route('admin.leads-v2.layouts.index'),
                    'f4' => route('admin.leads-v2.f4', ['entity' => '__ENTITY__']),
                    'show' => LeadRow::showUrl('__ID__'),
                    'edit' => LeadRow::showUrl('__ID__') . '/editar',
                    'take' => LeadRow::showUrl('__ID__') . '/tomar',
                    'convert' => LeadRow::showUrl('__ID__') . '/negocio',
                    'create' => route('admin.leads-v2.create'),
                    'classic' => route('admin.leads-inbox.index'),
                    'replies' => $repliesUrl,
                    'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(self::QKEYS), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = $this->filtered($request);
        $total = (clone $q)->count();
        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        $this->sort($q, $request);
        $rows = $q->forPage($page, $perPage)->get()->map(fn (Lead $l) => LeadRow::make($l))->values();

        return response()->json([
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => ['count' => $total],
            'kpis' => $this->kpis(),
        ]);
    }

    /** Consulta con los filtros del diseño (M.filters) y los filtros por columna (cf[key]). */
    public function filtered(Request $request): Builder
    {
        $q = LeadRow::query();

        $term = trim((string) $request->input('q', ''));
        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $digits = preg_replace('/\D+/', '', $term);
            $q->where(function (Builder $w) use ($like, $digits) {
                $w->where('contact_name', 'like', $like)->orWhere('contact_company', 'like', $like)
                    ->orWhere('contact_email', 'like', $like)->orWhere('contact_phone', 'like', $like)
                    ->orWhere('contact_whatsapp', 'like', $like);
                if (strlen($digits) >= 4) {
                    $w->orWhere('phone_normalized', 'like', '%' . $digits . '%')->orWhere('whatsapp_normalized', 'like', '%' . $digits . '%');
                }
            });
        }
        $box = (string) $request->input('box', '');
        if (in_array($box, [Lead::INBOX_ENTRADA, Lead::INBOX_CORREO], true)) {
            $q->inbox($box);
        }
        $src = (string) $request->input('src', '');
        if (isset(Lead::SOURCES[$src])) {
            $q->where('source', $src);
        }
        $channel = (string) $request->input('channel', '');
        if (isset(TrafficChannel::all()[$channel]) && AdVisit::supportsChannel()) {
            $q->where('channel', $channel);
        }
        $tag = (int) $request->input('tag', 0);
        if ($tag > 0) {
            $q->whereHas('tags', fn ($t) => $t->where('tags.id', $tag));
        }
        $closed = (string) $request->input('closed', '');
        if ($closed === '1') {
            $q->inboxClosed();
        } elseif ($closed === '0') {
            $q->inboxActive();
        }
        if ((string) $request->input('unatt', '') === '1') {
            $q->where('status', 'nuevo')->inboxActive();
        }

        // Filtros por columna (cf[key]): enum = valores separados por comas; texto = contiene.
        $map = ['name' => 'contact_name', 'company' => 'contact_company', 'camp' => 'utm_campaign', 'phone' => 'contact_phone', 'email' => 'contact_email'];
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '') {
                continue;
            }
            if (isset($map[$key])) {
                $q->where($map[$key], 'like', '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $expr) . '%');
            } elseif (in_array($key, ['src', 'status', 'owner_id'], true) || ($key === 'channel' && AdVisit::supportsChannel())) {
                $col = ['src' => 'source', 'status' => 'status', 'owner_id' => 'assigned_to', 'channel' => 'channel'][$key];
                $vals = explode(',', $expr);
                $null = in_array('__null__', $vals, true);
                $vals = array_values(array_filter($vals, fn ($v) => $v !== '__null__' && $v !== ''));
                $q->where(function (Builder $w) use ($col, $vals, $null) {
                    if ($vals) {
                        $w->whereIn($col, $vals);
                    }
                    if ($null) {
                        $w->orWhereNull($col);
                    }
                });
            } elseif ($key === 'pend') {
                if (str_contains(LeadRow::norm('Sin atender'), LeadRow::norm($expr))) {
                    $q->where('status', 'nuevo')->inboxActive();
                } else {
                    $q->whereRaw('1 = 0');
                }
            }
        }

        return $q;
    }

    private function sort(Builder $q, Request $request): void
    {
        $map = ['name' => 'contact_name', 'company' => 'contact_company', 'src' => 'source', 'status' => 'status', 'owner_id' => 'assigned_to',
            'pend' => 'status', 'last' => 'last_activity_at', 'camp' => 'utm_campaign'] + (AdVisit::supportsChannel() ? ['channel' => 'channel'] : []);
        $col = (string) $request->input('sort_col', '');
        $dir = $request->input('sort_dir') === 'desc' ? 'desc' : 'asc';
        if (isset($map[$col])) {
            $q->orderBy($map[$col], $dir)->orderByDesc('id');

            return;
        }
        // Sin orden elegido: lo más reciente arriba (última actividad).
        $q->orderByRaw('COALESCE(last_activity_at, created_at) DESC')->orderByDesc('id');
    }

    /**
     * Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ status|owner_id|channel.
     * Responde 200 con {results:[{id, field, ok, error?}]} como Productos y Clientes.
     */
    public function saveCells(Request $request): JsonResponse
    {
        $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.id' => ['required', 'integer'],
            'changes.*.field' => ['required', 'string'],
        ]);

        $results = [];
        foreach ($request->input('changes') as $ch) {
            $id = (int) $ch['id'];
            $field = (string) $ch['field'];
            $value = $ch['value'] ?? null;
            $lead = Lead::find($id);
            if (! $lead) {
                $results[] = ['id' => $id, 'field' => $field, 'ok' => false, 'error' => 'El lead ya no existe.'];
                continue;
            }
            $error = null;
            if ($field === 'status') {
                if (! is_string($value) || ! isset(Lead::STATUSES[$value])) {
                    $error = 'Elige un estado de la lista.';
                } else {
                    $this->leads->changeStatus($lead, $value);
                }
            } elseif ($field === 'owner_id') {
                $uid = $value === null || $value === '' ? null : (int) $value;
                if ($uid && ! User::whereKey($uid)->exists()) {
                    $error = 'Ese responsable ya no existe.';
                } else {
                    $this->leads->assign($lead, $uid);
                }
            } elseif ($field === 'channel' && AdVisit::supportsChannel()) {
                $value = is_scalar($value) ? (string) $value : '';
                if ($value !== '' && ! isset(TrafficChannel::all()[$value])) {
                    $error = 'Elige una opción de «Llegó por».';
                } else {
                    TrafficChannel::correct($lead, $value);
                    $lead->save();
                }
            } else {
                $error = 'Esta columna no se edita en la hoja: abre la ficha.';
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /**
     * Lote del diseño (M.bulk): {action, ids[]} con action ∈ take (Tomar lead: me asigna), assign (+ user_id; vacío =
     * Sin asignar), close (Cerrar conversación) y tag (+ tag_id o name). Eliminar va por el diálogo (DeleteController).
     */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['take', 'assign', 'close', 'tag'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'name' => ['nullable', 'string', 'max:120'],
        ], [
            'action.in' => 'Acción en lote no válida.',
            'user_id.exists' => 'Ese responsable ya no existe.',
            'tag_id.exists' => 'Esa etiqueta ya no existe.',
        ]);
        $leads = Lead::whereIn('id', $data['ids'])->get();
        $uid = $request->user()?->id;
        $n = $leads->count();
        $one = fn (int $k) => $k . ' ' . ($k === 1 ? 'lead' : 'leads');

        switch ($data['action']) {
            case 'take':
                foreach ($leads as $l) {
                    $this->leads->assign($l, $uid);
                }
                $msg = 'Tomar lead: ' . $one($n) . ' ahora a tu cargo';
                break;
            case 'assign':
                $to = $data['user_id'] ?? null;
                foreach ($leads as $l) {
                    $this->leads->assign($l, $to ? (int) $to : null);
                }
                $who = $to ? LeadRow::userShort(User::find($to)) : 'Sin asignar';
                $msg = 'Asignar responsable: ' . $one($n) . ' → ' . $who;
                break;
            case 'close':
                if (! Lead::supportsInboxClose()) {
                    return response()->json(['message' => 'Cerrar conversación aún no está disponible: falta actualizar la base de datos.'], 422);
                }
                $closed = 0;
                foreach ($leads as $l) {
                    if ($l->inbox_closed_at === null) {
                        $closed++;
                    }
                    $this->leads->closeInbox($l, $uid);
                }
                $msg = 'Cerrar conversación: ' . $one($closed) . ' fuera de la bandeja';
                break;
            default: // tag
                if (! empty($data['tag_id'])) {
                    $tag = Tag::findOrFail($data['tag_id']);
                } else {
                    $name = ContactTags::clean((string) ($data['name'] ?? ''));
                    if ($name === '') {
                        throw ValidationException::withMessages(['name' => 'Escribe o elige una etiqueta.']);
                    }
                    [$tag] = ContactTags::findOrCreate($name);
                }
                foreach ($leads as $l) {
                    $l->tags()->syncWithoutDetaching([$tag->id]);
                }
                $msg = 'Agregar etiqueta «' . $tag->name . '»: ' . $one($n);
        }

        return response()->json(['ok' => true, 'updated' => $n, 'message' => $msg]);
    }

    /** Menú de la fila «Tomar lead»: el usuario queda como responsable (nuevo → contactado). */
    public function take(Request $request, Lead $lead): JsonResponse
    {
        $this->leads->assign($lead, $request->user()?->id);

        return response()->json(['ok' => true, 'id' => $lead->id, 'row' => LeadRow::make($lead->fresh(LeadRow::WITH)),
            'message' => 'Tomaste el lead «' . $lead->display_name . '»']);
    }

    /** KPIs del diseño: Sin atender, 1.ª respuesta (promedio de hoy), Correo y Cerradas. Cada uno filtra (query). */
    public function kpis(): array
    {
        $unatt = Lead::query()->where('status', 'nuevo')->inboxActive()->count();
        $mail = Lead::query()->inbox(Lead::INBOX_CORREO)->count();
        $closed = Lead::query()->inboxClosed()->count();

        $today = Lead::query()->whereNotNull('first_contact_at')->where('first_contact_at', '>=', now()->startOfDay())
            ->get(['created_at', 'first_contact_at']);
        $mins = $today->map(fn ($l) => max(0, $l->created_at ? $l->created_at->diffInMinutes($l->first_contact_at) : 0));
        $avg = $mins->count() ? (int) round($mins->avg()) : null;
        $avgTxt = $avg === null ? '—' : ($avg >= 120 ? round($avg / 60, 1) . ' h' : $avg . ' min');

        return [
            ['key' => 'unatt', 'label' => 'SIN ATENDER', 'value' => $unatt, 'display' => number_format($unatt), 'sub' => 'Esperan respuesta', 'color' => '#b91c1c', 'query' => ['unatt' => '1']],
            ['key' => 'first', 'label' => '1.ª RESPUESTA', 'value' => $avg, 'display' => $avgTxt, 'sub' => 'Promedio de hoy', 'color' => null, 'query' => ['box' => 'entrada', 'closed' => '0']],
            ['key' => 'mail', 'label' => 'CORREO', 'value' => $mail, 'display' => number_format($mail), 'sub' => 'Bandeja de correo', 'color' => '#1d4ed8', 'query' => ['box' => 'correo']],
            ['key' => 'closed', 'label' => 'CERRADAS', 'value' => $closed, 'display' => number_format($closed), 'sub' => 'Fuera de la bandeja', 'color' => '#4b5563', 'query' => ['closed' => '1']],
        ];
    }

    public function columns(): array
    {
        $tones = LeadRow::STATUS_TONES;
        $status = [];
        foreach (Lead::STATUSES as $k => $l) {
            $status[] = ['value' => $k, 'label' => $l, 'tone' => $tones[$k] ?? 'neu'];
        }
        $src = [];
        foreach (Lead::SOURCES as $k => $l) {
            $src[] = ['value' => $k, 'label' => $l];
        }
        $owners = collect(LeadRow::owners())->map(fn ($l, $id) => ['value' => (string) $id, 'label' => $l])->values()->all();

        // Orden y encabezados de M.cols del diseño: CONTACTO, EMPRESA, ORIGEN, ESTADO, RESPONSABLE, ATENCIÓN,
        // ÚLTIMA ACTIVIDAD y CAMPAÑA (oculta).
        $cols = [
            ['key' => 'name', 'label' => 'Contacto', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 220],
            ['key' => 'company', 'label' => 'Empresa', 'type' => 'text', 'width' => 200],
            ['key' => 'src', 'label' => 'Origen', 'type' => 'enum', 'width' => 116, 'labelKey' => 'src_label', 'options' => $src],
            ['key' => 'channel', 'label' => 'Llegó por', 'type' => 'enum', 'editable' => AdVisit::supportsChannel(), 'width' => 140, 'labelKey' => 'channel_label', 'options' => TrafficChannel::options()],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'required' => true, 'width' => 120, 'labelKey' => 'status_label', 'options' => $status],
            ['key' => 'owner_id', 'label' => 'Responsable', 'type' => 'enum', 'editable' => true, 'width' => 140, 'labelKey' => 'owner', 'options' => $owners],
            ['key' => 'pend', 'label' => 'Atención', 'type' => 'text', 'width' => 116],
            ['key' => 'last', 'label' => 'Última actividad', 'type' => 'text', 'width' => 140],
            ['key' => 'camp', 'label' => 'Campaña', 'type' => 'text', 'width' => 170, 'visible' => false],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    /** Filtros del diseño (M.filters): Buscar, Bandeja, Origen, Etiqueta, Conversación y Atención. */
    private function filterDefs(): array
    {
        $src = [];
        foreach (Lead::SOURCES as $k => $l) {
            $src[] = ['value' => $k, 'label' => $l];
        }
        $tags = Tag::query()->whereHas('leads')->orderBy('name')->limit(300)->get(['id', 'name'])
            ->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name])->values()->all();

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar nombre, teléfono o correo'],
            ['key' => 'box', 'label' => 'Bandeja', 'all' => 'Entrada y correo', 'options' => [['value' => 'entrada', 'label' => 'Entrada'], ['value' => 'correo', 'label' => 'Correo']]],
            ['key' => 'src', 'label' => 'Origen', 'all' => 'Todos los orígenes', 'options' => $src, 'prop' => true],
            ['key' => 'channel', 'label' => 'Llegó por', 'all' => 'Llegó por: todos', 'options' => TrafficChannel::options()],
            ['key' => 'tag', 'label' => 'Etiqueta', 'all' => 'Etiqueta: todas', 'options' => $tags],
            ['key' => 'closed', 'label' => 'Conversación', 'all' => 'Abiertas y cerradas', 'options' => [['value' => '0', 'label' => 'Abiertas'], ['value' => '1', 'label' => 'Cerradas']]],
            ['key' => 'unatt', 'label' => 'Atención', 'all' => 'Todas', 'options' => [['value' => '1', 'label' => 'Sin atender']]],
        ];
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return 5000;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, 5000) : self::PER_PAGE_DEFAULT;
    }

    private function can(string $action): bool
    {
        $u = auth()->user();

        return $u && $u->hasPermission('leads-inbox', $action);
    }
}

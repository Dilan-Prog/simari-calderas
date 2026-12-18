<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\LeadQuickReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Respuestas rápidas v2 — Vista general (VentasCRM-leads-inbox--respuestas-rapidas.dc.html, pantalla listado:
 * hoja ALV en formato «Productos», mismo motor que Clientes y Pipelines v2). Datos: App\Models\LeadQuickReply.
 * Columnas del diseño: Botón, Mensaje, Canales, Orden, Estado, Usos (propuesta) y Actualizó (oculta).
 * Usos y Actualizó no tienen fuente hoy (no hay contador ni «quién editó»): se muestran «—».
 * En celda se editan Botón, Orden y Estado; el mensaje y los canales, en la ficha.
 * Lote: Activar / Desactivar (Eliminar va por el diálogo). Menú de fila: Subir / Bajar en el orden.
 */
class QuickReplyListController extends Controller
{
    public const GRID_KEY = 'leads-v2-replies';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;

    /** Nombres de canal del diseño (QR_CH). El modelo dice «WhatsApp Web (QR)»; el diseño, «WhatsApp QR». */
    public const CHANNEL_LABELS = ['wa_api' => 'WhatsApp API', 'wa_qr' => 'WhatsApp QR', 'email' => 'Correo'];

    /** Variables del diseño (QR_VARS) = las que reemplaza LeadQuickReply::fillVars. */
    public const VARS = [
        ['{nombre}', 'Nombre completo guardado del lead («Lic Arturo Keri»)'],
        ['{primer_nombre}', 'Nombre de pila sin título («Arturo»)'],
        ['{empresa}', 'Empresa del lead'],
        ['{negocio}', 'Negocio abierto del lead; con varios, se elige al insertar'],
    ];

    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    public function index(Request $request)
    {
        $all = self::all();
        $kpis = self::kpis($all);

        return view('admin.leads-v2.quick-replies.index', [
            'kpis' => $kpis,
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => self::can('edit'),
                'canCreate' => self::can('edit'),
                'canDelete' => self::can('edit'),
                'supported' => LeadQuickReply::supported(),
                'filters' => $this->filterDefs(),
                'variants' => [
                    ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las respuestas por orden', 'query' => new \stdClass()],
                    ['slug' => 'activas', 'name' => 'Activas', 'desc' => 'Las que hoy aparecen en el compositor', 'query' => ['active' => '1']],
                    ['slug' => 'correo', 'name' => 'Solo correo', 'desc' => 'Aparecen en el compositor de correo', 'query' => ['mail' => '1']],
                    ['slug' => 'inactivas', 'name' => 'Inactivas', 'desc' => 'Guardadas pero ocultas', 'query' => ['active' => '0']],
                ],
                'kpis' => $kpis,
                'urls' => [
                    'data' => route('admin.leads-v2.quick-replies.data'),
                    'save' => route('admin.leads-v2.quick-replies.cells'),
                    'bulk' => route('admin.leads-v2.quick-replies.bulk'),
                    'layouts' => route('admin.leads-v2.quick-replies.layouts.index'),
                    'show' => self::showUrl('__ID__'),
                    'edit' => self::showUrl('__ID__') . '/editar',
                    'reorder' => self::showUrl('__ID__') . '/orden',
                    'create' => route('admin.leads-v2.quick-replies.create'),
                    'classic' => route('admin.leads-inbox.quick-replies.index'),
                    'parent' => self::parentUrl(),
                    'tableExport' => \Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(['q', 'wa', 'mail', 'active']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $all = self::all();
        $rows = $all->map(fn (LeadQuickReply $r) => self::row($r))->values();
        $rows = $this->filter($rows, $request);
        $rows = $this->sort($rows, $request);

        $total = $rows->count();
        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        return response()->json([
            'rows' => $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => [
                'count' => $total,
                'active' => $rows->where('is_active', '1')->count(),
                'mail' => $rows->where('mail', '1')->count(),
            ],
            'kpis' => self::kpis($all),
        ]);
    }

    // ── Forma de una fila (la usan la hoja, la ficha y el diálogo Eliminar) ──────────────

    /** @return Collection<int, LeadQuickReply> */
    public static function all(): Collection
    {
        return LeadQuickReply::supported()
            ? LeadQuickReply::query()->orderBy('sort_order')->orderBy('id')->get()
            : collect();
    }

    public static function row(LeadQuickReply $r): array
    {
        $ch = self::channels($r);
        $body = (string) $r->body;

        return [
            'id' => $r->id,
            'name' => (string) $r->name,
            'label' => (string) $r->name,
            // La hoja compartida pone esta etiqueta en el pie («fila 2 de 8 (…)»).
            'sku' => (string) $r->name,
            'body' => $body,
            'short' => mb_strlen($body) > 70 ? mb_substr($body, 0, 70) . '…' : $body,
            'channels' => $ch,
            'channels_label' => self::channelsText($ch) ?: '—',
            'wa' => in_array('wa_api', $ch, true) || in_array('wa_qr', $ch, true) ? '1' : '0',
            'mail' => in_array('email', $ch, true) ? '1' : '0',
            'sort_order' => (int) $r->sort_order,
            'is_active' => $r->is_active ? '1' : '0',
            'status_label' => $r->is_active ? 'Activa' : 'Inactiva',
            // Sin contador de usos ni «quién la actualizó» en la tabla: «—» (columnas del diseño sin fuente).
            'uses' => '—',
            'updated_by' => '—',
            'updated_label' => $r->updated_at ? self::dateLabel($r->updated_at) : '—',
            'vars' => self::varCount($body),
            'url' => self::showUrl($r->id),
        ];
    }

    /** @return array<int, string> */
    public static function channels(LeadQuickReply $r): array
    {
        return array_values(array_filter((array) $r->channels, fn ($c) => isset(self::CHANNEL_LABELS[$c])));
    }

    public static function channelsText(array $ch): string
    {
        return implode(', ', array_map(fn ($c) => self::CHANNEL_LABELS[$c], array_values(array_filter(array_keys(self::CHANNEL_LABELS), fn ($k) => in_array($k, $ch, true)))));
    }

    public static function varCount(string $body): int
    {
        return preg_match_all('/\{(nombre|primer_nombre|empresa|negocio)\}/u', $body);
    }

    /** KPIs del diseño (M.kpis): ACTIVAS, EN CORREO, INACTIVAS; clic = filtro. */
    public static function kpis(Collection $all): array
    {
        $active = $all->where('is_active', true)->count();
        $mail = $all->filter(fn ($r) => in_array('email', (array) $r->channels, true))->count();
        $inactive = $all->count() - $active;

        return [
            ['key' => 'activas', 'label' => 'ACTIVAS', 'value' => $active, 'display' => number_format($active), 'sub' => 'Aparecen en el compositor', 'color' => '#15803d', 'query' => ['active' => '1']],
            ['key' => 'correo', 'label' => 'EN CORREO', 'value' => $mail, 'display' => number_format($mail), 'sub' => 'Canal Correo', 'color' => '#1d4ed8', 'query' => ['mail' => '1']],
            ['key' => 'inactivas', 'label' => 'INACTIVAS', 'value' => $inactive, 'display' => number_format($inactive), 'sub' => 'Ocultas', 'color' => '#4b5563', 'query' => ['active' => '0']],
        ];
    }

    public static function showUrl($id): string
    {
        return rtrim(route('admin.leads-v2.quick-replies.index'), '/') . '/' . $id;
    }

    /** «Bandeja de Leads» (M.padre): la Vista general v2 si existe y está encendida; si no, la clásica. */
    public static function parentUrl(): string
    {
        if (\Illuminate\Support\Facades\Route::has('admin.leads-v2.index') && \App\Support\SapLeadsUi::enabled()) {
            return route('admin.leads-v2.index');
        }

        return route('admin.leads-inbox.index');
    }

    /** «30/12/2026» (fechas DD/MM/AAAA en todas las pantallas v2). */
    public static function dateLabel($dt): string
    {
        return \App\Support\SapDate::d($dt);
    }

    /** «30/12/2026 14:05» */
    public static function dateTimeLabel($dt): string
    {
        return \App\Support\SapDate::dt($dt);
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    public static function can(string $action): bool
    {
        $u = auth()->user();

        return $u && $u->hasPermission('leads-inbox', $action);
    }

    // ── Filtros, orden y paginación ───────────────────────────────────────────

    private function filter(Collection $rows, Request $request): Collection
    {
        $q = self::norm((string) $request->input('q', ''));
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(self::norm($r['name'] . ' ' . $r['body']), $q));
        }
        foreach (['wa', 'mail', 'active' => 'is_active'] as $param => $key) {
            if (is_int($param)) {
                $param = $key;
            }
            $v = (string) $request->input($param, '');
            if ($v === '1' || $v === '0') {
                $rows = $rows->filter(fn ($r) => $r[$key] === $v);
            }
        }

        // Filtros por columna (cf[key]): enum = lista de valores separada por comas; número = rango; texto = contiene.
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '') {
                continue;
            }
            $col = collect($this->columns())->firstWhere('key', $key);
            if (! $col) {
                continue;
            }
            if ($col['type'] === 'enum') {
                $vals = explode(',', $expr);
                $rows = $rows->filter(fn ($r) => in_array((string) $r[$key], $vals, true));
            } elseif ($col['type'] === 'int') {
                $rows = $rows->filter(fn ($r) => $this->numMatch((float) $r[$key], $expr));
            } else {
                $needle = self::norm($expr);
                $rows = $rows->filter(fn ($r) => str_contains(self::norm((string) ($r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    /** «>10», «<=5», «3» o «2-8». */
    private function numMatch(float $v, string $expr): bool
    {
        $e = str_replace([' ', ','], '', $expr);
        if (preg_match('/^(>=|<=|>|<|=)?(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            $n = (float) $m[2];

            return match ($m[1]) { '>' => $v > $n, '<' => $v < $n, '>=' => $v >= $n, '<=' => $v <= $n, default => abs($v - $n) < 0.005 };
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            return $v >= (float) $m[1] && $v <= (float) $m[2];
        }

        return true;
    }

    private function sort(Collection $rows, Request $request): Collection
    {
        $col = (string) $request->input('sort_col', '');
        $dir = $request->input('sort_dir') === 'desc' ? -1 : 1;
        $keys = ['name' => 'name', 'short' => 'body', 'channels_label' => 'channels_label', 'sort_order' => 'sort_order', 'is_active' => 'status_label'];
        if (! isset($keys[$col])) {
            // Orden del diseño: por «Orden» (sort_order) y luego por id, como el compositor.
            return $rows->sort(fn ($a, $b) => [$a['sort_order'], $a['id']] <=> [$b['sort_order'], $b['id']])->values();
        }
        $key = $keys[$col];

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key];
            $y = $b[$key];
            $c = is_string($x) ? strcmp(self::norm($x), self::norm($y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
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

    // ── Escrituras ────────────────────────────────────────────────────────────

    /**
     * Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ name|sort_order|is_active.
     * Responde 200 con {results:[{id, field, ok, error?}]} como Productos, Clientes y Pipelines.
     */
    public function saveCells(Request $request): JsonResponse
    {
        abort_unless(LeadQuickReply::supported(), 404);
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
            $r = LeadQuickReply::find($id);
            if (! $r) {
                $results[] = ['id' => $id, 'field' => $field, 'ok' => false, 'error' => 'La respuesta rápida ya no existe.'];
                continue;
            }
            $error = null;
            if ($field === 'name') {
                $name = is_scalar($value) ? trim((string) $value) : '';
                if ($name === '') {
                    $error = 'El texto del botón es obligatorio.';
                } elseif (mb_strlen($name) > 60) {
                    $error = 'El texto del botón admite hasta 60 caracteres.';
                } else {
                    $r->update(['name' => $name]);
                }
            } elseif ($field === 'sort_order') {
                $s = is_scalar($value) ? trim((string) $value) : '';
                if (! preg_match('/^\d+$/', $s) || (int) $s > 100000) {
                    $error = 'El orden debe ser un número entero de 0 o más.';
                } else {
                    $r->update(['sort_order' => (int) $s]);
                }
            } elseif ($field === 'is_active') {
                if (! in_array((string) $value, ['0', '1', 'true', 'false'], true)) {
                    $error = 'Elige Activa o Inactiva.';
                } else {
                    $r->update(['is_active' => in_array((string) $value, ['1', 'true'], true)]);
                }
            } else {
                $error = 'Esta columna no se edita en la hoja: cámbiala en la ficha.';
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($x) => $x['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /** Acciones en lote del diseño: Activar / Desactivar ({action, ids[]}). Eliminar va por el diálogo. */
    public function bulk(Request $request): JsonResponse
    {
        abort_unless(LeadQuickReply::supported(), 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida: usa Activar o Desactivar.']);

        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (LeadQuickReply::whereIn('id', $data['ids'])->get() as $r) {
            if ((bool) $r->is_active !== $on) {
                $r->update(['is_active' => $on]);
            }
            $n++;
        }

        return response()->json([
            'ok' => true, 'updated' => $n, 'is_active' => $on,
            'message' => ($on ? 'Activar' : 'Desactivar') . ': ' . $n . ' ' . ($n === 1 ? 'respuesta rápida' : 'respuestas rápidas'),
        ]);
    }

    /** «Subir en el orden» / «Bajar en el orden»: intercambia el orden con la vecina (mismo orden que el compositor). */
    public function reorder(Request $request, LeadQuickReply $reply): JsonResponse
    {
        $data = $request->validate(['dir' => ['required', Rule::in(['up', 'down'])]], ['dir.in' => 'Dirección no válida: usa up o down.']);

        $list = LeadQuickReply::query()->orderBy('sort_order')->orderBy('id')->get()->values();
        $i = $list->search(fn ($r) => $r->id === $reply->id);
        $j = $data['dir'] === 'up' ? $i - 1 : $i + 1;
        if ($i === false || $j < 0 || $j >= $list->count()) {
            return response()->json([
                'ok' => false,
                'message' => '«' . $reply->name . '» ya es la ' . ($data['dir'] === 'up' ? 'primera' : 'última') . ' del compositor.',
            ], 422);
        }

        DB::transaction(function () use ($list, $i, $j) {
            // Con órdenes repetidos se renumera de 10 en 10 antes de intercambiar.
            if ($list->pluck('sort_order')->unique()->count() !== $list->count()) {
                foreach ($list as $k => $r) {
                    $r->sort_order = ($k + 1) * 10;
                    $r->save();
                }
            }
            $a = $list[$i];
            $b = $list[$j];
            [$a->sort_order, $b->sort_order] = [$b->sort_order, $a->sort_order];
            $a->save();
            $b->save();
        });
        $reply->refresh();

        return response()->json([
            'ok' => true, 'id' => $reply->id, 'sort_order' => $reply->sort_order,
            'message' => '«' . $reply->name . '» ' . ($data['dir'] === 'up' ? 'subió' : 'bajó') . ' en el orden (ahora ' . $reply->sort_order . ')',
        ]);
    }

    // ── Definiciones de la hoja ───────────────────────────────────────────────

    public function columns(): array
    {
        // Orden y encabezados de M.cols del diseño. Usos (propuesta) y Actualizó nacen ocultas.
        $cols = [
            ['key' => 'name', 'label' => 'Botón', 'type' => 'text', 'frozen' => true, 'link' => true, 'editable' => true, 'required' => true, 'width' => 200],
            ['key' => 'short', 'label' => 'Mensaje', 'type' => 'text', 'width' => 420],
            ['key' => 'channels_label', 'label' => 'Canales', 'type' => 'text', 'width' => 220],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'int', 'editable' => true, 'required' => true, 'width' => 80, 'mono' => true],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'width' => 96, 'labelKey' => 'status_label',
                'options' => [['value' => '1', 'label' => 'Activa', 'tone' => 'ok'], ['value' => '0', 'label' => 'Inactiva', 'tone' => 'neu']]],
            ['key' => 'uses', 'label' => 'Usos', 'type' => 'text', 'width' => 80, 'visible' => false, 'prop' => true, 'sortable' => false, 'filterable' => false],
            ['key' => 'updated_by', 'label' => 'Actualizó', 'type' => 'text', 'width' => 120, 'visible' => false, 'sortable' => false, 'filterable' => false],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true, 'prop' => false], $cols);
    }

    /** Filtros del diseño (M.filters): Buscar, WhatsApp, Correo y Estado. */
    private function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por botón o texto del mensaje…'],
            ['key' => 'wa', 'label' => 'WhatsApp', 'all' => 'Con y sin WhatsApp', 'options' => [['value' => '1', 'label' => 'Aparece en WhatsApp'], ['value' => '0', 'label' => 'No aparece en WhatsApp']]],
            ['key' => 'mail', 'label' => 'Correo', 'all' => 'Con y sin correo', 'options' => [['value' => '1', 'label' => 'Aparece en correo'], ['value' => '0', 'label' => 'No aparece en correo']]],
            ['key' => 'active', 'label' => 'Estado', 'all' => 'Activas e inactivas', 'options' => [['value' => '1', 'label' => 'Activa'], ['value' => '0', 'label' => 'Inactiva']]],
        ];
    }
}

<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Support\TasksV2\TaskRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ayuda de valores F4 («lupa») de Tareas v2. Misma forma que DealsV2\ValueHelpController ({columns, rows, meta})
 * para que sap-f4.js funcione sin cambios.
 *
 * GET admin.tasks-v2.f4 {entity}:
 *  - users      responsables activos: nombre, puesto (users.position) y carga («N abiertas»).
 *  - related    «Relacionado con»: busca en el servidor (?q=, ?tipo=lead|cliente|negocio|cotizacion) en leads,
 *               clientes, negocios y cotizaciones; id = «clave:id» (lead:12), columnas Tipo y Detalle.
 *  - types, priorities, statuses, reminders  catálogos de Task.
 */
class ValueHelpController extends Controller
{
    /** Filas por tipo de registro en «related» (la búsqueda va al servidor). */
    public const PER_KIND = 15;

    private const META = [
        'users' => ['Seleccionar responsable', ['usuario', 'usuarios'], 'Buscar por nombre o puesto…', '680px'],
        'related' => ['Relacionado con', ['registro', 'registros'], 'Buscar lead, cliente, negocio o cotización…', '860px'],
        'types' => ['Seleccionar tipo', ['tipo', 'tipos'], 'Buscar tipo…', '480px'],
        'priorities' => ['Seleccionar prioridad', ['prioridad', 'prioridades'], 'Buscar…', '480px'],
        'statuses' => ['Seleccionar estado', ['estado', 'estados'], 'Buscar…', '520px'],
        'reminders' => ['Recordatorio', ['opción', 'opciones'], 'Buscar…', '480px'],
    ];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(array_key_exists($entity, self::META), 404);

        $data = match ($entity) {
            'users' => self::users(),
            'related' => self::related((string) $request->query('q', ''), (string) $request->query('tipo', '')),
            'types' => self::simple(Task::TYPES, 'Tipo'),
            'priorities' => self::priorities(),
            'statuses' => self::statuses(),
            'reminders' => self::reminders(),
        };
        [$title, $noun, $ph, $width] = self::META[$entity];
        $data['meta'] = array_filter(array_merge(['title' => $title, 'noun' => $noun, 'placeholder' => $ph, 'width' => $width], $data['meta'] ?? []), fn ($v) => $v !== null);

        return response()->json($data);
    }

    // ---------------------------------------------------------------- responsables

    /** Carga de cada usuario: tareas sin cerrar (y sin borrar) asignadas. */
    public static function openCounts(): array
    {
        return Task::query()->where('status', '!=', 'closed')->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, COUNT(*) c')->groupBy('assigned_to')->pluck('c', 'assigned_to')->map(fn ($c) => (int) $c)->all();
    }

    public static function loadLabel(int $n): string
    {
        return $n . ($n === 1 ? ' abierta' : ' abiertas');
    }

    public static function userRow(User $u, array $counts): array
    {
        $name = trim($u->first_name . ' ' . $u->last_name);
        $role = optional($u->role)->name_role_es ?: optional($u->role)->name_role;
        $position = trim((string) $u->position);
        $n = (int) ($counts[$u->id] ?? 0);

        return [
            'id' => $u->id,
            'label' => $name,
            'name' => $name,
            'position' => $position !== '' ? $position . ($role ? ' · ' . $role : '') : ($role ?: '—'),
            'load' => self::loadLabel($n),
            'open' => $n,
        ];
    }

    private static function users(): array
    {
        $counts = self::openCounts();
        $rows = User::query()->with('role')->where(fn ($w) => $w->where('status', 'active')->orWhereNull('status'))
            ->orderBy('first_name')->orderBy('last_name')->get()
            ->map(fn ($u) => self::userRow($u, $counts))->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Responsable'],
                ['key' => 'position', 'label' => 'Puesto', 'width' => '220px'],
                ['key' => 'load', 'label' => 'Carga', 'type' => 'number', 'width' => '110px'],
            ],
            'rows' => $rows,
            'meta' => ['clearLabel' => 'Sin asignar'],
        ];
    }

    // ---------------------------------------------------------------- relacionado con

    /** Fila F4 de un registro relacionado (también la usa la ficha para pintar el valor actual). */
    public static function relatedRow(string $key, Model $m): array
    {
        $kind = TaskRow::RELATED[$key][1];
        [$label, $detail] = match ($key) {
            'lead' => [
                trim($m->display_name . ($m->contact_company ? ' · ' . $m->contact_company : '')),
                trim(implode(' · ', array_filter([Lead::STATUSES[$m->status] ?? $m->status, $m->contact_email ? null : 'sin correo', $m->source_label]))),
            ],
            'cliente' => [
                TaskRow::customerName($m),
                trim(implode(' · ', array_filter([$m->company ? trim($m->first_name . ' ' . $m->last_name) : null, $m->rfc ? 'RFC ' . $m->rfc : null, $m->email]))),
            ],
            'negocio' => [
                trim(($m->folio ? $m->folio . ' · ' : '') . $m->name),
                trim(implode(' · ', array_filter([$m->stage?->name, '$' . number_format((float) $m->amount, 0)]))),
            ],
            'cotizacion' => [
                trim($m->quote_number . (($n = TaskRow::customerName($m->customer) ?: (string) ($m->guest_company ?: $m->guest_name)) !== '' ? ' · ' . $n : '')),
                trim(Quote::statusLabel((string) $m->status) . ' · $' . number_format((float) $m->total, 0)),
            ],
        };

        return ['id' => $key . ':' . $m->getKey(), 'label' => $label, 'kind' => $kind, 'detail' => $detail, 'record' => $label];
    }

    /** «lead:12» → [clave, modelo] o null si no existe. */
    public static function resolveRelated(?string $value): ?array
    {
        if (! is_string($value) || ! preg_match('/^([a-z]+):(\d+)$/', $value, $m) || ! isset(TaskRow::RELATED[$m[1]])) {
            return null;
        }
        $class = TaskRow::RELATED[$m[1]][0];
        $model = $class::query()->find((int) $m[2]);

        return $model ? [$m[1], $model] : null;
    }

    private static function like(string $token): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token) . '%';
    }

    /** Busca por palabras (todas deben aparecer en alguna de las columnas). */
    private static function search(Builder $q, string $text, array $cols): Builder
    {
        foreach (array_filter(preg_split('/\s+/u', trim($text)) ?: []) as $token) {
            $like = self::like($token);
            $q->where(function ($w) use ($cols, $like) {
                foreach ($cols as $c) {
                    $w->orWhere($c, 'like', $like);
                }
            });
        }

        return $q;
    }

    private static function related(string $q, string $tipo): array
    {
        $kinds = isset(TaskRow::RELATED[$tipo]) ? [$tipo] : array_keys(TaskRow::RELATED);
        $rows = collect();
        $total = 0;
        foreach ($kinds as $key) {
            $query = match ($key) {
                'lead' => self::search(Lead::query(), $q, ['contact_name', 'contact_company', 'contact_email', 'contact_phone', 'contact_whatsapp'])->orderByDesc('last_activity_at'),
                'cliente' => self::search(Customer::query(), $q, ['first_name', 'last_name', 'company', 'email', 'phone', 'rfc'])->orderByRaw("COALESCE(NULLIF(company, ''), first_name)"),
                'negocio' => self::search(Deal::query()->with('stage'), $q, ['folio', 'name', 'company_snapshot', 'contact_snapshot_name'])->latest('id'),
                'cotizacion' => self::search(Quote::query()->with('customer'), $q, ['quote_number', 'guest_name', 'guest_company', 'guest_email'])->latest('id'),
            };
            $total += (clone $query)->count();
            $rows = $rows->concat($query->limit(self::PER_KIND)->get()->map(fn ($m) => self::relatedRow($key, $m)));
        }

        return [
            'columns' => [
                ['key' => 'record', 'label' => 'Registro'],
                ['key' => 'kind', 'label' => 'Tipo', 'width' => '110px'],
                ['key' => 'detail', 'label' => 'Detalle', 'width' => '280px'],
            ],
            'rows' => $rows->values(),
            'meta' => ['total' => $total, 'server_search' => true, 'q' => trim($q) !== '' ? trim($q) : null,
                'clearLabel' => 'Sin registro relacionado', 'hint' => 'Se muestran hasta ' . self::PER_KIND . ' de cada tipo; escribe para afinar.'],
        ];
    }

    // ---------------------------------------------------------------- catálogos

    private static function simple(array $map, string $col): array
    {
        return [
            'columns' => [['key' => 'name', 'label' => $col]],
            'rows' => collect($map)->map(fn ($label, $id) => ['id' => $id, 'label' => $label, 'name' => $label])->values(),
        ];
    }

    private static function priorities(): array
    {
        $dots = ['alta' => '#dc2626', 'media' => '#f59e0b', 'baja' => '#9ca3af'];

        return [
            'columns' => [['key' => 'name', 'label' => 'Prioridad', 'dot' => true]],
            'rows' => collect(['alta', 'media', 'baja'])->map(fn ($k) => ['id' => $k, 'label' => Task::PRIORITIES[$k], 'name' => Task::PRIORITIES[$k], 'dot' => $dots[$k]])->values(),
        ];
    }

    private static function statuses(): array
    {
        $hint = ['closed' => '«Cerrada» equivale a Completar'];

        return [
            'columns' => [['key' => 'name', 'label' => 'Estado', 'dot' => true], ['key' => 'hint', 'label' => '', 'width' => '220px']],
            'rows' => collect(Task::STATUSES)->map(fn ($label, $id) => ['id' => $id, 'label' => $label, 'name' => $label, 'hint' => $hint[$id] ?? ''])->values(),
        ];
    }

    private static function reminders(): array
    {
        return [
            'columns' => [['key' => 'name', 'label' => 'Recordatorio']],
            'rows' => collect(Task::REMINDERS)->map(fn ($r, $id) => ['id' => $id, 'label' => $r[0], 'name' => $r[0]])->values(),
            'meta' => ['clearLabel' => 'Sin recordatorio'],
        ];
    }
}

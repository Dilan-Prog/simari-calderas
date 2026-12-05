<?php

namespace App\Services\Mobile;

use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Consulta de solo lectura de los módulos del panel para la app móvil
 * («Más módulos»). Cada módulo se declara en config/mobile_modules/*.php y
 * su clave es la misma de config/modules.php, así que el permiso
 * `modulo,view` del rol decide quién lo ve.
 *
 * Definición de un módulo (todas las rutas de campo aceptan relaciones con
 * punto, p. ej. `customer.company`, y se resuelven con data_get):
 *
 *   'quotes' => [
 *       'model'  => Quote::class,
 *       'group'  => 'Ventas',                 // agrupa la lista de módulos en la app
 *       'icon'   => 'request_quote',          // MaterialIcons (snake_case)
 *       'label'  => 'Cotizaciones',           // opcional; por defecto config('modules.<key>.name')
 *       'with'   => ['customer'],             // eager load de la lista y el detalle
 *       'where'  => [['status', '!=', 'x']],  // filtros fijos opcionales
 *       'where_null' => ['dismissed_at'], 'where_not_null' => [...],
 *       'has'    => ['items'],             // solo registros con esa relación
 *       'order'  => ['created_at', 'desc'],
 *       'search' => ['folio', 'customer.company'],
 *       'list'   => ['title' => 'folio', 'subtitle' => 'customer.company',
 *                    'status' => 'status', 'amount' => 'total', 'date' => 'created_at'],
 *       'status_labels' => ['draft' => 'Borrador'],
 *       'amount_label' => 'Saldo', 'amount_type' => 'money', // opcionales: por defecto
 *                                  // etiqueta y tipo del campo de `fields` con la clave de list.amount
 *       'fields' => [['key' => 'total', 'label' => 'Total', 'type' => 'money'], ...],
 *       'children' => [['relation' => 'items', 'label' => 'Partidas',
 *                       'title' => 'description', 'subtitle' => 'quantity', 'amount' => 'total',
 *                       'with' => ['product'], 'order' => ['created_at', 'desc'], 'limit' => 30]],
 *   ]
 *
 * En list.title/subtitle se puede dar un arreglo de rutas: se usa la primera
 * con valor (p. ej. ['body', 'type']).
 *
 * Tipos de campo: text, longtext, money, number, date, datetime, bool,
 * status, email, phone, url, image. Solo se exponen los campos declarados.
 */
class ModuleCatalog
{
    public const TYPES = ['text', 'longtext', 'money', 'number', 'date', 'datetime', 'bool', 'status', 'email', 'phone', 'url', 'image'];

    /** @return array<string, array> definiciones válidas indexadas por clave de módulo */
    public function definitions(): array
    {
        $out = [];
        foreach ((array) config('mobile_modules', []) as $group) {
            foreach ((array) $group as $key => $def) {
                if (is_array($def) && isset($def['model']) && class_exists($def['model']) && ModuleCatalogValidator::isAllowed((string) $key)) {
                    $out[$key] = $def;
                }
            }
        }

        return $out;
    }

    public function find(string $key): ?array
    {
        return $this->definitions()[$key] ?? null;
    }

    /**
     * Clave de permiso (fila de config/modules.php) de un módulo: su clave, salvo
     * que la definición declare `'permission' => 'otra-clave'` (p. ej. `goals`
     * usa el permiso `crm-reports`, como el panel).
     */
    public static function permissionKeyFor(string $key, ?array $def): string
    {
        return is_string($def['permission'] ?? null) && $def['permission'] !== '' ? $def['permission'] : $key;
    }

    /**
     * El usuario puede consultar el módulo: `<permiso>,view` y, si es de
     * configuración sensible (ModuleCatalogValidator::FORBIDDEN), además debe
     * estar declarado `admin_only` en mobile_forms y el usuario ser administrador.
     */
    public function canView(User $user, string $key, array $def): bool
    {
        return ModuleCatalogValidator::allowedFor($key, $user)
            && $user->hasPermission(self::permissionKeyFor($key, $def), 'view');
    }

    /** Módulos que el usuario puede consultar, ordenados por grupo y nombre. */
    public function available(User $user): array
    {
        $rows = [];
        foreach ($this->definitions() as $key => $def) {
            if (! $this->canView($user, $key, $def)) {
                continue;
            }
            $rows[] = [
                'key'   => $key,
                'label' => $this->label($key, $def),
                'group' => $def['group'] ?? 'Otros',
                'icon'  => $def['icon'] ?? 'apps',
            ];
        }

        usort($rows, fn ($a, $b) => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        return $rows;
    }

    public function label(string $key, array $def): string
    {
        return $def['label'] ?? config("modules.$key.name") ?? config('modules.' . self::permissionKeyFor($key, $def) . '.name') ?? Str::headline($key);
    }

    public function query(array $def): Builder
    {
        /** @var Model $model */
        $model = new $def['model']();
        $query = $model->newQuery()->with($def['with'] ?? []);

        foreach ($def['where'] ?? [] as $w) {
            count($w) === 2 ? $query->where($w[0], $w[1]) : $query->where($w[0], $w[1], $w[2]);
        }

        foreach ($def['where_null'] ?? [] as $column) {
            $query->whereNull($column);
        }
        foreach ($def['where_not_null'] ?? [] as $column) {
            $query->whereNotNull($column);
        }
        foreach ($def['has'] ?? [] as $relation) {
            $query->has($relation);
        }
        // Scopes locales del modelo (p. ej. 'inboxActive' en Lead), útiles cuando el filtro depende
        // de una columna que puede no existir aún en producción.
        foreach ($def['scopes'] ?? [] as $scope) {
            $query->{$scope}();
        }

        return $query;
    }

    public function paginate(array $def, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = $this->query($def);
        $search = trim((string) $search);

        if ($search !== '' && ! empty($def['search'])) {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function (Builder $q) use ($def, $like, $search) {
                if (ctype_digit($search)) {
                    $q->orWhere($q->getModel()->getQualifiedKeyName(), (int) $search);
                }
                foreach ($def['search'] as $path) {
                    if (str_contains($path, '.')) {
                        $relation = Str::beforeLast($path, '.');
                        $column = Str::afterLast($path, '.');
                        $q->orWhereHas($relation, fn (Builder $r) => $r->where($column, 'like', $like));
                    } else {
                        $q->orWhere($q->getModel()->qualifyColumn($path), 'like', $like);
                    }
                }
            });
        }

        [$column, $direction] = $def['order'] ?? [$query->getModel()->getKeyName(), 'desc'];
        $query->orderBy($query->getModel()->qualifyColumn($column), $direction)
            ->orderBy($query->getModel()->getQualifiedKeyName(), 'desc');

        return $query->paginate($perPage);
    }

    public function findRecord(array $def, int $id): ?Model
    {
        return $this->query($def)->whereKey($id)->first();
    }

    /** Fila de la lista. */
    public function summary(array $def, Model $record): array
    {
        $list = $def['list'] ?? [];
        $status = $this->scalar($this->get($record, $list['status'] ?? null));

        return [
            'id'           => $record->getKey(),
            'title'        => $this->text($this->get($record, $list['title'] ?? null)) ?? ('#' . $record->getKey()),
            'subtitle'     => $this->text($this->get($record, $list['subtitle'] ?? null)),
            'status'       => $status,
            'status_label' => $this->statusLabel($def, $this->get($record, $list['status'] ?? null)),
            'amount'       => $this->number($this->get($record, $list['amount'] ?? null)),
            'amount_label' => $this->amountMeta($def)['label'],
            'amount_type'  => $this->amountMeta($def)['type'],
            'date'         => $this->date($this->get($record, $list['date'] ?? null)),
        ];
    }

    /**
     * Etiqueta y tipo del monto principal (`list.amount`): `amount_label` /
     * `amount_type` del módulo si se declaran; si no, los del campo de `fields`
     * con la misma clave (p. ej. balance → «Saldo», money). Sin campo: money.
     *
     * @return array{label: ?string, type: string}
     */
    private function amountMeta(array $def): array
    {
        $path = $def['list']['amount'] ?? null;
        if ($path === null) {
            return ['label' => null, 'type' => 'money'];
        }
        $field = null;
        foreach ($def['fields'] ?? [] as $f) {
            if (in_array($f['key'] ?? null, (array) $path, true)) {
                $field = $f;
                break;
            }
        }
        $type = $def['amount_type'] ?? ($field['type'] ?? 'money');

        return [
            'label' => $def['amount_label'] ?? ($field['label'] ?? null),
            'type'  => in_array($type, ['money', 'number'], true) ? $type : 'money',
        ];
    }

    /** Detalle: resumen + campos declarados + listas hijas. */
    public function detail(array $def, Model $record): array
    {
        $fields = [];
        foreach ($def['fields'] ?? [] as $f) {
            $type = $f['type'] ?? 'text';
            $raw = $this->get($record, $f['key']);
            $value = $this->value($def, $type, $raw);
            if ($value === null || $value === '') {
                continue;
            }
            $fields[] = ['label' => $f['label'], 'type' => $type, 'value' => $value];
        }

        $children = [];
        foreach ($def['children'] ?? [] as $c) {
            $rel = $record->{$c['relation']}()->with($c['with'] ?? []);
            if (isset($c['order'])) {
                $rel->reorder()->orderBy($rel->getRelated()->qualifyColumn($c['order'][0]), $c['order'][1] ?? 'asc');
            }
            $items = $rel->limit($c['limit'] ?? 100)->get();
            if ($items->isEmpty()) {
                continue;
            }
            $children[] = [
                'label' => $c['label'],
                'items' => $items->map(fn (Model $item) => [
                    'title'    => $this->text($this->get($item, $c['title'] ?? null)) ?? ('#' . $item->getKey()),
                    'subtitle' => isset($c['status_labels'])
                        ? $this->statusLabel(['status_labels' => $c['status_labels']], $this->get($item, $c['subtitle'] ?? null))
                        : $this->text($this->get($item, $c['subtitle'] ?? null)),
                    'amount'   => $this->number($this->get($item, $c['amount'] ?? null)),
                ])->values()->all(),
            ];
        }

        return $this->summary($def, $record) + ['fields' => $fields, 'children' => $children];
    }

    // ── Valores ─────────────────────────────────────────────────────────────

    private function get(Model $record, string|array|null $path): mixed
    {
        foreach ((array) $path as $p) {
            $v = data_get($record, $p);
            if ($v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    private function value(array $def, string $type, mixed $raw): mixed
    {
        return match ($type) {
            'money', 'number' => $this->number($raw),
            'bool'            => $raw === null ? null : (bool) $this->scalar($raw),
            'date', 'datetime' => $this->date($raw),
            'status'          => $this->statusLabel($def, $raw),
            'image'           => $this->imageUrl($raw),
            default           => $this->text($raw),
        };
    }

    private function scalar(mixed $v): mixed
    {
        if ($v instanceof BackedEnum) {
            return $v->value;
        }
        if ($v instanceof UnitEnum) {
            return $v->name;
        }

        return is_scalar($v) ? $v : null;
    }

    private function text(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d H:i');
        }
        if ($v instanceof UnitEnum) {
            return method_exists($v, 'label') ? (string) $v->label() : (string) $this->scalar($v);
        }
        if (is_array($v)) {
            $v = implode(', ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v)));
        }
        if (! is_scalar($v)) {
            return null;
        }
        $s = trim(strip_tags((string) $v));

        return $s === '' ? null : Str::limit($s, 5000);
    }

    private function number(mixed $v): ?float
    {
        $v = $this->scalar($v);

        return is_numeric($v) ? (float) $v : null;
    }

    private function date(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format(DATE_ATOM);
        }
        if (is_string($v) && $v !== '' && strtotime($v) !== false) {
            return date(DATE_ATOM, strtotime($v));
        }

        return null;
    }

    private function statusLabel(array $def, mixed $raw): ?string
    {
        if ($raw instanceof UnitEnum && method_exists($raw, 'label')) {
            return (string) $raw->label();
        }
        $v = $this->scalar($raw);
        if ($v === null || $v === '') {
            return null;
        }
        if (is_bool($v)) {
            return $def['status_labels'][$v ? 1 : 0] ?? ($v ? 'Sí' : 'No');
        }

        return $def['status_labels'][(string) $v] ?? Str::ucfirst(str_replace(['_', '-'], ' ', (string) $v));
    }

    private function imageUrl(mixed $v): ?string
    {
        $s = $this->text($v);
        if (! $s) {
            return null;
        }
        if (preg_match('#^https?://#i', $s)) {
            return $s;
        }

        return Storage::disk('public')->url(ltrim(preg_replace('#^/?storage/#', '', $s), '/'));
    }
}

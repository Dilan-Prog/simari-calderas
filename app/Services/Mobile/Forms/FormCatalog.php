<?php

namespace App\Services\Mobile\Forms;

use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use UnitEnum;

/**
 * Opciones de un campo `relation` (GET /modulos/{m}/catalogo/{campo}).
 *
 * `source` admite tres formas:
 *  - Modelo: ['model' => Customer::class, 'label' => ['company', 'first_name'] | '{first_name} {last_name}',
 *             'subtitle' => 'email', 'search' => ['company', 'contact.email'], 'value' => 'id',
 *             'where' => [['status', '=', 'active']], 'where_null' => [...], 'where_not_null' => [...],
 *             'with' => [...], 'order' => ['company', 'asc']]
 *    `label`/`subtitle` como arreglo = el primero con valor; como texto con `{col}` = plantilla.
 *  - Callback: ['callback' => [Clase::class, 'metodo']] → recibe un arreglo
 *    ['q', 'page', 'per_page', 'ids', 'user', 'module', 'field'] y devuelve una lista de
 *    {value,label,subtitle} (el motor filtra y pagina), un Builder/paginador de modelos
 *    (se usan label/subtitle/value del source) o ['data' => [...], 'last_page' => n].
 *  - Config: ['options_from' => 'clave.de.config'] (mismo formato que `options` de select).
 *
 * Catálogos dependientes (`filter_by_record` / `filter_by_field` dentro del source,
 * ver FieldDependencies): se acotan con el registro (`record_id`) y con los valores
 * de otros campos (`depends[campo]`). El callback recibe además 'record' y 'depends'.
 *
 * Un campo select/multiselect también se puede consultar aquí (sus `options`).
 */
class FormCatalog
{
    public const PER_PAGE = 50;

    /**
     * @param  Model|null  $record   registro sobre el que se edita / ejecuta la acción (`record_id`)
     * @param  array       $depends  valores de los campos de los que depende (`depends[campo]=valor`)
     */
    public function options(string $module, array $field, User $user, ?string $q, int $page, array $ids, ?Model $record = null, array $depends = []): array
    {
        $q = trim((string) $q);
        $page = max(1, $page);
        $source = (array) ($field['source'] ?? []);
        $ids = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : null, $ids), fn ($v) => $v !== null && $v !== ''));

        if (! empty($source['callback'])) {
            return $this->fromCallback($module, $field, $source, $user, $q, $page, $ids, $record, $depends);
        }
        if (! empty($source['model'])) {
            return $this->fromModel($source, $q, $page, $ids, $record, $depends);
        }
        if (! empty($source['options_from'])) {
            return $this->fromList(FormRegistry::normalizeOptions(config($source['options_from'], [])), $q, $page, $ids);
        }
        if (in_array($field['type'] ?? null, ['select', 'multiselect'], true)) {
            return $this->fromList(FormRegistry::normalizeOptions($field['options'] ?? []), $q, $page, $ids);
        }

        throw new InvalidArgumentException('El campo no tiene catálogo.');
    }

    // ── Modelo ──────────────────────────────────────────────────────────────

    /**
     * Valores (de `$values`) que cumplen los filtros de dependencia del campo
     * (no los `where` fijos: un cambio de estado lo decide el adaptador). Lo usa
     * FieldDependencies::validate al escribir.
     */
    public function dependentValues(string $module, array $field, User $user, array $values, ?Model $record, array $depends): array
    {
        $source = (array) ($field['source'] ?? []);
        if (! empty($source['callback'])) {
            $res = $this->fromCallback($module, $field, $source, $user, '', 1, $values, $record, $depends);

            return array_map(fn ($o) => (string) ($o['value'] ?? ''), $res['data']);
        }
        if (empty($source['model'])) {
            return $values;
        }
        /** @var Model $model */
        $model = new $source['model']();
        $valueColumn = $source['value'] ?? $model->getKeyName();
        $query = $model->newQuery()->whereIn($model->qualifyColumn($valueColumn), $values);
        if (! FieldDependencies::applyToQuery($query, $source, $record, $depends)) {
            return [];
        }

        return $query->pluck($model->qualifyColumn($valueColumn))->map(fn ($v) => (string) $v)->all();
    }

    private function fromModel(array $source, string $q, int $page, array $ids, ?Model $record = null, array $depends = []): array
    {
        /** @var Model $model */
        $model = new $source['model']();
        $query = $model->newQuery()->with($source['with'] ?? []);
        $valueColumn = $source['value'] ?? $model->getKeyName();

        if ($ids) {
            // Resolver etiquetas de valores ya elegidos: sin los filtros `where`
            // (p. ej. un cliente que ya está inactivo sigue mostrando su nombre).
            $items = $query->whereIn($model->qualifyColumn($valueColumn), $ids)->limit(self::PER_PAGE * 4)->get();

            return $this->result($items->map(fn (Model $m) => $this->item($m, $source, $valueColumn))->values()->all(), 1, 1);
        }

        $this->applyFilters($query, $source);
        if (! FieldDependencies::applyToQuery($query, $source, $record, $depends)) {
            return $this->result([], 1, 1); // falta elegir el campo del que depende
        }
        $this->applySearch($query, $source, $q);

        [$column, $direction] = $source['order'] ?? [$this->firstColumn($source['label'] ?? null) ?? $model->getKeyName(), 'asc'];
        $query->orderBy($model->qualifyColumn($column), $direction)->orderBy($model->getQualifiedKeyName());

        return $this->fromPaginator($query->paginate(self::PER_PAGE, ['*'], 'page', $page), $source, $valueColumn);
    }

    private function fromPaginator(LengthAwarePaginator $paginator, array $source, string $valueColumn): array
    {
        $items = $paginator->getCollection()->map(fn ($m) => $m instanceof Model ? $this->item($m, $source, $valueColumn) : (array) $m)->values()->all();

        return $this->result($items, $paginator->currentPage(), $paginator->lastPage());
    }

    public function applyFilters(Builder $query, array $source): void
    {
        foreach ($source['where'] ?? [] as $w) {
            if (count($w) === 2) {
                is_array($w[1]) ? $query->whereIn($w[0], $w[1]) : $query->where($w[0], $w[1]);
            } else {
                strtolower((string) $w[1]) === 'in' ? $query->whereIn($w[0], (array) $w[2]) : $query->where($w[0], $w[1], $w[2]);
            }
        }
        foreach ($source['where_null'] ?? [] as $column) {
            $query->whereNull($column);
        }
        foreach ($source['where_not_null'] ?? [] as $column) {
            $query->whereNotNull($column);
        }
    }

    private function applySearch(Builder $query, array $source, string $q): void
    {
        if ($q === '') {
            return;
        }
        $columns = $source['search'] ?? array_values(array_filter(array_map([$this, 'firstColumn'], [$source['label'] ?? null])));
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $query->where(function (Builder $w) use ($columns, $like, $q) {
            if (ctype_digit($q)) {
                $w->orWhere($w->getModel()->getQualifiedKeyName(), (int) $q);
            }
            foreach ((array) $columns as $path) {
                if (str_contains($path, '.')) {
                    $relation = Str::beforeLast($path, '.');
                    $column = Str::afterLast($path, '.');
                    $w->orWhereHas($relation, fn (Builder $r) => $r->where($column, 'like', $like));
                } else {
                    $w->orWhere($w->getModel()->qualifyColumn($path), 'like', $like);
                }
            }
        });
    }

    private function item(Model $m, array $source, string $valueColumn): array
    {
        $value = $m->getAttribute($valueColumn);

        return [
            'value'    => is_numeric($value) && (string) (int) $value === (string) $value ? (int) $value : $value,
            'label'    => $this->text($m, $source['label'] ?? null) ?? ('#' . $m->getKey()),
            'subtitle' => $this->text($m, $source['subtitle'] ?? null),
        ];
    }

    /** Arreglo = primera ruta con valor; texto con `{ruta}` = plantilla; texto = ruta. */
    private function text(Model $m, string|array|null $spec): ?string
    {
        if ($spec === null) {
            return null;
        }
        if (is_string($spec) && str_contains($spec, '{')) {
            $s = preg_replace_callback('/\{([A-Za-z0-9_.]+)\}/', fn ($x) => (string) ($this->scalar(data_get($m, $x[1])) ?? ''), $spec);
            $s = trim(preg_replace('/\s+/', ' ', $s));

            return $s === '' ? null : $s;
        }
        foreach ((array) $spec as $path) {
            $v = $this->scalar(data_get($m, $path));
            if ($v !== null && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }

        return null;
    }

    private function scalar(mixed $v): mixed
    {
        if ($v instanceof UnitEnum) {
            return method_exists($v, 'label') ? $v->label() : ($v instanceof BackedEnum ? $v->value : $v->name);
        }
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        return is_scalar($v) ? $v : null;
    }

    private function firstColumn(string|array|null $spec): ?string
    {
        if ($spec === null) {
            return null;
        }
        if (is_string($spec) && str_contains($spec, '{')) {
            return preg_match('/\{([A-Za-z0-9_]+)\}/', $spec, $m) ? $m[1] : null;
        }
        foreach ((array) $spec as $path) {
            if (! str_contains($path, '.')) {
                return $path;
            }
        }

        return null;
    }

    // ── Callback y listas ───────────────────────────────────────────────────

    private function fromCallback(string $module, array $field, array $source, User $user, string $q, int $page, array $ids, ?Model $record = null, array $depends = []): array
    {
        [$class, $method] = $source['callback'];
        $args = ['q' => $q, 'page' => $page, 'per_page' => self::PER_PAGE, 'ids' => $ids, 'user' => $user, 'module' => $module,
                 'field' => $field, 'record' => $record, 'depends' => $depends];
        $res = (new \ReflectionMethod($class, $method))->isStatic() ? $class::$method($args) : app($class)->{$method}($args);

        if ($res instanceof Builder) {
            $res = $res->paginate(self::PER_PAGE, ['*'], 'page', $page);
        }
        if ($res instanceof LengthAwarePaginator) {
            return $this->fromPaginator($res, $source, $source['value'] ?? 'id');
        }
        if (is_array($res) && array_key_exists('data', $res)) {
            return $this->result(array_values((array) $res['data']), (int) ($res['current_page'] ?? $page), (int) ($res['last_page'] ?? $page));
        }

        return $this->fromList(FormRegistry::normalizeOptions($res), $q, $page, $ids);
    }

    private function fromList(array $options, string $q, int $page, array $ids): array
    {
        $items = array_map(fn ($o) => ['value' => $o['value'], 'label' => (string) $o['label'], 'subtitle' => $o['subtitle'] ?? null], $options);
        if ($ids) {
            $items = array_values(array_filter($items, fn ($o) => in_array((string) $o['value'], $ids, true)));

            return $this->result($items, 1, 1);
        }
        if ($q !== '') {
            $needle = Str::lower(Str::ascii($q));
            $items = array_values(array_filter($items, fn ($o) => str_contains(Str::lower(Str::ascii($o['label'] . ' ' . $o['value'] . ' ' . ($o['subtitle'] ?? ''))), $needle)));
        }
        $last = max(1, (int) ceil(count($items) / self::PER_PAGE));

        return $this->result(array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE), min($page, $last), $last);
    }

    private function result(array $items, int $current, int $last): array
    {
        return ['data' => $items, 'meta' => ['current_page' => $current, 'last_page' => max(1, $last), 'per_page' => self::PER_PAGE]];
    }
}

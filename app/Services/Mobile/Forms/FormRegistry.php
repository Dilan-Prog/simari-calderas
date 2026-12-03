<?php

namespace App\Services\Mobile\Forms;

use App\Models\User;
use App\Services\Mobile\ModuleCatalog;
use App\Services\Mobile\ModuleCatalogValidator;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Registro de los módulos escribibles de la app móvil (config/mobile_forms/*.php).
 * Contrato: docs/api-movil-escrituras.md.
 *
 * - Junta todos los grupos de config('mobile_forms') en un solo mapa por clave.
 * - Copia `model` de config/mobile_modules cuando la definición no lo trae.
 * - Resuelve `options_from` (clave de config) y `options` como clase de enum en
 *   `options` [{value,label}] antes de entregar la definición al adaptador, así
 *   FieldRules valida contra los valores reales.
 * - Decide permisos: `admin_only`, `<modulo>,view` + el permiso de la operación.
 * - Arma el esquema público (sin `source` interno de los campos relation).
 */
class FormRegistry
{
    public const FIELD_TYPES = [
        'text', 'longtext', 'email', 'phone', 'url', 'number', 'integer', 'money', 'percent',
        'date', 'time', 'datetime', 'bool', 'select', 'multiselect', 'relation', 'lines',
        'photo', 'photos', 'file', 'signature', 'secret', 'color', 'tags', 'keyvalue',
    ];

    public const OFFLINE_MODES = ['full', 'validate', 'online'];

    public const OPERATIONS = ['create', 'update', 'delete'];

    /** Permiso del rol que exige cada operación (además de `view`). */
    public const OPERATION_PERMISSION = ['create' => 'create', 'update' => 'edit', 'delete' => 'delete'];

    /** Acciones de permiso válidas (las de permissions:sync). */
    public const PERMISSION_ACTIONS = ['view', 'create', 'edit', 'delete', 'log'];

    /** Llaves internas de un campo que nunca se mandan a la app. */
    private const INTERNAL_FIELD_KEYS = ['source', 'options_from', 'rules'];

    /** Llaves internas de la definición del módulo. */
    private const INTERNAL_MODULE_KEYS = ['adapter', 'model', '_group'];

    private ?array $resolved = null;

    public function __construct(private readonly ModuleCatalog $catalog)
    {
    }

    // ── Definiciones ────────────────────────────────────────────────────────

    /**
     * Definiciones tal cual vienen de config (con `_group` y `model` completado),
     * incluidas las inválidas. Las usa el comando mobile:forms-check.
     *
     * @return array<int, array{key:string, group:string, def:array}>
     */
    public function rawEntries(): array
    {
        $out = [];
        foreach ((array) config('mobile_forms', []) as $group => $defs) {
            foreach ((array) $defs as $key => $def) {
                if (! is_array($def)) {
                    continue;
                }
                $def['_group'] = (string) $group;
                $def['model'] ??= $this->catalog->find((string) $key)['model'] ?? null;
                $out[] = ['key' => (string) $key, 'group' => (string) $group, 'def' => $def];
            }
        }

        return $out;
    }

    /** @return array<string, array> definiciones utilizables, indexadas por clave */
    public function definitions(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $out = [];
        foreach ($this->rawEntries() as $entry) {
            ['key' => $key, 'def' => $def] = $entry;
            if (isset($out[$key])) {
                continue; // repetido: gana el primero (mobile:forms-check lo reporta)
            }
            if (empty($def['adapter']) || ! class_exists($def['adapter'])) {
                continue;
            }
            if (empty($def['model']) || ! class_exists($def['model'])) {
                continue;
            }
            if (in_array($key, ModuleCatalogValidator::FORBIDDEN, true) && empty($def['admin_only'])) {
                continue; // configuración sensible: solo con admin_only
            }
            $def['fields'] = $this->resolveFields((array) ($def['fields'] ?? []));
            foreach ((array) ($def['actions'] ?? []) as $a => $action) {
                if (is_array($action)) {
                    $def['actions'][$a]['fields'] = $this->resolveFields((array) ($action['fields'] ?? []));
                }
            }
            $out[$key] = $def;
        }

        return $this->resolved = $out;
    }

    public function find(string $key): ?array
    {
        return $this->definitions()[$key] ?? null;
    }

    /** Definición de lectura (config/mobile_modules) del mismo módulo, si existe y usa el mismo modelo. */
    public function readDefinition(string $key, ?array $def = null): ?array
    {
        $read = $this->catalog->find($key);
        if (! $read) {
            return null;
        }
        if ($def && ! empty($def['model']) && ltrim($read['model'], '\\') !== ltrim($def['model'], '\\')) {
            return null;
        }

        return $read;
    }

    public function label(string $key, array $def): string
    {
        $read = $this->readDefinition($key, $def);

        return $def['label'] ?? ($read ? $this->catalog->label($key, $read) : (config("modules.$key.name") ?? Str::headline($key)));
    }

    public function adapter(string $key, ?array $def = null): ModuleFormAdapter
    {
        $def ??= $this->find($key);
        if (! $def) {
            abort(404, 'Módulo no disponible en la app.');
        }
        /** @var ModuleFormAdapter $adapter */
        $adapter = app($def['adapter']);

        return $adapter->setDefinition($key, $def);
    }

    // ── Operaciones y permisos ──────────────────────────────────────────────

    /** Operación normalizada (`['offline' => ...] + resto`) o null si no existe. */
    public function operation(array $def, string $op): ?array
    {
        $o = $def[$op] ?? null;
        if ($o === null || $o === false) {
            return null;
        }
        $o = is_array($o) ? $o : [];
        $o['offline'] = $this->offlineMode($def, $o);

        return $o;
    }

    public function action(array $def, string $action): ?array
    {
        $a = $def['actions'][$action] ?? null;
        if (! is_array($a)) {
            return null;
        }
        $a['permission'] = (string) ($a['permission'] ?? 'edit');
        $a['offline'] = $this->offlineMode($def, $a);

        return $a;
    }

    /** @return array<string, array> acciones normalizadas por clave */
    public function actions(array $def): array
    {
        $out = [];
        foreach (array_keys((array) ($def['actions'] ?? [])) as $a) {
            if ($action = $this->action($def, (string) $a)) {
                $out[(string) $a] = $action;
            }
        }

        return $out;
    }

    private function offlineMode(array $def, array $op): string
    {
        if (! empty($def['online_only'])) {
            return 'online';
        }
        $mode = $op['offline'] ?? 'online';

        return in_array($mode, self::OFFLINE_MODES, true) ? $mode : 'online';
    }

    /**
     * Permiso [módulo, acción] que exige una operación. En acciones y también en
     * create/update/delete, `permission` puede ser `edit` (del mismo módulo) o
     * `otro-modulo,accion`; sin `permission`, la operación usa el estándar
     * (create → create, update → edit, delete → delete) y la acción `edit`.
     *
     * @return array{0:string, 1:string}
     */
    public function permissionFor(string $key, array $def, string $op, ?string $action = null): array
    {
        if ($op === 'action') {
            $perm = (string) ($this->action($def, (string) $action)['permission'] ?? 'edit');
        } else {
            $o = $def[$op] ?? null;
            $perm = (string) ((is_array($o) ? ($o['permission'] ?? null) : null) ?? (self::OPERATION_PERMISSION[$op] ?? $op));
        }
        if (str_contains($perm, ',')) {
            [$m, $p] = array_map('trim', explode(',', $perm, 2));

            return [$m, $p];
        }

        return [$this->permissionKey($key, $def), $perm];
    }

    /**
     * Si el motor compara `base_version` antes de llamar al adaptador (§ 2):
     * `check_version` explícito en la operación/acción manda (false = nunca, el
     * adaptador revalida; true = siempre); si no, se compara en modo `validate` o
     * cuando el adaptador declara `$alwaysCheckVersion = true`.
     */
    public function checksVersion(array $def, string $op, ?string $action = null, ?ModuleFormAdapter $adapter = null): bool
    {
        $o = $op === 'action' ? $this->action($def, (string) $action) : $this->operation($def, $op);
        if (! $o || $op === 'create') {
            return false;
        }
        if (array_key_exists('check_version', $o) && $o['check_version'] !== null) {
            return (bool) $o['check_version'];
        }
        if ($o['offline'] === 'validate') {
            return true;
        }
        if ($adapter) {
            return property_exists($adapter, 'alwaysCheckVersion') && $adapter->alwaysCheckVersion;
        }
        $class = $def['adapter'] ?? null;

        return $class && class_exists($class)
            && (bool) ((new \ReflectionClass($class))->getDefaultProperties()['alwaysCheckVersion'] ?? false);
    }

    /**
     * Las operaciones `full` buscan el registro SIN los filtros de lectura de
     * config/mobile_modules (`where`, `where_null`, `has`…): un reenvío de la Bandeja
     * sobre un registro que ya salió de la lista (p. ej. un carrito ya descartado)
     * llega al adaptador, que decide ignorarlo en silencio, en vez de dar 404.
     */
    public function findsUnfiltered(array $def, string $op, ?string $action = null): bool
    {
        $o = $op === 'action' ? $this->action($def, (string) $action) : $this->operation($def, $op);

        return ($o['offline'] ?? null) === 'full';
    }

    /**
     * Clave de permiso del módulo (fila de config/modules.php): la clave del
     * módulo, salvo que la definición (mobile_forms o mobile_modules) declare
     * `'permission' => 'otra-clave'` a nivel de módulo (p. ej. `goals` usa
     * `crm-reports`, igual que el panel).
     */
    public function permissionKey(string $key, ?array $def = null): string
    {
        $perm = is_string($def['permission'] ?? null) ? $def['permission'] : null;

        return $perm ?? ModuleCatalog::permissionKeyFor($key, $this->catalog->find($key));
    }

    /** Puede ver el módulo escribible (admin_only + `<modulo>,view`). */
    public function canAccess(User $user, string $key, array $def): bool
    {
        if (! empty($def['admin_only']) && ! $user->isAdmin()) {
            return false;
        }

        return $user->hasPermission($this->permissionKey($key, $def), 'view');
    }

    /** Puede ejecutar la operación (existe, admin_only, view y su permiso). */
    public function can(User $user, string $key, array $def, string $op, ?string $action = null): bool
    {
        if ($op === 'action' ? ! $this->action($def, (string) $action) : ! $this->operation($def, $op)) {
            return false;
        }
        if (! $this->canAccess($user, $key, $def)) {
            return false;
        }
        [$module, $perm] = $this->permissionFor($key, $def, $op, $action);

        return $user->hasPermission($module, $perm);
    }

    /**
     * Revisa el acceso y devuelve la definición. 404 si el módulo (o la operación)
     * no existe en la app; 403 sin permiso.
     */
    public function authorize(User $user, string $key, ?string $op = null, ?string $action = null): array
    {
        $def = $this->find($key);
        abort_if(! $def, 404, 'Módulo no disponible en la app.');

        if (! empty($def['admin_only']) && ! $user->isAdmin()) {
            abort(403, 'Solo un administrador puede modificar este módulo.');
        }
        abort_if(! $user->hasPermission($this->permissionKey($key, $def), 'view'), 403, 'No tienes permiso para acceder a este módulo.');

        if ($op === null) {
            return $def;
        }
        if ($op === 'action') {
            abort_if(! $this->action($def, (string) $action), 404, 'Acción no disponible en la app.');
        } else {
            abort_if(! $this->operation($def, $op), 404, 'Operación no disponible en la app.');
        }
        [$module, $perm] = $this->permissionFor($key, $def, $op, $action);
        abort_if(! $user->hasPermission($module, $perm), 403, 'No tienes permiso para realizar esta operación.');

        return $def;
    }

    // ── Registros y versión ─────────────────────────────────────────────────

    /**
     * Busca el registro respetando los filtros fijos de config/mobile_modules
     * (si el módulo tiene vista de lectura). Lanza ModelNotFoundException.
     */
    public function findRecord(string $key, array $def, int|string $id, bool $lock = false, bool $unfiltered = false): Model
    {
        $read = $unfiltered ? null : $this->readDefinition($key, $def);
        $query = $read ? $this->catalog->query($read) : (new $def['model']())->newQuery();
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->whereKey($id)->firstOrFail();
    }

    /** `updated_at` ISO 8601 del registro (null si el modelo no lo tiene). */
    public function version(Model $record): ?string
    {
        $column = $record->usesTimestamps() ? $record->getUpdatedAtColumn() : null;
        if (! $column) {
            return null;
        }
        $value = $record->getAttribute($column);
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->toIso8601String();
    }

    /** Compara `base_version` con `updated_at` a nivel de segundos (independiente de zona). */
    public function versionMatches(?string $baseVersion, Model $record): bool
    {
        $current = $this->version($record);
        if ($baseVersion === null || $current === null) {
            return true;
        }
        try {
            return Carbon::parse($baseVersion)->getTimestamp() === Carbon::parse($current)->getTimestamp();
        } catch (Throwable) {
            return false;
        }
    }

    /** Valores del registro para `visible_when` (atributos + values() del adaptador). */
    public function stateValues(ModuleFormAdapter $adapter, Model $record): array
    {
        return array_merge($record->attributesToArray(), $adapter->values($record));
    }

    /** `visible_when` => ['campo' => [valores]]: todas las condiciones deben cumplirse. */
    public static function matchesVisibleWhen(?array $conditions, array $values): bool
    {
        foreach ((array) $conditions as $field => $allowed) {
            $current = self::comparable(data_get($values, $field));
            $allowed = array_map([self::class, 'comparable'], (array) $allowed);
            if (! in_array($current, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    private static function comparable(mixed $v): ?string
    {
        if ($v instanceof BackedEnum) {
            $v = $v->value;
        } elseif ($v instanceof UnitEnum) {
            $v = $v->name;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        return $v === null ? null : (is_scalar($v) ? (string) $v : json_encode($v));
    }

    // ── Campos y opciones ───────────────────────────────────────────────────

    /** Resuelve options_from / enum en `options` [{value,label}] (recursivo en lines). */
    public function resolveFields(array $fields): array
    {
        foreach ($fields as $i => $field) {
            if (! is_array($field)) {
                continue;
            }
            $type = $field['type'] ?? 'text';
            if (in_array($type, ['select', 'multiselect'], true)) {
                $fields[$i]['options'] = $this->resolveOptions($field);
            }
            if ($type === 'lines') {
                $fields[$i]['fields'] = $this->resolveFields((array) ($field['fields'] ?? []));
            }
        }

        return $fields;
    }

    /**
     * Opciones de un select: `options` (lista {value,label}, mapa valor => etiqueta,
     * lista de textos o clase de enum) u `options_from` (clave de config con
     * cualquiera de esos formatos).
     *
     * @return array<int, array{value:mixed, label:string}>
     */
    public function resolveOptions(array $field): array
    {
        $raw = $field['options'] ?? null;
        if ($raw === null && ! empty($field['options_from'])) {
            $raw = config($field['options_from'], []);
        }

        return self::normalizeOptions($raw);
    }

    public static function normalizeOptions(mixed $raw): array
    {
        if (is_string($raw) && enum_exists($raw)) {
            return array_map(fn (UnitEnum $case) => [
                'value' => $case instanceof BackedEnum ? $case->value : $case->name,
                'label' => method_exists($case, 'label') ? (string) $case->label() : Str::headline($case->name),
            ], $raw::cases());
        }

        $out = [];
        $isList = is_array($raw) && array_is_list($raw);
        foreach ((array) $raw as $k => $v) {
            if (is_array($v) && array_key_exists('value', $v)) {
                $out[] = ['value' => $v['value'], 'label' => (string) ($v['label'] ?? $v['value'])] + array_diff_key($v, ['value' => 1, 'label' => 1]);
            } elseif (is_array($v)) {
                $out[] = ['value' => $k, 'label' => (string) ($v['label'] ?? $v['name'] ?? $k)];
            } elseif ($isList) {
                $out[] = ['value' => $v, 'label' => (string) $v];
            } else {
                $out[] = ['value' => $k, 'label' => (string) $v];
            }
        }

        return $out;
    }

    /**
     * Campo por ruta: `campo`, `lineas.subcampo`, `accion.campo` o
     * `accion.lineas.subcampo` (campos del diálogo de una acción).
     */
    public function resolveField(array $def, string $path): ?array
    {
        $parts = explode('.', $path);
        $found = $this->fieldIn((array) ($def['fields'] ?? []), $parts);
        if ($found) {
            return $found;
        }
        if (count($parts) > 1 && isset($def['actions'][$parts[0]]) && is_array($def['actions'][$parts[0]])) {
            return $this->fieldIn((array) ($def['actions'][$parts[0]]['fields'] ?? []), array_slice($parts, 1));
        }

        return null;
    }

    private function fieldIn(array $fields, array $parts): ?array
    {
        $head = array_shift($parts);
        foreach ($fields as $field) {
            if (! is_array($field) || ($field['key'] ?? null) !== $head) {
                continue;
            }
            if (! $parts) {
                return $field;
            }
            if (($field['type'] ?? null) === 'lines') {
                return $this->fieldIn((array) ($field['fields'] ?? []), $parts);
            }
        }

        return null;
    }

    // ── Esquema público ─────────────────────────────────────────────────────

    /**
     * Esquema que se manda a la app (igual para todos los usuarios, sin permisos).
     * `schema_version` = hash estable de este arreglo.
     */
    public function schema(string $key, array $def): array
    {
        $schema = [
            'key'         => $key,
            'label'       => $this->label($key, $def),
            'online_only' => ! empty($def['online_only']),
            'admin_only'  => ! empty($def['admin_only']),
            'fields'      => $this->publicFields((array) ($def['fields'] ?? [])),
        ];
        foreach (self::OPERATIONS as $op) {
            $o = $this->operation($def, $op);
            $schema[$op] = $o ? $this->publicOperation($o) + ['check_version' => $this->checksVersion($def, $op)] : null;
        }
        $schema['actions'] = [];
        foreach ($this->actions($def) as $a => $action) {
            $public = $this->publicOperation($action) + ['check_version' => $this->checksVersion($def, 'action', $a)];
            $public['fields'] = $this->publicFields((array) ($action['fields'] ?? []));
            $schema['actions'][] = ['key' => $a] + $public + [
                'label'        => Str::headline($a),
                'icon'         => null,
                'confirm'      => null,
                'visible_when' => null,
                'danger'       => false,
            ];
        }

        return ['key' => $key, 'label' => $schema['label'], 'schema_version' => self::hash($schema)] + $schema;
    }

    public function schemaVersion(string $key, array $def): string
    {
        return $this->schema($key, $def)['schema_version'];
    }

    public static function hash(array $schema): string
    {
        return substr(hash('sha256', json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)), 0, 16);
    }

    private function publicOperation(array $op): array
    {
        return array_diff_key($op, array_flip(['fields', 'adapter', 'rules', 'handler']));
    }

    public function publicFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            if (! is_array($field) || empty($field['key'])) {
                continue;
            }
            $type = $field['type'] ?? 'text';
            $public = array_diff_key($field, array_flip(array_merge(self::INTERNAL_FIELD_KEYS, FieldDependencies::LEGACY_FIELD_KEYS)));
            $public['type'] = $type;
            $public['label'] ??= Str::headline($field['key']);
            if ($type === 'lines') {
                $public['fields'] = $this->publicFields((array) ($field['fields'] ?? []));
            }
            if ($type === 'relation') {
                unset($public['options']);
                $public['multiple'] = ! empty($field['multiple']);
                // Catálogo dependiente: la app manda record_id / depends[campo] al catálogo.
                $public['depends_on'] = FieldDependencies::dependsOn($field);
                $public['filter_by_record'] = FieldDependencies::usesRecord($field);
                $public['target_module'] = $this->targetModule($field);
            }

            if ($type === 'secret' || ! empty($field['write_only'])) {
                unset($public['default']);
            }
            $out[] = $public;
        }

        return $out;
    }

    private ?array $modelModules = null;

    /**
     * Módulo de config/mobile_modules al que apunta un campo `relation` (para que la
     * app ofrezca también los registros creados sin internet). `source.target_module`
     * lo fija a mano (o `false` para ninguno); si no, el módulo cuyo modelo es el del
     * source, prefiriendo uno con alta en mobile_forms. null si no hay.
     */
    public function targetModule(array $field): ?string
    {
        $source = (array) ($field['source'] ?? []);
        if (array_key_exists('target_module', $source)) {
            return is_string($source['target_module']) ? $source['target_module'] : null;
        }
        $model = isset($source['model']) ? ltrim((string) $source['model'], '\\') : null;
        if (! $model) {
            return null;
        }
        if ($this->modelModules === null) {
            $this->modelModules = [];
            $writable = (array) config('mobile_forms', []);
            $canCreate = [];
            foreach ($writable as $defs) {
                foreach ((array) $defs as $k => $d) {
                    if (is_array($d) && ! empty($d['create'])) {
                        $canCreate[$k] = true;
                    }
                }
            }
            foreach ($this->catalog->definitions() as $k => $d) {
                $m = ltrim((string) $d['model'], '\\');
                if (! isset($this->modelModules[$m]) || (isset($canCreate[$k]) && ! isset($canCreate[$this->modelModules[$m]]))) {
                    $this->modelModules[$m] = (string) $k;
                }
            }
        }

        return $this->modelModules[$model] ?? null;
    }

    /** Lista de módulos que el usuario puede escribir (GET /formularios). */
    public function available(User $user): array
    {
        $rows = [];
        foreach ($this->definitions() as $key => $def) {
            if (! $this->canAccess($user, $key, $def)) {
                continue;
            }
            $actions = [];
            foreach (array_keys($this->actions($def)) as $a) {
                if ($this->can($user, $key, $def, 'action', $a)) {
                    $actions[] = $a;
                }
            }
            $row = [
                'key'            => $key,
                'label'          => $this->label($key, $def),
                'group'          => $this->readDefinition($key, $def)['group'] ?? Str::headline($def['_group'] ?? 'Otros'),
                'icon'           => $this->readDefinition($key, $def)['icon'] ?? ($def['icon'] ?? 'apps'),
                'create'         => $this->can($user, $key, $def, 'create'),
                'update'         => $this->can($user, $key, $def, 'update'),
                'delete'         => $this->can($user, $key, $def, 'delete'),
                'actions'        => $actions,
                'online_only'    => ! empty($def['online_only']),
                'schema_version' => $this->schemaVersion($key, $def),
            ];
            if ($row['create'] || $row['update'] || $row['delete'] || $actions) {
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        return $rows;
    }
}

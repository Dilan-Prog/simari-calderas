<?php

namespace App\Services\Mobile\Forms;

use App\Services\Mobile\ModuleCatalogValidator;
use Illuminate\Database\Eloquent\Model;
use ReflectionMethod;
use Throwable;

/**
 * Revisa config/mobile_forms/: adaptador (existe e implementa ModuleFormAdapter),
 * modelo resuelto, tipos de campo, opciones de select, `source` de relation,
 * modos offline y permisos de las acciones. Lo usan `php artisan mobile:forms-check`
 * y las pruebas.
 */
class FormDefinitionValidator
{
    /** Claves de los campos del formulario del módulo en revisión (una acción puede depender de ellos). */
    private array $moduleKeys = [];

    public function __construct(private readonly FormRegistry $registry)
    {
    }

    /** @return array<string, string[]> errores por módulo (vacío = todo bien) */
    public function validate(): array
    {
        $errors = [];
        $seen = [];

        foreach ($this->registry->rawEntries() as ['key' => $key, 'group' => $group, 'def' => $def]) {
            $e = [];
            if (isset($seen[$key])) {
                $e[] = "clave repetida (también en {$seen[$key]})";
            }
            $seen[$key] = $group;

            // Un módulo admin_only no necesita fila de permiso (el admin pasa siempre),
            // p. ej. devops, que no está en config/modules.php a propósito.
            $permKey = $this->registry->permissionKey($key, $def);
            if (! config("modules.$permKey") && empty($def['admin_only'])) {
                $e[] = 'no existe en config/modules.php (el permiso no se podría asignar)';
            }
            if (in_array($key, ModuleCatalogValidator::FORBIDDEN, true) && empty($def['admin_only'])) {
                $e[] = 'módulo de configuración sensible: requiere admin_only => true';
            }

            $adapter = $def['adapter'] ?? null;
            if (! $adapter || ! class_exists($adapter)) {
                $e[] = 'adaptador inexistente: ' . ($adapter ?: '—');
            } elseif (! is_subclass_of($adapter, ModuleFormAdapter::class)) {
                $e[] = "el adaptador $adapter no implementa ModuleFormAdapter";
            } else {
                try {
                    app($adapter);
                } catch (Throwable $t) {
                    $e[] = "no se pudo instanciar el adaptador: {$t->getMessage()}";
                }
            }

            $model = $def['model'] ?? null;
            if (! $model) {
                $e[] = 'sin modelo: decláralo en `model` o en config/mobile_modules';
            } elseif (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
                $e[] = "modelo inexistente: $model";
            }

            foreach (['online_only', 'admin_only'] as $flag) {
                if (isset($def[$flag]) && ! is_bool($def[$flag])) {
                    $e[] = "$flag debe ser booleano";
                }
            }

            $this->moduleKeys = array_flip(array_filter(array_map(fn ($f) => is_array($f) ? ($f['key'] ?? null) : null, (array) ($def['fields'] ?? []))));
            $e = array_merge($e, $this->checkFields((array) ($def['fields'] ?? []), 'fields'));

            $hasOperation = false;
            foreach (FormRegistry::OPERATIONS as $op) {
                if (! array_key_exists($op, $def) || $def[$op] === null || $def[$op] === false) {
                    continue;
                }
                $hasOperation = true;
                if (! is_array($def[$op])) {
                    $e[] = "$op debe ser un arreglo (['offline' => ...])";
                    continue;
                }
                $e = array_merge($e, $this->checkOffline($def[$op], $op));
                if (isset($def[$op]['permission'])) {
                    $e = array_merge($e, $this->checkPermission((string) $def[$op]['permission'], $op));
                }
                $e = array_merge($e, $this->checkVersionFlag($def[$op], $op));
            }

            foreach ((array) ($def['actions'] ?? []) as $a => $action) {
                $hasOperation = true;
                if (! is_array($action)) {
                    $e[] = "actions.$a debe ser un arreglo";
                    continue;
                }
                if (! preg_match('/^[A-Za-z0-9_\-]+$/', (string) $a)) {
                    $e[] = "actions.$a: clave inválida (solo letras, números, _ y -)";
                }
                $e = array_merge($e, $this->checkOffline($action, "actions.$a"));
                $e = array_merge($e, $this->checkPermission((string) ($action['permission'] ?? 'edit'), "actions.$a"));
                $e = array_merge($e, $this->checkVersionFlag($action, "actions.$a"));
                if (isset($action['visible_when']) && ! is_array($action['visible_when'])) {
                    $e[] = "actions.$a.visible_when debe ser ['campo' => [valores]]";
                }
                $e = array_merge($e, $this->checkFields((array) ($action['fields'] ?? []), "actions.$a.fields"));
            }

            if (! $hasOperation) {
                $e[] = 'no declara create, update, delete ni actions';
            }

            if ($e) {
                $errors[$key] = $e;
            }
        }

        return $errors;
    }

    /** `permission` de una operación o acción: `view|create|edit|delete|log` u `otro-modulo,accion`. */
    private function checkPermission(string $perm, string $path): array
    {
        $e = [];
        $permAction = str_contains($perm, ',') ? trim(explode(',', $perm, 2)[1]) : $perm;
        if (! in_array($permAction, FormRegistry::PERMISSION_ACTIONS, true)) {
            $e[] = "$path: permiso inválido «{$perm}» (" . implode(', ', FormRegistry::PERMISSION_ACTIONS) . ')';
        }
        if (str_contains($perm, ',') && ! config('modules.' . trim(explode(',', $perm, 2)[0]))) {
            $e[] = "$path: el módulo del permiso «{$perm}» no existe en config/modules.php";
        }

        return $e;
    }

    private function checkVersionFlag(array $op, string $path): array
    {
        if (array_key_exists('check_version', $op) && ! is_bool($op['check_version'])) {
            return ["$path.check_version debe ser booleano"];
        }

        return [];
    }

    private function checkOffline(array $op, string $path): array
    {
        $mode = $op['offline'] ?? null;
        if ($mode === null) {
            return ["$path.offline es obligatorio (full, validate u online)"];
        }

        return in_array($mode, FormRegistry::OFFLINE_MODES, true) ? [] : ["$path.offline inválido «{$mode}»"];
    }

    /**
     * @param  array|null  $topKeys  claves del formulario (o del diálogo) cuando $fields son subcampos de un lines
     */
    private function checkFields(array $fields, string $path, ?array $topKeys = null): array
    {
        $e = [];
        $keys = [];
        $siblings = array_flip(array_filter(array_map(fn ($f) => is_array($f) ? ($f['key'] ?? null) : null, $fields)));
        $topKeys ??= $siblings;
        foreach ($fields as $i => $f) {
            if (! is_array($f) || empty($f['key'])) {
                $e[] = "{$path}[$i]: falta key";
                continue;
            }
            $p = "$path.{$f['key']}";
            if (isset($keys[$f['key']])) {
                $e[] = "$p: clave repetida";
            }
            $keys[$f['key']] = true;
            if (empty($f['label'])) {
                $e[] = "$p: falta label";
            }
            $type = $f['type'] ?? 'text';
            if (! in_array($type, FormRegistry::FIELD_TYPES, true)) {
                $e[] = "$p: tipo inválido «{$type}»";
                continue;
            }

            if (in_array($type, ['select', 'multiselect'], true)) {
                if (! empty($f['options_from']) && config($f['options_from']) === null) {
                    $e[] = "$p: options_from apunta a una clave de config inexistente ({$f['options_from']})";
                } elseif (! $this->registry->resolveOptions($f)) {
                    $e[] = "$p: select sin opciones (options u options_from)";
                }
            }
            if ($type === 'relation') {
                $e = array_merge($e, $this->checkSource($f['source'] ?? null, $p));
                $e = array_merge($e, $this->checkDependencies($f, $p, $siblings, $topKeys));
            }
            foreach (FieldDependencies::LEGACY_FIELD_KEYS as $legacy) {
                if (array_key_exists($legacy, $f)) {
                    $e[] = "$p.$legacy no se soporta fuera de source: usa source.filter_by_record / source.filter_by_field";
                }
            }
            if (isset($f['default_from_record']) && ! is_string($f['default_from_record'])) {
                $e[] = "$p.default_from_record debe ser el nombre de un atributo del registro";
            }
            foreach (['hidden', 'write_only', 'readonly_on_create', 'readonly_on_update', 'required', 'multiple'] as $flag) {
                if (isset($f[$flag]) && ! is_bool($f[$flag])) {
                    $e[] = "$p.$flag debe ser booleano";
                }
            }
            if ($type === 'lines') {
                if (empty($f['fields'])) {
                    $e[] = "$p: lines sin subcampos (fields)";
                } else {
                    $e = array_merge($e, $this->checkFields((array) $f['fields'], "$p.fields", $topKeys));
                }
            }
            if (isset($f['visible_when']) && ! is_array($f['visible_when'])) {
                $e[] = "$p.visible_when debe ser ['campo' => [valores]]";
            }
        }

        return $e;
    }

    /**
     * source.filter_by_record / filter_by_field (FieldDependencies): forma correcta,
     * columnas en la tabla del catálogo y campos de los que depende existentes en el
     * formulario (o atributos del registro cuando el campo también usa el registro).
     */
    private function checkDependencies(array $f, string $p, array $siblings, array $topKeys): array
    {
        $source = (array) ($f['source'] ?? []);
        $e = [];
        $byRecord = $source['filter_by_record'] ?? null;
        $byField = $source['filter_by_field'] ?? null;
        $callback = ! empty($source['callback']);

        if ($byRecord !== null) {
            if ($callback && ! is_bool($byRecord)) {
                $e[] = "$p: con callback, source.filter_by_record debe ser true/false";
            } elseif (! $callback && (! is_array($byRecord) || array_is_list($byRecord))) {
                $e[] = "$p: source.filter_by_record debe ser ['columna' => 'atributo_del_registro']";
            }
        }
        if ($byField !== null) {
            if (! is_array($byField) || ! $byField) {
                $e[] = "$p: source.filter_by_field debe ser ['columna' => 'campo'] (o lista de campos con callback)";
            } elseif (! $callback && array_is_list($byField)) {
                $e[] = "$p: source.filter_by_field debe ser ['columna' => 'campo']";
            }
        }
        if ($e) {
            return $e;
        }

        // Columnas del catálogo (solo modelo).
        $model = $source['model'] ?? null;
        if (! $callback && $model && class_exists($model)) {
            $table = (new $model())->getTable();
            foreach (array_merge(array_keys((array) $byRecord), array_keys((array) $byField)) as $column) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn($table, (string) $column)) {
                    $e[] = "$p: columna inexistente «{$column}» en {$table} (filtro de dependencia)";
                }
            }
        }

        $usesRecord = FieldDependencies::usesRecord($f);
        foreach (FieldDependencies::dependsOn($f) as $name) {
            if ($name === $f['key']) {
                $e[] = "$p: no puede depender de sí mismo";
            } elseif (! isset($siblings[$name]) && ! isset($topKeys[$name]) && ! isset($this->moduleKeys[$name]) && ! $usesRecord) {
                $e[] = "$p: depende de «{$name}», que no es un campo del formulario";
            }
        }

        return $e;
    }

    private function checkSource(mixed $source, string $p): array
    {
        if (! is_array($source) || ! $source) {
            return ["$p: relation sin source (model, callback u options_from)"];
        }
        if (! empty($source['callback'])) {
            $cb = $source['callback'];
            if (! is_array($cb) || count($cb) !== 2 || ! class_exists((string) $cb[0]) || ! method_exists($cb[0], (string) $cb[1])) {
                return ["$p: source.callback no existe"];
            }
            if (! (new ReflectionMethod($cb[0], $cb[1]))->isPublic()) {
                return ["$p: source.callback debe ser público"];
            }

            return [];
        }
        if (! empty($source['options_from'])) {
            return config($source['options_from']) === null ? ["$p: source.options_from apunta a una clave de config inexistente"] : [];
        }
        $model = $source['model'] ?? null;
        if (! $model || ! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            return ["$p: source.model inexistente: " . ($model ?: '—')];
        }
        if (empty($source['label'])) {
            return ["$p: source.label es obligatorio"];
        }

        return [];
    }
}

<?php

namespace App\Services\Mobile;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Revisa config/mobile_modules/: clases, tablas, columnas, relaciones y tipos.
 * Lo usan la prueba MobileModuleCatalogConfigTest y el comando
 * `php artisan mobile:modules-check` (este además consulta registros reales).
 */
class ModuleCatalogValidator
{
    /**
     * Módulos de secretos o configuración sensible. No se exponen a la app salvo
     * que config/mobile_forms los declare con `admin_only => true` (decisión del
     * dueño, contrato docs/api-movil-escrituras.md § 3); entonces solo los ve y
     * usa un administrador, aunque otro rol tenga el permiso `<modulo>,view`.
     * `seo` no tiene formulario en la app, así que sigue prohibido.
     */
    public const FORBIDDEN = ['credentials', 'settings', 'erp-settings', 'seo', 'devops'];

    public function __construct(private readonly ModuleCatalog $catalog)
    {
    }

    /** El módulo es de configuración sensible (lista FORBIDDEN). */
    public static function isSensitive(string $key): bool
    {
        return in_array($key, self::FORBIDDEN, true);
    }

    /** Declarado en config/mobile_forms con `admin_only => true`. */
    public static function declaredAdminOnly(string $key): bool
    {
        foreach ((array) config('mobile_forms', []) as $group) {
            $def = ((array) $group)[$key] ?? null;
            if (is_array($def) && ! empty($def['admin_only'])) {
                return true;
            }
        }

        return false;
    }

    /** El módulo puede existir en la app (lectura o escritura). */
    public static function isAllowed(string $key): bool
    {
        return ! self::isSensitive($key) || self::declaredAdminOnly($key);
    }

    /**
     * El usuario puede ver el módulo en la app: si es sensible, además de estar
     * permitido, exige administrador. Úsese en ModuleCatalog/ModuleController
     * (lectura) y en el motor de formularios (escritura) antes de `<modulo>,view`.
     */
    public static function allowedFor(string $key, ?\App\Models\User $user): bool
    {
        if (! self::isSensitive($key)) {
            return true;
        }

        return self::declaredAdminOnly($key) && (bool) $user?->isAdmin();
    }

    /** @return array<string, string[]> errores por módulo (vacío = todo bien) */
    public function validate(): array
    {
        $errors = [];
        $seen = [];

        foreach ((array) config('mobile_modules', []) as $groupFile => $group) {
            foreach ((array) $group as $key => $def) {
                $e = [];
                if (isset($seen[$key])) {
                    $e[] = "clave repetida (también en {$seen[$key]})";
                }
                $seen[$key] = $groupFile;
                if (! self::isAllowed((string) $key)) {
                    $e[] = 'módulo prohibido en la app (solo se permite si config/mobile_forms lo declara admin_only)';
                }
                // devops se omite a propósito de config/modules.php (nunca asignable a
                // un rol): solo administradores, así que no necesita fila de permiso.
                $permKey = ModuleCatalog::permissionKeyFor((string) $key, is_array($def) ? $def : null);
                if (! config("modules.$permKey") && ! (self::isSensitive((string) $key) && self::isAllowed((string) $key))) {
                    $e[] = 'no existe en config/modules.php (el permiso no se podría asignar)';
                }
                if (empty($def['model']) || ! class_exists($def['model'])) {
                    $errors[$key] = array_merge($e, ['modelo inexistente: ' . ($def['model'] ?? '—')]);
                    continue;
                }
                $e = array_merge($e, $this->validateDefinition($def));
                if ($e) {
                    $errors[$key] = $e;
                }
            }
        }

        return $errors;
    }

    private function validateDefinition(array $def): array
    {
        $e = [];
        /** @var Model $model */
        $model = new $def['model']();
        if (! Schema::hasTable($model->getTable())) {
            return ["tabla inexistente: {$model->getTable()}"];
        }

        foreach ($def['with'] ?? [] as $rel) {
            $e = array_merge($e, $this->checkRelationPath($model, $rel));
        }
        foreach ($def['where'] ?? [] as $w) {
            if (! Schema::hasColumn($model->getTable(), $w[0])) {
                $e[] = "where: columna inexistente {$w[0]}";
            }
        }
        foreach (array_merge($def['where_null'] ?? [], $def['where_not_null'] ?? []) as $column) {
            if (! Schema::hasColumn($model->getTable(), $column)) {
                $e[] = "where_null: columna inexistente $column";
            }
        }
        foreach ($def['scopes'] ?? [] as $scope) {
            if (! method_exists($model, 'scope' . ucfirst($scope))) {
                $e[] = "scopes: scope inexistente $scope";
            }
        }
        foreach ($def['has'] ?? [] as $rel) {
            if (! $this->relation($model, $rel)) {
                $e[] = "has: relación inexistente $rel";
            }
        }
        if (isset($def['order']) && ! Schema::hasColumn($model->getTable(), $def['order'][0])) {
            $e[] = "order: columna inexistente {$def['order'][0]}";
        }
        foreach ($def['search'] ?? [] as $path) {
            $e = array_merge($e, $this->checkPath($model, $path, true));
        }
        if (empty($def['list']['title'])) {
            $e[] = 'list.title es obligatorio';
        }
        foreach ($def['list'] ?? [] as $slot => $paths) {
            foreach ((array) $paths as $path) {
                $e = array_merge($e, array_map(fn ($m) => "list.$slot: $m", $this->checkPath($model, $path)));
            }
        }
        foreach ($def['fields'] ?? [] as $i => $f) {
            if (empty($f['key']) || empty($f['label'])) {
                $e[] = "fields[$i]: falta key o label";
                continue;
            }
            if (! in_array($f['type'] ?? 'text', ModuleCatalog::TYPES, true)) {
                $e[] = "fields[$i]: tipo inválido {$f['type']}";
            }
            if (preg_match('/(password|secret|token|api_key|apikey|private_key)/i', $f['key'])) {
                $e[] = "fields[$i]: campo sensible {$f['key']}";
            }
            $e = array_merge($e, array_map(fn ($m) => "fields.{$f['key']}: $m", $this->checkPath($model, $f['key'])));
        }
        foreach ($def['children'] ?? [] as $c) {
            $rel = $this->relation($model, $c['relation'] ?? '');
            if (! $rel) {
                $e[] = "children: relación inexistente {$c['relation']}";
                continue;
            }
            $child = $rel->getRelated();
            foreach ($c['with'] ?? [] as $w) {
                $e = array_merge($e, $this->checkRelationPath($child, $w));
            }
            if (isset($c['order']) && ! Schema::hasColumn($child->getTable(), $c['order'][0])) {
                $e[] = "children.{$c['relation']}.order: columna inexistente {$c['order'][0]}";
            }
            foreach (['title', 'subtitle', 'amount'] as $slot) {
                foreach ((array) ($c[$slot] ?? []) as $path) {
                    $e = array_merge($e, array_map(fn ($m) => "children.{$c['relation']}.$slot: $m", $this->checkPath($child, $path)));
                }
            }
        }

        return $e;
    }

    /** Ruta `col` o `rel.rel.col`: relaciones válidas y columna/atributo existente. */
    private function checkPath(Model $model, string $path, bool $columnOnly = false): array
    {
        $parts = explode('.', $path);
        $attr = array_pop($parts);
        $current = $model;
        foreach ($parts as $relName) {
            $rel = $this->relation($current, $relName);
            if (! $rel) {
                return ["relación inexistente $relName en " . class_basename($current)];
            }
            $current = $rel->getRelated();
        }

        if (Schema::hasColumn($current->getTable(), $attr)) {
            return [];
        }
        if (! $columnOnly && $this->hasAccessor($current, $attr)) {
            return [];
        }

        return ["columna inexistente $attr en {$current->getTable()}"];
    }

    private function checkRelationPath(Model $model, string $path): array
    {
        $current = $model;
        foreach (explode('.', $path) as $relName) {
            $rel = $this->relation($current, $relName);
            if (! $rel) {
                return ["with: relación inexistente $relName en " . class_basename($current)];
            }
            $current = $rel->getRelated();
        }

        return [];
    }

    private function relation(Model $model, string $name): ?Relation
    {
        if ($name === '' || ! method_exists($model, $name)) {
            return null;
        }
        try {
            $rel = $model->{$name}();
        } catch (Throwable) {
            return null;
        }

        return $rel instanceof Relation ? $rel : null;
    }

    private function hasAccessor(Model $model, string $attr): bool
    {
        return $model->hasGetMutator($attr) || $model->hasAttributeMutator($attr)
            || method_exists($model, 'get' . Str::studly($attr) . 'Attribute');
    }
}

<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserNavItem;
use App\Models\UserPreference;
use App\Services\Erp\ErpNavigation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Navegación del header SAP: el árbol Secciones › Módulos › Acciones de config/admin_nav.php,
 * filtrado por permisos del usuario.
 *
 * Lo que el rol no puede ver no aparece (ni gris ni con candado): una acción sin permiso se quita,
 * un módulo sin acciones permitidas desaparece, y una sección vacía también. Las rutas que no
 * existen (Route::has) se quitan solas.
 *
 * Clave de cada nodo: ruta con puntos, p. ej. «ecommerce.products», «ecommerce.products.create»,
 * «ventas.leads-inbox.entrada». Es la que se guarda en Favoritos y Recientes (user_nav_items).
 */
class AdminNav
{
    /** Etiqueta, ícono y acción de permiso por defecto de las acciones conocidas. */
    public const ACTION_DEFAULTS = [
        'view'     => ['label' => 'Visualización', 'icon' => 'eye', 'perm' => 'view'],
        'create'   => ['label' => 'Crear', 'icon' => 'plus', 'perm' => 'create'],
        'edit'     => ['label' => 'Editar', 'icon' => 'pencil', 'perm' => 'edit'],
        'delete'   => ['label' => 'Eliminar', 'icon' => 'trash-2', 'perm' => 'delete'],
        'import'   => ['label' => 'Importar', 'icon' => 'upload', 'perm' => 'create'],
        'export'   => ['label' => 'Exportar', 'icon' => 'download', 'perm' => 'view'],
        'settings' => ['label' => 'Configuración', 'icon' => 'settings', 'perm' => 'edit'],
    ];

    /** Preferencias de navegación por defecto (Árbol + Carpetas, buscador al inicio). */
    public const DEFAULT_PREFS = ['iconStyle' => 'carpetas', 'navMode' => 'arbol', 'position' => 'inicio'];

    public const PREF_OPTIONS = [
        'iconStyle' => ['iconos', 'carpetas'],
        'navMode'   => ['arbol', 'columnas'],
        'position'  => ['inicio', 'centro', 'final'],
    ];

    /** @var array<string, array> memo por petición y usuario */
    private static array $memo = [];

    /** Árbol visible para el usuario (forma del contrato: sections[].modules[].actions[]/children[]). */
    public function tree(User $user): array
    {
        return $this->remember('tree', $user, function () use ($user) {
            $sections = [];
            foreach (config('admin_nav.sections', []) as $section) {
                $modules = [];
                foreach ($section['modules'] ?? [] as $module) {
                    $node = $this->buildModule($user, $module, $section['key']);
                    if ($node !== null) {
                        $modules[] = $node;
                    }
                }
                if ($modules) {
                    $sections[] = [
                        'key'     => $section['key'],
                        'label'   => $section['label'],
                        'icon'    => $section['icon'] ?? 'folder',
                        'modules' => $modules,
                    ];
                }
            }

            return $sections;
        });
    }

    /**
     * Lista plana para el buscador: secciones, módulos (y submódulos) y acciones.
     *
     * @return array<int, array{key:string,label:string,path:string,url:?string,icon:string,kind:string}>
     */
    public function flat(User $user): array
    {
        return $this->remember('flat', $user, function () use ($user) {
            $out = [];
            foreach ($this->tree($user) as $section) {
                $out[] = [
                    'key'   => $section['key'],
                    'label' => $section['label'],
                    'path'  => $section['label'],
                    'url'   => $this->firstUrl($section['modules']),
                    'icon'  => $section['icon'],
                    'kind'  => 'section',
                ];
                foreach ($section['modules'] as $module) {
                    $this->flattenModule($module, $section['label'], $out);
                }
            }

            return $out;
        });
    }

    /**
     * Todo lo que necesita el header: árbol, favoritos, recientes y preferencias. Es la misma forma
     * que devuelve GET /admin/nav/arbol; el header la incrusta para no pedirla al cargar.
     */
    public function payload(User $user): array
    {
        return [
            'sections'  => $this->tree($user),
            'favorites' => $this->favoriteKeys($user),
            'recents'   => $this->recents($user),
            'prefs'     => $this->prefs($user),
        ];
    }

    /** Claves favoritas que el usuario todavía ve (las que perdió por permisos no se muestran). */
    public function favoriteKeys(User $user): array
    {
        if (!Schema::hasTable('user_nav_items')) {
            return [];
        }
        $visible = array_flip(array_column($this->flat($user), 'key'));

        return UserNavItem::query()->where('user_id', $user->id)->where('kind', UserNavItem::FAV)
            ->orderBy('used_at')->pluck('item_key')
            ->filter(fn ($k) => isset($visible[$k]))->values()->all();
    }

    /** Recientes visibles, el más nuevo primero: {key,label,path,url}. */
    public function recents(User $user): array
    {
        if (!Schema::hasTable('user_nav_items')) {
            return [];
        }
        $byKey = [];
        foreach ($this->flat($user) as $item) {
            $byKey[$item['key']] = $item;
        }

        return UserNavItem::query()->where('user_id', $user->id)->where('kind', UserNavItem::RECENT)
            ->orderByDesc('used_at')->limit(UserNavItem::MAX_RECENTS)->pluck('item_key')
            ->filter(fn ($k) => isset($byKey[$k]) && !empty($byKey[$k]['url']))
            ->map(fn ($k) => ['key' => $k, 'label' => $byKey[$k]['label'], 'path' => $byKey[$k]['path'], 'url' => $byKey[$k]['url']])
            ->values()->all();
    }

    /** Preferencias de navegación del usuario, completadas con los valores por defecto. */
    public function prefs(User $user): array
    {
        $saved = Schema::hasTable('user_preferences')
            ? (array) UserPreference::get($user->id, 'nav', [])
            : [];
        $out = self::DEFAULT_PREFS;
        foreach (self::PREF_OPTIONS as $k => $allowed) {
            if (isset($saved[$k]) && in_array($saved[$k], $allowed, true)) {
                $out[$k] = $saved[$k];
            }
        }

        return $out;
    }

    /** Nodo visible por su clave, o null si no existe o el usuario no lo ve. */
    public function find(User $user, string $key): ?array
    {
        foreach ($this->flat($user) as $item) {
            if ($item['key'] === $key) {
                return $item;
            }
        }

        return null;
    }

    /** Módulo (o submódulo) visible por su clave, con sus acciones e hijos. */
    public function findModule(User $user, string $key): ?array
    {
        $walk = function (array $modules) use (&$walk, $key) {
            foreach ($modules as $m) {
                if ($m['key'] === $key) {
                    return $m;
                }
                if ($found = $walk($m['children'] ?? [])) {
                    return $found;
                }
            }

            return null;
        };
        foreach ($this->tree($user) as $section) {
            if ($found = $walk($section['modules'])) {
                return $found + ['section' => $section['label']];
            }
        }

        return null;
    }

    /** Olvida el memo (pruebas o cambios de permisos dentro de la misma petición). */
    public static function flush(): void
    {
        self::$memo = [];
    }

    // ───────────────────────── internos ─────────────────────────

    private function buildModule(User $user, array $def, string $parentKey): ?array
    {
        if (!$this->moduleAllowed($user, $def)) {
            return null;
        }

        $key = $parentKey . '.' . $def['key'];
        $route = $def['route'] ?? null;
        $params = $def['params'] ?? [];
        $actionsDef = $def['actions'] ?? [];

        // 'sap' => ['switch' => Clase::class, ...]: cada módulo v2 trae su propio interruptor
        // (clase con enabled(User), o [Clase, 'método'] para módulos con varias pantallas v2, como la Bandeja
        // de leads); sin 'switch' se usa el de Productos (SapUi), como antes.
        $sapSwitch = $def['sap']['switch'] ?? SapUi::class;
        $sapOn = !empty($def['sap']) && (is_array($sapSwitch) ? (bool) call_user_func($sapSwitch, $user) : $sapSwitch::enabled($user));
        if ($sapOn) {
            $route = $def['sap']['route'] ?? $route;
            $params = $def['sap']['params'] ?? $params;
            $actionsDef = $def['sap']['actions'] ?? $actionsDef;
        }
        // ui.sap_nav_only_v2: un módulo sin vista SAP encendida se sigue ofreciendo (abre su pantalla actual, sin
        // acciones extra) pero va marcado «pendiente»: Directorios lo muestra con la etiqueta «Pendiente de
        // maquetación» para distinguir lo aprobado de lo que falta trabajar (18 dic 2026).
        $onlyV2 = SapNav::onlyV2();
        $pending = $onlyV2 && !$sapOn;
        if ($pending) {
            $actionsDef = [];
        }

        $url = $this->url($route, $params);
        $perm = $def['permission'] ?? null;

        $actions = [];
        if ($url !== null && empty($def['no_view'])) {
            $actions[] = $this->actionNode($key, ['key' => 'view'], $url);
        }
        foreach ($actionsDef as $a) {
            // Acción con interruptor propio (p. ej. la pantalla Crear v2 del Embudo): sin él encendido no se ofrece.
            if (isset($a['switch']) && !call_user_func($a['switch'], $user)) {
                continue;
            }
            $permission = $a['permission'] ?? ($perm && $perm !== 'admin'
                ? [$perm, self::ACTION_DEFAULTS[$a['key']]['perm'] ?? 'view']
                : null);
            if (!$this->can($user, $permission ?? $perm)) {
                continue;
            }
            $aUrl = $this->url($a['route'] ?? null, $a['params'] ?? []);
            if ($aUrl === null) {
                continue;
            }
            $actions[] = $this->actionNode($key, $a, $aUrl);
        }
        // Editar / Eliminar de los módulos aprobados: abren la lupa para elegir el registro (NavPick, 18 dic 2026).
        if ($sapOn && !$pending) {
            foreach (['edit' => 'editar', 'delete' => 'eliminar'] as $aKey => $accion) {
                if (NavPick::allows($def['key'], $accion, $user) && \Illuminate\Support\Facades\Route::has('admin.nav.pick')) {
                    $actions[] = $this->actionNode($key, ['key' => $aKey], route('admin.nav.pick', [$def['key'], $accion]));
                }
            }
        }
        // Orden fijo de acciones (18 dic 2026): Crear, Editar, Eliminar, las demás y Visualización siempre al final.
        $rank = ['create' => 0, 'edit' => 1, 'delete' => 2, 'view' => 9];
        uksort($actions, function ($i, $j) use ($actions, $rank) {
            $ki = substr(strrchr($actions[$i]['key'], '.'), 1);
            $kj = substr(strrchr($actions[$j]['key'], '.'), 1);

            return [$rank[$ki] ?? 5, $i] <=> [$rank[$kj] ?? 5, $j];
        });
        $actions = array_values($actions);

        $children = [];
        foreach (($def['children'] ?? []) as $child) {
            $node = $this->buildModule($user, $child, $key);
            if ($node !== null) {
                $children[] = $node;
            }
        }

        if (!$actions && !$children) {
            return null;
        }

        return [
            'key'      => $key,
            'label'    => $def['label'],
            'icon'     => $def['icon'] ?? 'folder',
            'url'      => $url ?? $this->firstUrl($children),
            'summary'  => $def['summary'] ?? null,
            'status'   => $pending ? 'pendiente' : null,
            'actions'  => $actions,
            'children' => $children,
        ];
    }

    private function actionNode(string $moduleKey, array $a, string $url): array
    {
        $defaults = self::ACTION_DEFAULTS[$a['key']] ?? ['label' => ucfirst($a['key']), 'icon' => 'circle', 'perm' => 'view'];

        return [
            'key'    => $moduleKey . '.' . $a['key'],
            'label'  => $a['label'] ?? $defaults['label'],
            'icon'   => $a['icon'] ?? $defaults['icon'],
            'url'    => $url,
            'danger' => (bool) ($a['danger'] ?? $a['key'] === 'delete'),
        ];
    }

    private function moduleAllowed(User $user, array $def): bool
    {
        if (($def['visible_if'] ?? null) === 'erp_launchpad') {
            if (!class_exists(ErpNavigation::class) || !count(app(ErpNavigation::class)->items($user))) {
                return false;
            }
        }

        $perm = $def['permission'] ?? null;
        if ($perm === null) {
            return true;
        }

        return $this->can($user, [$perm, $def['view_permission'] ?? 'view']);
    }

    /** @param string|array|null $permission 'admin', 'module' o [module, action] */
    private function can(User $user, string|array|null $permission): bool
    {
        if ($permission === null) {
            return true;
        }
        if ($permission === 'admin' || $permission === ['admin', 'view']) {
            return $user->isAdmin();
        }
        [$module, $action] = array_pad((array) $permission, 2, 'view');
        if ($module === 'admin') {
            return $user->isAdmin();
        }

        return $user->hasPermission($module, $action);
    }

    private function url(?string $route, array $params = []): ?string
    {
        if (!$route || !Route::has($route)) {
            return null;
        }
        try {
            return route($route, $params);
        } catch (\Throwable) {
            return null;
        }
    }

    private function firstUrl(array $modules): ?string
    {
        foreach ($modules as $m) {
            if (!empty($m['url'])) {
                return $m['url'];
            }
        }

        return null;
    }

    private function flattenModule(array $module, string $path, array &$out): void
    {
        $modulePath = $path . ' › ' . $module['label'];
        $out[] = [
            'key'   => $module['key'],
            'label' => $module['label'],
            'path'  => $modulePath,
            'url'   => $module['url'],
            'icon'  => $module['icon'],
            'kind'  => 'module',
        ];
        foreach ($module['actions'] as $a) {
            $out[] = [
                'key'   => $a['key'],
                'label' => $a['label'],
                'path'  => $modulePath . ' › ' . $a['label'],
                'url'   => $a['url'],
                'icon'  => $a['icon'],
                'kind'  => 'action',
            ];
        }
        foreach ($module['children'] as $child) {
            $this->flattenModule($child, $modulePath, $out);
        }
    }

    private function remember(string $what, User $user, \Closure $build): array
    {
        $request = app()->bound('request') ? app('request') : null;
        $memoKey = $what . ':' . $user->getKey() . ':' . ($request ? spl_object_id($request) : 0) . ':' . (SapUi::settingOn() ? 1 : 0) . (SapNav::onlyV2() ? ':v2' : '');

        return self::$memo[$memoKey] ??= $build();
    }
}

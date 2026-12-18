<?php

namespace App\Http\Controllers\Backend\Nav;

use App\Http\Controllers\Controller;
use App\Support\NavPick;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Directorios › {módulo} › Editar / Eliminar: pantalla SAP del módulo con la lupa (F4) para
 * elegir el registro. Editar abre la ficha en modo edición; Eliminar abre la ficha y lanza su
 * propio «Eliminar» (?accion=eliminar), con las revisiones de dependencias de cada módulo.
 */
class NavPickController extends Controller
{
    public function page(Request $request, string $module, string $accion)
    {
        abort_unless(NavPick::allows($module, $accion, $request->user()), 404);
        $def = NavPick::get($module);
        $label = self::moduleLabel($module) ?? ucfirst($def['noun'][1]);
        $verb = $accion === 'editar' ? 'Editar' : 'Eliminar';

        return view('admin.nav.pick', [
            'module' => $module,
            'accion' => $accion,
            'label' => $label,
            'verb' => $verb,
            'noun' => $def['noun'],
            'rowsUrl' => route('admin.nav.pick.rows', [$module, $accion]),
            'goTemplate' => NavPick::goTemplate($module, $accion),
            'backUrl' => self::moduleUrl($module) ?? route('admin.nav.home'),
        ]);
    }

    public function rows(Request $request, string $module, string $accion): JsonResponse
    {
        abort_unless(NavPick::allows($module, $accion, $request->user()), 404);

        return response()->json(NavPick::rows($module, $accion, (string) $request->query('q', '')));
    }

    /** Etiqueta y pantalla del módulo tal como las arma Directorios (config/admin_nav.php). */
    private static function findModule(string $key, ?array $mods = null): ?array
    {
        $mods ??= collect(config('admin_nav.sections', []))->flatMap(fn ($s) => $s['modules'] ?? [])->all();
        foreach ($mods as $m) {
            if (($m['key'] ?? null) === $key) {
                return $m;
            }
            if ($found = self::findModule($key, $m['children'] ?? [])) {
                return $found;
            }
        }

        return null;
    }

    private static function moduleLabel(string $key): ?string
    {
        return self::findModule($key)['label'] ?? null;
    }

    private static function moduleUrl(string $key): ?string
    {
        $m = self::findModule($key);
        $route = $m['sap']['route'] ?? $m['route'] ?? null;
        $params = $m['sap']['params'] ?? $m['params'] ?? [];

        return $route && \Illuminate\Support\Facades\Route::has($route) ? route($route, $params) : null;
    }
}

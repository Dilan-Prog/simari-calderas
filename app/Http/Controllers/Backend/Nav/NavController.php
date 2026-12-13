<?php

namespace App\Http\Controllers\Backend\Nav;

use App\Http\Controllers\Controller;
use App\Models\UserNavItem;
use App\Models\UserPreference;
use App\Support\AdminNav;
use App\Support\AdminNavSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API del header SAP: árbol de navegación, Favoritos, Recientes, resumen del módulo y preferencias.
 * Contrato en side-session-notes/contratos-fase6-navegacion.md (sección A). Todo es por usuario y
 * respeta permisos: una clave que el usuario no ve se rechaza.
 */
class NavController extends Controller
{
    public function __construct(private AdminNav $nav)
    {
    }

    public function tree(Request $request): JsonResponse
    {
        return response()->json($this->nav->payload($request->user()));
    }

    public function favorite(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => 'required|string|max:150']);
        $user = $request->user();

        if (!$this->nav->find($user, $data['key'])) {
            return response()->json(['ok' => false, 'message' => 'Esa opción no existe o no tienes acceso.'], 422);
        }

        $where = ['user_id' => $user->id, 'kind' => UserNavItem::FAV, 'item_key' => $data['key']];
        $row = UserNavItem::query()->where($where)->first();
        if ($row) {
            $row->delete();
            $fav = false;
        } else {
            UserNavItem::query()->create($where + ['used_at' => now()]);
            $fav = true;
        }

        return response()->json(['ok' => true, 'fav' => $fav]);
    }

    public function recent(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => 'required|string|max:150']);
        $user = $request->user();

        if (!$this->nav->find($user, $data['key'])) {
            return response()->json(['ok' => false, 'message' => 'Esa opción no existe o no tienes acceso.'], 422);
        }

        UserNavItem::query()->updateOrCreate(
            ['user_id' => $user->id, 'kind' => UserNavItem::RECENT, 'item_key' => $data['key']],
            ['used_at' => now()]
        );

        // Solo se guardan los últimos 8.
        $keep = UserNavItem::query()->where('user_id', $user->id)->where('kind', UserNavItem::RECENT)
            ->orderByDesc('used_at')->orderByDesc('id')->limit(UserNavItem::MAX_RECENTS)->pluck('id');
        UserNavItem::query()->where('user_id', $user->id)->where('kind', UserNavItem::RECENT)
            ->whereNotIn('id', $keep)->delete();

        return response()->json(['ok' => true]);
    }

    public function summary(Request $request, string $moduleKey): JsonResponse
    {
        $user = $request->user();
        $module = $this->nav->findModule($user, $moduleKey);
        if (!$module) {
            return response()->json(['ok' => false, 'message' => 'No tienes acceso a este módulo.'], 403);
        }

        $summary = app(AdminNavSummary::class)->build($user, $module);
        $summary['favorite'] = in_array($module['key'], $this->nav->favoriteKeys($user), true);

        return response()->json($summary);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $rules = [];
        foreach (AdminNav::PREF_OPTIONS as $key => $allowed) {
            $rules[$key] = ['required', Rule::in($allowed)];
        }
        $data = $request->validate($rules, [
            'iconStyle.in' => 'Elige Íconos o Carpetas.',
            'navMode.in'   => 'Elige Árbol o Columnas.',
            'position.in'  => 'Elige Inicio, Centro o Final.',
        ]);

        UserPreference::put($request->user()->id, 'nav', $data);

        return response()->json(['ok' => true, 'prefs' => $this->nav->prefs($request->user())]);
    }
}

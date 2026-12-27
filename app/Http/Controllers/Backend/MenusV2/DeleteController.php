<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\MenuController;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Menús v2 — Eliminar (definitivo). Nada lo bloquea: avisa cuántos elementos se borran con él (la llave foránea
 * menu_items.menu_id es ON DELETE CASCADE) y qué deja de verse en el sitio; pide escribir el nombre y ofrece desactivarlo.
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $menus = Menu::whereIn('id', $this->ids($request))->orderBy('sort_order')->orderBy('name')->get();
        $one = $menus->count() === 1 ? $menus->first() : null;

        return response()->json([
            'items' => $menus->map(fn (Menu $m) => [
                'id' => $m->id,
                'label' => $m->name,
                'meta' => MenuCatalog::location($m->location) . ' · ' . ($m->is_active ? 'Activo' : 'Inactivo'),
                'blockers' => [],
                'warnings' => $this->warnings($m),
            ])->values(),
            'note' => 'Se borran el menú y todos sus elementos. Queda registrado en Auditoría.' . ($one?->is_active ? ' Si lo desactivas, se oculta del sitio sin perder sus elementos.' : ''),
            'confirm' => $one?->name,
            'alternative' => $one && $one->is_active && $request->user()->hasPermission('menu', 'edit') ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.menus-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Menú desactivado: se oculta del sitio y conserva sus elementos.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $menus = Menu::whereIn('id', $this->ids($request))->get();
        if ($menus->isEmpty()) {
            return response()->json(['message' => 'Los menús ya no existen.', 'deleted' => [], 'skipped' => []], 422);
        }
        if ($menus->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower(trim($menus->first()->name))) {
            return response()->json(['message' => 'Escribe el nombre «' . $menus->first()->name . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el nombre para confirmar.']]], 422);
        }
        DB::transaction(function () use ($menus) {
            foreach ($menus as $m) {
                // La base los borraría en cascada sin dejar rastro: uno por uno quedan en Auditoría (primero los subelementos).
                $m->items()->orderByRaw('parent_id IS NULL')->get()->each(fn (MenuItem $i) => $i->delete());
                app(MenuController::class)->destroy((string) $m->id);
            }
        });
        $n = $menus->count();

        return response()->json(['ok' => true, 'deleted' => $menus->modelKeys(), 'skipped' => [], 'message' => $n === 1 ? 'Menú eliminado.' : $n . ' menús eliminados.']);
    }

    private function warnings(Menu $m): array
    {
        $out = [];
        $tree = MenuCatalog::tree($m);
        if ($tree->isNotEmpty()) {
            $parents = $tree->filter(fn ($n) => $n->kids > 0);
            $subs = $tree->filter(fn ($n) => $n->level > 0)->count();
            $out[] = MenuCatalog::n($tree->count(), 'elemento', 'elementos')
                . ($subs ? ' (con ' . MenuCatalog::n($subs, 'subelemento', 'subelementos') . ' bajo ' . $parents->take(3)->map(fn ($n) => '«' . $n->item->title . '»')->implode(', ') . ($parents->count() > 3 ? '…' : '') . ')' : '')
                . ($tree->count() === 1 ? ' se borra con el menú' : ' se borran con el menú');
        }
        if (! $m->is_active) {
            $out[] = 'Está inactivo: hoy no se ve en el sitio';
        } elseif ($m->location === 'footer') {
            $out[] = 'Es una columna del pie de página: «' . $m->name . '» deja de verse en todo el sitio';
        } elseif ($m->location === 'header-main' && MenuCatalog::siteHeaderId() === $m->id) {
            $next = Menu::where('location', 'header-main')->where('is_active', true)->where('id', '!=', $m->id)->first();
            $out[] = 'Es el menú activo del encabezado: ' . ($next
                ? 'el sitio pasaría a usar «' . $next->name . '»'
                : 'el sitio se quedaría sin estos enlaces principales (Categorías, Servicios, Nosotros y Folletos son fijos y siguen)');
        } else {
            $out[] = 'Hoy no se ve en el sitio';
        }

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

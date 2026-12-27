<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\MenuController;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Menús v2 — Eliminar elementos (definitivo). Los subelementos no se borran: la llave foránea menu_items.parent_id es
 * ON DELETE SET NULL, así que suben a la raíz. Aquí se suben antes, al final y con su línea en Auditoría.
 */
class ItemDeleteController extends Controller
{
    public function dependencies(Request $request, Menu $menu): JsonResponse
    {
        $ids = $this->ids($request);
        $nodes = MenuCatalog::tree($menu)->only($ids);
        $one = $nodes->count() === 1 ? $nodes->first()->item : null;
        $dest = MenuCatalog::resolve($nodes->map(fn ($n) => $n->item));

        return response()->json([
            'items' => $nodes->values()->map(fn ($n) => [
                'id' => $n->item->id,
                'label' => $n->item->title,
                'meta' => $dest[$n->item->id]['url'] . ' · ' . ($n->item->is_active ? 'Activo' : 'Inactivo'),
                'blockers' => [],
                'warnings' => $this->warnings($menu, $n->item, $ids),
            ]),
            'note' => 'Sus subelementos no se borran: suben a la raíz del menú. Queda registrado en Auditoría.' . ($one?->is_active ? ' Si lo desactivas, se oculta del menú sin perder sus subelementos.' : ''),
            'confirm' => null,
            'alternative' => $one && $one->is_active && $request->user()->hasPermission('menu', 'edit') ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.menus-v2.items.bulk', $menu->id), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Elemento desactivado: se oculta del menú.',
            ] : null,
        ]);
    }

    public function destroy(Request $request, Menu $menu): JsonResponse
    {
        $ids = $this->ids($request);

        return MenuCatalog::locked($menu, function () use ($menu, $ids) {
            $items = $menu->items()->whereIn('id', $ids)->orderBy('sort_order')->orderBy('id')->get();
            if ($items->isEmpty()) {
                return response()->json(['message' => 'Los elementos ya no existen.', 'deleted' => [], 'skipped' => []], 422);
            }
            $up = 0;
            foreach ($items as $i) {
                foreach (MenuItem::where('parent_id', $i->id)->whereNotIn('id', $ids)->orderBy('sort_order')->orderBy('id')->get() as $child) {
                    $child->update(['parent_id' => null, 'sort_order' => MenuCatalog::nextOrder($menu, null)]);
                    $up++;
                }
            }
            foreach ($items as $i) {
                app(MenuController::class)->destroyItem((string) $menu->id, (string) $i->id);
            }
            $n = $items->count();

            return response()->json(['ok' => true, 'deleted' => $items->modelKeys(), 'skipped' => [],
                'message' => ($n === 1 ? 'Elemento eliminado.' : $n . ' elementos eliminados.') . ($up ? ' ' . MenuCatalog::n($up, 'subelemento subió', 'subelementos subieron') . ' a la raíz del menú.' : '')]);
        });
    }

    private function warnings(Menu $menu, MenuItem $i, array $ids): array
    {
        $out = [];
        $kids = MenuItem::where('parent_id', $i->id)->whereNotIn('id', $ids)->orderBy('sort_order')->orderBy('id')->get();
        if ($n = $kids->count()) {
            $names = $kids->take(4)->pluck('title')->implode(', ') . ($n > 4 ? '…' : '');
            $out[] = MenuCatalog::n($n, 'subelemento', 'subelementos') . ' (' . $names . '): no se ' . ($n === 1 ? 'borra, sube' : 'borran, suben') . ' a la raíz del menú, al final';
            // En el encabezado (o bajo un padre inactivo) hoy no se ven, y en la raíz sí se verían.
            $shown = $kids->where('is_active', true)->count();
            if ($shown && ! MenuCatalog::hiddenReason($menu) && ($menu->location === 'header-main' || ! $i->is_active)) {
                $out[] = 'Hoy ' . ($shown === 1 ? 'ese subelemento activo no se ve' : 'esos subelementos activos no se ven') . ' en el sitio; en la raíz sí se ' . ($shown === 1 ? 'verá' : 'verán') . '. Desactívalos o muévelos antes si no lo quieres';
            }
        }
        $where = $menu->location === 'footer' ? 'en el pie de página del sitio' : 'en el encabezado del sitio (barra principal)';
        $out[] = MenuCatalog::itemHiddenReason($menu, $i) ? 'Hoy no se ve en el sitio' : 'Visible ' . $where;

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

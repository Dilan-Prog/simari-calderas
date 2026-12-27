<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\MenuController;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Menús v2 — mover elementos: reordenar dentro del mismo padre (guarda con MenuController::reorderItems) y anidar bajo
 * otro elemento raíz o devolver a la raíz. Solo hay dos niveles.
 */
class ItemMoveController extends Controller
{
    /**
     * {order: [ids]} en su nuevo orden, todos del mismo padre. Si la hoja está filtrada o paginada llegan solo los
     * visibles: se reparten los lugares que ya ocupaban y los demás no se mueven.
     */
    public function reorder(Request $request, Menu $menu): JsonResponse
    {
        $data = $request->validate(['order' => ['required', 'array', 'min:1', 'max:500'], 'order.*' => ['integer', 'distinct']]);
        $order = array_map('intval', $data['order']);

        return MenuCatalog::locked($menu, function () use ($menu, $order) {
            $items = $menu->items()->whereIn('id', $order)->get();
            $parents = $items->pluck('parent_id')->unique();
            if ($items->count() !== count($order) || $parents->count() !== 1) {
                throw ValidationException::withMessages(['order' => 'Solo se reordena dentro del mismo nivel. Actualiza la pantalla e inténtalo otra vez.']);
            }
            $full = self::siblings($menu, $parents->first());
            $queue = $order;
            foreach ($full as $k => $id) {
                $full[$k] = in_array($id, $order, true) ? array_shift($queue) : $id;
            }
            $this->save($menu, $parents->first(), $full);

            return response()->json(['ok' => true, 'message' => 'Orden guardado.']);
        });
    }

    /** Padres posibles para la ayuda F4 de «Anidar bajo otro elemento». */
    public function parents(Menu $menu, MenuItem $item): JsonResponse
    {
        $why = 'Los elementos se administran en la hoja del menú.';

        return response()->json([
            'columns' => [['key' => 'label', 'label' => 'Elemento raíz'], ['key' => 'est', 'label' => 'Estatus', 'width' => '100px']],
            'rows' => MenuCatalog::parentOptions($menu, $item->id)->map(fn (MenuItem $i) => ['id' => $i->id, 'label' => $i->title, 'est' => $i->is_active ? 'Activo' : 'Inactivo'])->values(),
            'meta' => ['noun' => ['elemento', 'elementos'], 'placeholder' => 'Buscar elemento…', 'locked' => ['new' => $why, 'edit' => $why, 'toggle' => $why]],
        ]);
    }

    /** {parent_id: id|null}: queda al final de su nuevo nivel. */
    public function nest(Request $request, Menu $menu, MenuItem $item): JsonResponse
    {
        return MenuCatalog::locked($menu, function () use ($request, $menu, $item) {
            $item->refresh();
            $to = $request->input('parent_id');
            if ($error = MenuCatalog::parentError($menu, $item, $to)) {
                throw ValidationException::withMessages(['parent_id' => $error]);
            }
            $to = $to === null || $to === '' ? null : (int) $to;
            if ($to === $item->parent_id) {
                return response()->json(['ok' => true, 'message' => 'El elemento ya estaba ahí.']);
            }
            $item->update(['parent_id' => $to, 'sort_order' => MenuCatalog::nextOrder($menu, $to)]);
            $hint = $to && $menu->location === 'header-main' ? ' Ojo: el encabezado del sitio solo muestra los elementos raíz.' : '';

            return response()->json(['ok' => true, 'message' => ($to
                ? '«' . $item->title . '» quedó bajo «' . MenuItem::whereKey($to)->value('title') . '».'
                : '«' . $item->title . '» subió a la raíz del menú.') . $hint]);
        });
    }

    /** Sube (-1) o baja (+1) un lugar cada elemento dentro de su nivel. Devuelve cuántos se movieron. */
    public static function step(Menu $menu, Collection $items, int $dir): int
    {
        $moved = 0;
        foreach ($items->groupBy(fn (MenuItem $i) => (int) $i->parent_id) as $parentId => $group) {
            $parentId = $parentId ?: null;
            $list = self::siblings($menu, $parentId);
            $pick = $group->modelKeys();
            $before = $moved;
            // Se recorre desde el borde hacia el que se mueven: un bloque contiguo avanza junto y no se revuelve al topar.
            foreach ($dir < 0 ? array_keys($list) : array_reverse(array_keys($list)) as $k) {
                if (in_array($list[$k], $pick, true) && isset($list[$k + $dir]) && ! in_array($list[$k + $dir], $pick, true)) {
                    [$list[$k], $list[$k + $dir]] = [$list[$k + $dir], $list[$k]];
                    $moved++;
                }
            }
            if ($moved > $before) {
                (new self())->save($menu, $parentId, $list);
            }
        }

        return $moved;
    }

    /** @return int[] ids del nivel en su orden actual */
    private static function siblings(Menu $menu, ?int $parentId): array
    {
        return $menu->items()->where('parent_id', $parentId)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function save(Menu $menu, ?int $parentId, array $order): void
    {
        $sub = Request::create('/', 'POST', ['order' => $order, 'parent_id' => $parentId]);
        $res = app(MenuController::class)->reorderItems($sub, (string) $menu->id);
        if ($res->getStatusCode() !== 200) {
            throw ValidationException::withMessages(['order' => $res->getData(true)['message'] ?? 'No se pudo guardar el orden.']);
        }
    }
}

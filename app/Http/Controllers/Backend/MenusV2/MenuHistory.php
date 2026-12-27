<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Models\Menu;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;

/**
 * Menús v2 — «Historial» de un menú, desde Auditoría: los cambios del menú y los de sus elementos (también los ya
 * eliminados), con el título del elemento. Reordenar varios elementos de una vez sale en una sola línea.
 */
class MenuHistory
{
    public const MENU_LABELS = ['name' => 'el nombre', 'location' => 'la ubicación', 'sort_order' => 'el orden', 'is_active' => 'el estado'];

    public const ITEM_LABELS = [
        'title' => 'el título', 'linked_entity_type' => 'el tipo de destino', 'linked_entity_id' => 'el destino', 'url' => 'la URL',
        'target' => 'la pestaña de destino', 'parent_id' => 'el elemento padre', 'sort_order' => 'el orden', 'is_active' => 'el estado',
    ];

    private const LIMIT = 100;

    public static function for(Menu $menu): array
    {
        $titles = $menu->items()->pluck('title', 'id');
        $logs = SystemLog::where(function ($q) use ($menu, $titles) {
            $q->where(fn ($w) => $w->where('entity_type', 'menu')->where('entity_id', $menu->id))
                ->orWhere(fn ($w) => $w->where('entity_type', 'menu_item')->where(fn ($x) => $x->whereIn('entity_id', $titles->keys())
                    ->orWhere('new_value->menu_id', $menu->id)->orWhere('old_value->menu_id', $menu->id)));
        })->orderByDesc('performed_at')->orderByDesc('id')->limit(self::LIMIT)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        // Los eliminados ya no están en la tabla: su título queda en la propia bitácora.
        foreach ($logs as $l) {
            $title = $l->entity_type === 'menu_item' ? (((array) $l->old_value)['title'] ?? ((array) $l->new_value)['title'] ?? null) : null;
            if ($title !== null && ! $titles->has($l->entity_id)) {
                $titles->put($l->entity_id, $title);
            }
        }

        $out = [];
        $last = null;
        foreach ($logs as $l) {
            $when = SapDate::dt($l->performed_at);
            $who = isset($users[$l->performed_by_user_id]) ? Grid::userName($users[$l->performed_by_user_id]) : 'Sistema';
            $new = (array) ($l->new_value ?? []);
            $item = $l->entity_type === 'menu_item';
            $reorder = $item && $l->action === 'updated' && array_keys($new) === ['sort_order'];
            if ($reorder && $last === $when . $who) {
                $out[count($out) - 1][2] = 'Cambió el orden de los elementos';

                continue;
            }
            $last = $reorder ? $when . $who : null;
            $name = $item ? '«' . ($titles[$l->entity_id] ?? '#' . $l->entity_id) . '»' : 'el menú';
            $out[] = [$when, $who, self::describe($l->action, $new, $item, $name, $titles), $l->action === 'created' ? '#15803d' : ($l->action === 'deleted' ? '#b91c1c' : '#2563eb')];
        }

        return $out;
    }

    private static function describe(string $action, array $new, bool $item, string $name, $titles): string
    {
        if ($action === 'created') {
            $parent = $item && ! empty($new['parent_id']) && isset($titles[$new['parent_id']]) ? ' bajo «' . $titles[$new['parent_id']] . '»' : '';

            return ($item ? 'Agregó ' : 'Creó ') . $name . $parent;
        }
        if ($action === 'deleted') {
            return 'Eliminó ' . $name;
        }
        $keys = array_keys($new);
        if ($keys === ['is_active']) {
            return (empty($new['is_active']) ? ($item ? 'Ocultó ' : 'Desactivó ') : 'Activó ') . $name;
        }
        if ($item && in_array('parent_id', $keys, true) && ! array_diff($keys, ['parent_id', 'sort_order'])) {
            return $new['parent_id'] ? 'Anidó ' . $name . ' bajo «' . ($titles[$new['parent_id']] ?? '#' . $new['parent_id']) . '»' : 'Subió ' . $name . ' a la raíz';
        }
        $names = array_values(array_intersect_key($item ? self::ITEM_LABELS : self::MENU_LABELS, $new));
        if (! $names) {
            return 'Actualizó ' . $name;
        }

        return 'Cambió ' . (count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : $names[0]) . ($item ? ' de ' . $name : ' del menú');
    }
}

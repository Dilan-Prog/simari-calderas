<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\MenuController;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Menús del sitio con sus elementos. El menú pasa por MenuController::store()/
 * update()/destroy(); cada elemento por storeItem()/updateItem()/destroyItem()
 * (destino estructurado: categoría, colección, marca, producto, página de
 * servicio, página legal o URL libre; un solo nivel de submenú).
 *
 * `items` reemplaza la lista completa: los elementos que ya no vienen se borran,
 * los que traen `id` se editan y los nuevos se crean. El orden es el de la lista
 * (por grupo de padre). Por eso se pide siempre el chequeo de versión.
 */
class MenuAdapter extends TiendaAdapter
{
    public bool $alwaysCheckVersion = true;

    /** link_type => campo de la app con el id del destino. */
    private const ENTITY_FIELDS = [
        'category'     => 'category_id',
        'collection'   => 'collection_id',
        'brand'        => 'brand_id',
        'product'      => 'product_id',
        'service_page' => 'service_page_id',
    ];

    public function values(Model $record): array
    {
        /** @var Menu $record */
        $items = $record->items()->orderByRaw('parent_id IS NOT NULL')->orderBy('parent_id')->orderBy('sort_order')->orderBy('id')->get();

        return [
            'name'       => $record->name,
            'location'   => $record->location,
            'sort_order' => $record->sort_order,
            'is_active'  => (bool) $record->is_active,
            'items'      => $items->map(fn (MenuItem $i) => $this->itemValues($i))->values()->all(),
        ];
    }

    private function itemValues(MenuItem $i): array
    {
        $out = [
            'id'                => $i->id,
            'title'             => $i->title,
            'link_type'         => $i->linked_entity_type ?: 'custom_url',
            'static_page_route' => $i->linked_entity_type === 'static_page' ? $i->url : null,
            'url'               => $i->linked_entity_type === 'static_page' ? null : $i->url,
            'target'            => $i->target ?: '_self',
            'parent_id'         => $i->parent_id,
            'is_active'         => (bool) $i->is_active,
        ];
        foreach (self::ENTITY_FIELDS as $type => $field) {
            $out[$field] = $i->linked_entity_type === $type ? $i->linked_entity_id : null;
        }

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->validateShape($data);

        return DB::transaction(function () use ($data, $ctx) {
            $body = $this->callPanel(MenuController::class, 'store', $this->menuInput($data, null), $ctx);
            $menu = Menu::findOrFail($body['menu']['id'] ?? 0);
            if (array_key_exists('items', $data)) {
                $this->syncItems($menu, (array) $data['items'], $ctx);
            }

            return $menu->fresh();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Menu $record */
        $this->validateShape($data);

        return DB::transaction(function () use ($record, $data, $ctx) {
            $this->callPanel(MenuController::class, 'update', $this->menuInput($data, $record), $ctx, ['menu' => (string) $record->id]);
            if (array_key_exists('items', $data)) {
                $this->syncItems($record, (array) $data['items'], $ctx);
                $record->touch(); // la versión del menú cambia también con sus elementos
            }

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->callPanel(MenuController::class, 'destroy', [], $ctx, ['menu' => (string) $record->getKey()]);
    }

    private function validateShape(array $data): void
    {
        Validator::make($data, [
            'items'             => 'nullable|array|max:200',
            'items.*'           => 'array',
            'items.*.id'        => 'nullable|integer',
            'items.*.parent_id' => 'nullable|integer',
        ], [], ['items' => 'elementos'])->validate();
    }

    private function menuInput(array $data, ?Menu $menu): array
    {
        $input = $menu ? [
            'name'       => $menu->name,
            'location'   => $menu->location,
            'sort_order' => $menu->sort_order,
            'is_active'  => $this->bool($menu->is_active),
        ] : ['is_active' => '1', 'sort_order' => 0];
        $input = $this->merge($input, $data, ['name', 'location', 'sort_order']);
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $input['is_active'] = $this->bool($data['is_active']);
        }

        return array_filter($input, fn ($v) => $v !== null);
    }

    private function syncItems(Menu $menu, array $lines, WriteContext $ctx): void
    {
        $existing = $menu->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $kept = [];
        $positions = [];

        foreach (array_values($lines) as $i => $line) {
            $line = (array) $line;
            $id = isset($line['id']) ? (int) $line['id'] : null;
            $parentKey = (string) ($line['parent_id'] ?? '');
            $positions[$parentKey] = ($positions[$parentKey] ?? -1) + 1;
            $input = $this->itemInput($line, $positions[$parentKey]);

            try {
                if ($id && in_array($id, $existing, true)) {
                    $this->callPanel(MenuController::class, 'updateItem', $input, $ctx, ['menu' => (string) $menu->id, 'item' => (string) $id]);
                    $kept[] = $id;
                } else {
                    $this->callPanel(MenuController::class, 'storeItem', $input, $ctx, ['menu' => (string) $menu->id]);
                }
            } catch (ValidationException $e) {
                $errors = [];
                foreach ($e->errors() as $key => $messages) {
                    $errors["items.{$i}.{$key}"] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
        }

        foreach (array_diff($existing, $kept) as $id) {
            if (MenuItem::whereKey($id)->exists()) {
                $this->callPanel(MenuController::class, 'destroyItem', [], $ctx, ['menu' => (string) $menu->id, 'item' => (string) $id]);
            }
        }
    }

    private function itemInput(array $line, int $position): array
    {
        $type = $line['link_type'] ?? null;
        $input = [
            'title'      => $line['title'] ?? null,
            'target'     => $line['target'] ?? '_self',
            'parent_id'  => $line['parent_id'] ?? null,
            'sort_order' => $position,
            'is_active'  => $this->bool($line['is_active'] ?? true),
            'link_type'  => $type,
        ];
        if (isset(self::ENTITY_FIELDS[$type])) {
            $input['linked_entity_id'] = $line[self::ENTITY_FIELDS[$type]] ?? null;
        } elseif ($type === 'static_page') {
            $input['static_page_route'] = $line['static_page_route'] ?? null;
        } else {
            $input['url'] = $line['url'] ?? null;
        }

        return array_filter($input, fn ($v) => $v !== null);
    }
}

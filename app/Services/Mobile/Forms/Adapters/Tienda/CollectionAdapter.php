<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\CollectionController;
use App\Models\Collection;
use App\Models\CollectionRule;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Colecciones: información general, tipo y reglas, y productos manuales (sin el
 * editor de bloques). Usa CollectionController: store() para el alta,
 * liveEditorGeneral() para la información general, liveEditorSettings() para
 * tipo/coincidencia/reglas (valida campo y operador) y addProduct()/
 * removeProduct()/reorderProducts() para la selección manual.
 *
 * `rules` y `manual_product_ids` reemplazan la lista completa: se pide siempre
 * el chequeo de versión.
 */
class CollectionAdapter extends TiendaAdapter
{
    public bool $alwaysCheckVersion = true;

    private const GENERAL = ['name', 'slug', 'description', 'sort_order', 'seo_title', 'seo_description'];

    public function values(Model $record): array
    {
        /** @var Collection $record */
        $out = [];
        foreach (self::GENERAL as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        $out['type'] = $record->type;
        $out['match_type'] = $record->match_type;
        $out['is_active'] = (bool) $record->is_active;
        $out['show_products'] = $record->showsProducts();
        $out['faqs'] = $this->faqItems($record->faqs);
        $out['rules'] = $record->rules()->orderBy('id')->get()->map(fn (CollectionRule $r) => [
            'field'       => $r->field,
            'operator'    => $r->operator ?: 'equals',
            'value'       => in_array($r->field, ['category_id', 'brand_id'], true) ? null : $r->value,
            'category_id' => $r->field === 'category_id' ? (int) $r->value : null,
            'brand_id'    => $r->field === 'brand_id' ? (int) $r->value : null,
        ])->all();
        $out['manual_product_ids'] = $this->manualIds($record);

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->validateShape($data);
        $general = $this->generalInput($data, ['is_active' => '1', 'sort_order' => 0]);
        if (blank($general['slug'] ?? null)) {
            $general['slug'] = Str::slug((string) ($general['name'] ?? ''));
        }
        $general['type'] = $data['type'] ?? 'manual';
        $general['match_type'] = $data['match_type'] ?? null;
        $general = array_filter($general, fn ($v) => $v !== null);

        return DB::transaction(function () use ($general, $data, $ctx) {
            $body = $this->callPanel(CollectionController::class, 'store', $general, $ctx);
            $collection = Collection::findOrFail($body['collection']['id'] ?? 0);

            $this->saveSettings($collection, $data, $ctx);
            if (array_key_exists('manual_product_ids', $data)) {
                $this->syncManualProducts($collection, (array) $data['manual_product_ids'], $ctx);
            }

            return $collection->fresh();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Collection $record */
        $this->validateShape($data);

        return DB::transaction(function () use ($record, $data, $ctx) {
            $general = $this->generalInput($data, $this->currentGeneral($record));
            $this->callPanel(CollectionController::class, 'liveEditorGeneral', $general, $ctx, ['collection' => $record]);

            // Tipo/coincidencia/reglas solo si la app los manda: editar la
            // información general no debe reescribirlos.
            if (array_intersect(['type', 'match_type', 'rules'], array_keys($data))) {
                $this->saveSettings($record->fresh(), $data, $ctx);
            }
            if (array_key_exists('manual_product_ids', $data)) {
                $this->syncManualProducts($record, (array) $data['manual_product_ids'], $ctx);
                $record->touch();
            }

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->callPanel(CollectionController::class, 'destroy', [], $ctx, ['id' => (string) $record->getKey()]);
    }

    private function validateShape(array $data): void
    {
        Validator::make($data, [
            'faqs'                 => 'nullable|array',
            'rules'                => 'nullable|array|max:50',
            'rules.*'              => 'array',
            'manual_product_ids'   => 'nullable|array|max:500',
            'manual_product_ids.*' => 'integer|exists:products,id',
        ], [], ['rules' => 'reglas', 'manual_product_ids' => 'productos'])->validate();
    }

    private function currentGeneral(Collection $c): array
    {
        return array_filter([
            'name'            => $c->name,
            'slug'            => $c->slug,
            'description'     => $c->description,
            'image_url'       => $c->image_url,
            'image_alt'       => $c->image_alt,
            'is_active'       => $this->bool($c->is_active),
            'show_products'   => Collection::supportsShowProducts() ? $this->bool($c->showsProducts()) : null,
            'sort_order'      => $c->sort_order,
            'seo_title'       => $c->seo_title,
            'seo_description' => $c->seo_description,
            'og_image_url'    => $c->og_image_url,
            'og_image_alt'    => $c->og_image_alt,
            'faq_items'       => $this->faqItems($c->faqs),
        ], fn ($v) => $v !== null);
    }

    private function generalInput(array $data, array $input): array
    {
        $input = $this->merge($input, $data, self::GENERAL);
        foreach (['is_active', 'show_products'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $input[$flag] = $this->bool($data[$flag]);
            }
        }
        if (array_key_exists('faqs', $data)) {
            $input['faq_items'] = $this->faqItems((array) $data['faqs']);
        }

        return array_filter($input, fn ($v) => $v !== null);
    }

    /** Tipo, coincidencia y reglas por liveEditorSettings() (siempre con la lista completa de reglas). */
    private function saveSettings(Collection $c, array $data, WriteContext $ctx): void
    {
        $rules = array_key_exists('rules', $data)
            ? array_map(fn ($r) => $this->ruleInput((array) $r), array_values((array) $data['rules']))
            : $c->rules()->orderBy('id')->get(['field', 'operator', 'value'])->map(fn ($r) => [
                'field' => $r->field, 'operator' => $r->operator, 'value' => (string) $r->value,
            ])->all();

        $type = $data['type'] ?? $c->type;
        $input = array_filter([
            'type'       => $type,
            // Vacío/null (campo oculto o default del formulario) = conservar el guardado.
            'match_type' => filled($data['match_type'] ?? null) ? $data['match_type'] : $c->match_type,
            'rules'      => $rules,
        ], fn ($v) => $v !== null);
        if ($type === 'automatic' && blank($input['match_type'] ?? null)) {
            $input['match_type'] = 'all';
        }

        $this->callPanel(CollectionController::class, 'liveEditorSettings', $input, $ctx, ['collection' => $c]);
    }

    private function ruleInput(array $r): array
    {
        $field = $r['field'] ?? null;
        $value = match ($field) {
            'category_id' => $r['category_id'] ?? $r['value'] ?? null,
            'brand_id'    => $r['brand_id'] ?? $r['value'] ?? null,
            default       => $r['value'] ?? null,
        };

        return [
            'field'    => $field,
            'operator' => $field === 'price' ? ($r['operator'] ?? 'equals') : 'equals',
            'value'    => $value === null ? '' : (string) $value,
        ];
    }

    private function manualIds(Collection $c): array
    {
        return $c->manualProducts()->orderBy('collection_products.sort_order')->pluck('products.id')->map(fn ($id) => (int) $id)->all();
    }

    private function syncManualProducts(Collection $c, array $ids, WriteContext $ctx): void
    {
        $wanted = array_values(array_unique(array_map('intval', $ids)));
        $current = $this->manualIds($c);

        foreach (array_diff($current, $wanted) as $productId) {
            $this->callPanel(CollectionController::class, 'removeProduct', [], $ctx, ['collection' => (string) $c->id, 'product' => (string) $productId]);
        }
        foreach (array_diff($wanted, $current) as $productId) {
            $this->callPanel(CollectionController::class, 'addProduct', ['product_id' => $productId], $ctx, ['collection' => (string) $c->id]);
        }
        if ($wanted && $wanted !== $this->manualIds($c)) {
            $this->callPanel(CollectionController::class, 'reorderProducts', ['order' => $wanted], $ctx, ['collection' => (string) $c->id]);
        }
    }
}

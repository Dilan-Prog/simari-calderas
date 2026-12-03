<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\CategoryController;
use App\Models\Category;
use App\Models\Products;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Categorías: el modal básico del panel (sin editor de bloques ni filtros
 * técnicos). CategoryController::store()/update()/destroy(): slug con la ruta
 * de los ancestros, padre que no sea ella misma ni descendiente, 301 del slug
 * viejo, FAQs. La imagen no se edita desde la app: se conserva.
 */
class CategoryAdapter extends TiendaAdapter
{
    private const KEYS = ['name', 'slug', 'parent_id', 'description', 'sort_order', 'seo_title', 'seo_description'];

    public function values(Model $record): array
    {
        /** @var Category $record */
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        $out['is_active'] = (bool) $record->is_active;
        $out['faqs'] = $this->faqItems($record->faqs);

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->validateShape($data);
        $input = $this->toPanel($data, ['is_active' => '1', 'sort_order' => 0]);
        if (blank($input['slug'] ?? null)) {
            $input['slug'] = Str::slug((string) ($input['name'] ?? ''));
        }

        return DB::transaction(function () use ($input, $ctx) {
            $body = $this->callPanel(CategoryController::class, 'store', $input, $ctx);

            return Category::findOrFail($body['category']['id'] ?? 0);
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Category $record */
        $this->validateShape($data);
        $input = $this->toPanel($data, $this->currentInput($record));

        return DB::transaction(function () use ($record, $input, $ctx) {
            $this->callPanel(CategoryController::class, 'update', $input, $ctx, ['id' => (string) $record->getKey()]);

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var Category $record */
        // El panel solo revisa subcategorías; los productos con esta categoría
        // principal frenan el borrado por la llave foránea (restrict).
        $principal = Products::where('category_id', $record->id)->count();
        if ($principal > 0) {
            throw new DomainException("No puedes eliminar la categoría porque es la categoría principal de {$principal} producto(s).");
        }

        $this->guardForeignKeys(
            fn () => $this->callPanel(CategoryController::class, 'destroy', [], $ctx, ['id' => (string) $record->getKey()]),
            'No se puede eliminar la categoría porque otros registros la usan.'
        );
    }

    private function validateShape(array $data): void
    {
        Validator::make($data, [
            'faqs'            => 'nullable|array',
            'faqs.*.question' => 'nullable|string|max:500',
            'faqs.*.answer'   => 'nullable|string|max:5000',
            'is_active'       => 'nullable|boolean',
        ])->validate();
    }

    private function currentInput(Category $c): array
    {
        return array_filter([
            'name'            => $c->name,
            'slug'            => $c->slug,
            'parent_id'       => $c->parent_id,
            'description'     => $c->description,
            'image_url'       => $this->raw($c, 'image_url'),
            'is_active'       => $this->bool($c->is_active),
            'sort_order'      => $c->sort_order,
            'seo_title'       => $c->seo_title,
            'seo_description' => $c->seo_description,
            'faq_items'       => $this->faqItems($c->faqs),
        ], fn ($v) => $v !== null);
    }

    private function toPanel(array $data, array $input): array
    {
        $input = $this->merge($input, $data, self::KEYS);
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $input['is_active'] = $this->bool($data['is_active']);
        }
        if (array_key_exists('faqs', $data)) {
            $input['faq_items'] = $this->faqItems((array) $data['faqs']);
        }

        return array_filter($input, fn ($v) => $v !== null);
    }
}

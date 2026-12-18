<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Backend\CategoryController;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Products;
use App\Models\Redirect;
use App\Models\Supplier;
use App\Services\Catalog\CategorySlugs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Edición, activación y baja desde la ayuda F4 («lupa») de Productos v2, para
 * los catálogos con pantalla propia: Marcas, Categorías y Proveedores.
 *
 * PUT    admin.products-v2.f4.update  {entity}/{id}         → {row}
 * POST   admin.products-v2.f4.toggle  {entity}/{id}/estatus → {row}
 * DELETE admin.products-v2.f4.destroy {entity}/{id}         → {deleted, message}
 *
 * Permisos: los mismos módulos y acciones que las pantallas clásicas
 * (brands / categories / suppliers · edit / delete). La baja se niega con 422
 * cuando el registro está en uso: ahí lo que procede es desactivar.
 */
class F4CatalogController extends Controller
{
    public function update(Request $request, string $entity, int $id): JsonResponse
    {
        $this->authorizeAction($request, $entity, 'edit');

        return match ($entity) {
            'brands' => $this->updateBrand($request, Brand::findOrFail($id)),
            'categories' => $this->updateCategory($request, Category::findOrFail($id)),
            'suppliers' => $this->updateSupplier($request, Supplier::findOrFail($id)),
        };
    }

    public function toggle(Request $request, string $entity, int $id): JsonResponse
    {
        $this->authorizeAction($request, $entity, 'edit');

        switch ($entity) {
            case 'brands':
                $b = Brand::findOrFail($id);
                $b->is_active = ! $b->is_active;
                $b->save();

                return response()->json(['row' => $this->brandRow($b)]);
            case 'categories':
                $c = Category::findOrFail($id);
                $c->is_active = ! $c->is_active;
                $c->save();

                return response()->json(['row' => self::categoryRow($c)]);
            default:
                // Proveedores: Activo ↔ Inactivo; uno Suspendido pasa a Activo.
                $s = Supplier::findOrFail($id);
                $s->status = $s->status === 'active' ? 'inactive' : 'active';
                $s->save();

                return response()->json(['row' => $this->supplierRow($s)]);
        }
    }

    public function destroy(Request $request, string $entity, int $id): JsonResponse
    {
        abort_if($entity === 'suppliers', 405, 'Los proveedores no se eliminan desde aquí: desactívalo o usa Proveedores.');
        $this->authorizeAction($request, $entity, 'delete');

        if ($entity === 'brands') {
            $b = Brand::findOrFail($id);
            if (Products::withTrashed()->where('brand_id', $b->id)->exists()) {
                return $this->inUse('«' . $b->name . '» tiene productos asociados: no se puede eliminar, solo desactivar.');
            }
            $b->delete();

            return response()->json(['deleted' => true, 'message' => 'Se eliminó la marca «' . $b->name . '».']);
        }

        $c = Category::findOrFail($id);
        if ($c->children()->exists()) {
            return $this->inUse('«' . $c->name . '» tiene subcategorías: no se puede eliminar.');
        }
        $used = Products::withTrashed()->where('category_id', $c->id)->exists()
            || (Schema::hasTable('product_category_map') && DB::table('product_category_map')->where('category_id', $c->id)->exists());
        if ($used) {
            return $this->inUse('«' . $c->name . '» tiene productos: no se puede eliminar, solo desactivar.');
        }
        $c->delete();

        return response()->json(['deleted' => true, 'message' => 'Se eliminó la categoría «' . $c->name . '».']);
    }

    /** Edita un artículo del catálogo del proveedor; si cambia el SKU, también en los productos ligados. */
    public function updateSupplierSku(Request $request, int $supplier, string $sku): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('products', 'edit') || $user->hasPermission('products', 'create')), 403);
        abort_unless($user->hasPermission('suppliers', 'edit'), 403, 'No tienes permiso para editar el catálogo de Proveedores.');
        $item = \App\Models\SupplierCatalogItem::where('supplier_id', $supplier)->where('sku', $sku)->firstOrFail();

        $request->merge(['sku' => trim((string) $request->input('sku', $item->sku)), 'cost' => str_replace([',', '$', ' '], '', (string) $request->input('cost'))]);
        $data = $request->validate(ValueHelpController::supplierSkuRules($supplier, $item->id), ValueHelpController::SUPPLIER_SKU_MESSAGES);

        DB::transaction(function () use ($item, $data, $supplier) {
            $old = $item->sku;
            $item->fill(['sku' => $data['sku'], 'name' => trim($data['name']), 'cost' => ($data['cost'] ?? '') !== '' ? $data['cost'] : null])->save();
            if ($old !== $item->sku) {
                DB::table('suppliers_products')->where('supplier_id', $supplier)->where('sku', $old)->update(['sku' => $item->sku, 'updated_at' => now()]);
            }
        });

        return response()->json(['row' => ValueHelpController::supplierSkuRow($item)]);
    }

    // ---------------------------------------------------------------- edición

    private function updateBrand(Request $request, Brand $brand): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($brand->id)],
        ], [
            'name.required' => 'Escribe el nombre de la marca.',
            'name.unique' => 'Ya existe una marca con ese nombre.',
        ]);
        // Solo el nombre: el slug (URL pública de la marca) no cambia desde la lupa.
        $brand->name = trim($data['name']);
        $brand->save();

        return response()->json(['row' => $this->brandRow($brand)]);
    }

    private function updateCategory(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:product_categories,id'],
        ], [
            'name.required' => 'Escribe el nombre de la categoría.',
            'parent_id.exists' => 'La categoría padre no existe.',
        ]);
        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId && CategorySlugs::isSelfOrDescendant((int) $category->id, $parentId)) {
            throw ValidationException::withMessages(['parent_id' => 'La categoría padre no puede ser ella misma ni una de sus subcategorías.']);
        }
        $parent = $parentId ? Category::find($parentId) : null;
        if ((int) $category->parent_id !== (int) $parentId) {
            self::assertDepth($parent, $category);
        }

        $oldSlug = $category->slug;
        $category->name = trim($data['name']);
        if ((int) $category->parent_id !== (int) $parentId) {
            // Cambia de padre: la URL se rearma con la ruta nueva y la vieja redirige (301), como en Categorías.
            $category->slug = CategoryController::uniqueSlug($parent, CategorySlugs::ownSegment((string) $oldSlug), (int) $category->id);
            $category->parent_id = $parentId;
        }
        DB::transaction(function () use ($category, $oldSlug) {
            $category->save();
            if ($category->wasChanged('slug')) {
                Redirect::record('/catalogo/' . $oldSlug, '/catalogo/' . $category->slug);
            }
        });

        return response()->json(['row' => self::categoryRow($category->fresh())]);
    }

    private function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150', 'regex:/^[\p{L}\p{N}\s.\-_\/,:&]+$/u'],
            'rfc' => ['nullable', 'string', 'max:20'],
            'contact_name' => ['nullable', 'string', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u'],
            'phone' => ['nullable', 'string', 'max:20'],
        ], [
            'company_name.required' => 'Escribe la razón social.',
            'company_name.regex' => 'La razón social tiene caracteres no válidos.',
            'contact_name.regex' => 'El contacto solo admite letras.',
        ]);
        $supplier->company_name = trim($data['company_name']);
        $supplier->rfc = isset($data['rfc']) && trim($data['rfc']) !== '' ? mb_strtoupper(trim($data['rfc'])) : null;
        $supplier->contact_name = isset($data['contact_name']) && trim($data['contact_name']) !== '' ? trim($data['contact_name']) : null;
        $supplier->phone = isset($data['phone']) && trim($data['phone']) !== '' ? trim($data['phone']) : null;
        $supplier->save();

        return response()->json(['row' => $this->supplierRow($supplier)]);
    }

    // ---------------------------------------------------------------- ayudas

    private function authorizeAction(Request $request, string $entity, string $action): void
    {
        abort_unless(isset(ValueHelpController::MODULES[$entity]), 404);
        $user = $request->user();
        abort_unless($user && $user->hasPermission(ValueHelpController::MODULES[$entity], $action), 403, 'No tienes permiso para esta acción.');
    }

    private function inUse(string $message): JsonResponse
    {
        return response()->json(['deleted' => false, 'message' => $message], 422);
    }

    /** Hasta 3 niveles: el padre debe ser de nivel 1 o 2, contando el subárbol que se mueve. */
    public static function assertDepth(?Category $parent, ?Category $moving = null): void
    {
        if (! $parent) {
            return;
        }
        $level = 1;
        $node = $parent;
        $seen = [];
        while ($node && $node->parent_id && ! isset($seen[$node->id]) && $level < 10) {
            $seen[$node->id] = true;
            $node = Category::find($node->parent_id);
            $level++;
        }
        $subtree = $moving ? self::subtreeHeight($moving) : 1;
        if ($level + $subtree > 3) {
            throw ValidationException::withMessages(['parent_id' => 'Las categorías llegan hasta 3 niveles: elige un padre más arriba.']);
        }
    }

    private static function subtreeHeight(Category $c, int $guard = 0): int
    {
        $kids = Category::where('parent_id', $c->id)->get(['id']);
        if ($kids->isEmpty() || $guard > 8) {
            return 1;
        }

        return 1 + $kids->map(fn ($k) => self::subtreeHeight($k, $guard + 1))->max();
    }

    private function brandRow(Brand $b): array
    {
        $n = Products::where('brand_id', $b->id)->count();

        return [
            'id' => $b->id, 'label' => $b->name, 'name' => $b->name, 'products' => $n,
            'status' => $b->is_active ? 'Activa' : 'Inactiva', 'inactive' => ! $b->is_active,
            'inUse' => $n ? '«' . $b->name . '» tiene productos asociados: no se puede eliminar, solo desactivar.' : null,
        ];
    }

    public static function categoryRow(Category $c): array
    {
        $names = [];
        $node = $c;
        $seen = [];
        while ($node && ! isset($seen[$node->id]) && count($names) < 6) {
            $seen[$node->id] = true;
            array_unshift($names, $node->name);
            $node = $node->parent_id ? Category::find($node->parent_id) : null;
        }
        $parentPath = count($names) > 1 ? implode(' › ', array_slice($names, 0, -1)) : '—';

        return [
            'id' => $c->id, 'label' => implode(' › ', $names), 'name' => $c->name,
            'parent' => $parentPath, 'parent_id' => $c->parent_id ? (string) $c->parent_id : '',
            'products' => Products::where('category_id', $c->id)->count(),
            'status' => $c->is_active ? 'Activa' : 'Inactiva', 'inactive' => ! $c->is_active,
        ];
    }

    private function supplierRow(Supplier $s): array
    {
        $labels = ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'];

        return [
            'id' => $s->id, 'label' => $s->company_name, 'name' => $s->company_name, 'company_name' => $s->company_name,
            'rfc' => $s->rfc, 'contact_name' => $s->contact_name, 'contact' => $s->contact_name, 'phone' => $s->phone,
            'status' => $labels[$s->status] ?? ucfirst((string) $s->status), 'inactive' => $s->status !== 'active',
        ];
    }
}

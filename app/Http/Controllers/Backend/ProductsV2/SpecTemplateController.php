<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategorySpecTemplate;
use App\Support\CategoryPaths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Plantillas de especificaciones por categoría (fase 6). La ficha las ofrece con «Aplicar plantilla
 * de la categoría»; las obligatorias solo avisan en «Lo obligatorio», nunca bloquean el guardado (D1).
 */
class SpecTemplateController extends Controller
{
    public function index(Request $request)
    {
        $paths = new CategoryPaths();
        $counts = CategorySpecTemplate::selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');
        $categories = collect($paths->options())->map(fn ($c) => $c + ['count' => (int) ($counts[$c['id']] ?? 0)])->values();
        $selected = (int) $request->query('categoria', 0) ?: (int) ($categories->firstWhere('count', '>', 0)['id'] ?? ($categories->first()['id'] ?? 0));

        return view('admin.products-v2.spec-templates', [
            'categories' => $categories,
            'selected'   => $selected,
            'canEdit'    => (bool) auth()->user()?->hasPermission('categories', 'edit'),
        ]);
    }

    /** Filas propias de una categoría (para administrar) + la plantilla efectiva con sus padres (para la ficha). */
    public function forCategory(string $category): JsonResponse
    {
        $cat = Category::findOrFail($category);

        return response()->json([
            'category'  => ['id' => $cat->id, 'label' => (new CategoryPaths())->path($cat->id) ?: $cat->name],
            'own'       => CategorySpecTemplate::where('category_id', $cat->id)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'name', 'unit', 'is_required', 'sort_order']),
            'effective' => CategorySpecTemplate::forCategory($cat->id),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] = $data['sort_order'] ?? ((int) CategorySpecTemplate::where('category_id', $data['category_id'])->max('sort_order') + 1);
        $row = CategorySpecTemplate::create($data);

        return response()->json(['ok' => true, 'row' => $row->only(['id', 'name', 'unit', 'is_required', 'sort_order']), 'message' => 'Campo agregado a la plantilla']);
    }

    public function update(Request $request, string $template): JsonResponse
    {
        $row = CategorySpecTemplate::findOrFail($template);
        $data = $this->validated($request, $row);
        $row->update($data);

        return response()->json(['ok' => true, 'row' => $row->only(['id', 'name', 'unit', 'is_required', 'sort_order']), 'message' => 'Plantilla actualizada']);
    }

    public function destroy(string $template): JsonResponse
    {
        CategorySpecTemplate::findOrFail($template)->delete();

        return response()->json(['ok' => true, 'message' => 'Campo quitado de la plantilla']);
    }

    /** Orden nuevo: ids en el orden en que quedan. */
    public function reorder(Request $request, string $category): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids'];
        foreach (array_values($ids) as $i => $id) {
            CategorySpecTemplate::where('category_id', (int) $category)->whereKey($id)->update(['sort_order' => $i]);
        }

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, ?CategorySpecTemplate $row = null): array
    {
        $categoryId = $row ? $row->category_id : (int) $request->input('category_id');
        $data = $request->validate([
            'category_id' => $row ? 'prohibited' : 'required|integer|exists:product_categories,id',
            'name'        => ['required', 'string', 'max:120',
                Rule::unique('category_spec_templates', 'name')->where('category_id', $categoryId)->ignore($row?->id)],
            'unit'        => 'nullable|string|max:30',
            'is_required' => 'nullable|boolean',
            'sort_order'  => 'nullable|integer|min:0',
        ], [
            'name.unique'   => 'Esa especificación ya está en la plantilla de esta categoría.',
            'name.required' => 'Escribe el nombre de la especificación.',
        ]);
        $data['name'] = trim($data['name']);
        $data['unit'] = isset($data['unit']) && trim((string) $data['unit']) !== '' ? trim($data['unit']) : null;
        $data['is_required'] = (bool) ($data['is_required'] ?? false);

        return $data;
    }
}

<?php

namespace App\Http\Controllers\Backend\BlogV2;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogTag;
use App\Models\Products;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Blog v2 — lupas F4 de la ficha: categorías y etiquetas (con alta), autores y productos (búsqueda en el servidor). */
class ValueHelpController extends Controller
{
    private const PRODUCTS_MAX = 100;

    public function index(Request $request, string $entity): JsonResponse
    {
        return response()->json(match ($entity) {
            'categories' => $this->categories(),
            'tags' => $this->tags(),
            'authors' => $this->authors(),
            'products' => $this->products($request),
        });
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless(self::canCreate(), 403, 'No tienes permiso para dar de alta en esta lista.');
        $table = $entity === 'tags' ? 'blog_tags' : 'blog_categories';
        $name = $this->name($request, $table);
        $model = $entity === 'tags' ? new BlogTag() : new BlogCategory();
        $model->fill(['name' => $name, 'slug' => self::slug($table, $name)])->save();

        return response()->json(['row' => self::row($model)]);
    }

    /** Cambia el nombre; el slug se queda para no romper enlaces a la categoría. */
    public function update(Request $request, BlogCategory $category): JsonResponse
    {
        $category->update(['name' => $this->name($request, 'blog_categories', $category->id)]);

        return response()->json(['row' => self::row($category)]);
    }

    public function destroy(BlogCategory $category): JsonResponse
    {
        if ($category->posts()->withTrashed()->exists()) {
            return response()->json(['message' => 'Tiene artículos (o están en la papelera): cámbialos de categoría primero.'], 422);
        }
        $category->delete();

        return response()->json(['ok' => true, 'deleted' => true, 'message' => 'Categoría eliminada.']);
    }

    private function categories(): array
    {
        $rows = BlogCategory::withCount(['posts' => fn ($q) => $q->withTrashed()])->orderBy('name')->get()->map(fn ($c) => self::row($c) + [
            'inUse' => $c->posts_count ? '«' . $c->name . '» tiene artículos: cámbialos de categoría primero.' : null,
        ]);
        $fields = [['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 100]];

        return array_filter([
            'columns' => [['key' => 'name', 'label' => 'Categoría'], ['key' => 'posts', 'label' => 'Artículos', 'type' => 'number', 'width' => '84px']],
            'rows' => $rows,
            'createFields' => self::canCreate() ? $fields : null,
            'allowCreate' => self::canCreate(),
            'editFields' => Grid::can('blog', 'edit') ? $fields : null,
            'editUrl' => Grid::can('blog', 'edit') ? route('admin.blog-v2.f4.update', 0) : null,
            'deleteUrl' => Grid::can('blog', 'delete') ? route('admin.blog-v2.f4.destroy', 0) : null,
            'meta' => ['title' => 'Seleccionar categoría', 'noun' => ['categoría', 'categorías'], 'placeholder' => 'Buscar categoría…'],
        ], fn ($v) => $v !== null);
    }

    private function tags(): array
    {
        return array_filter([
            'columns' => [['key' => 'name', 'label' => 'Etiqueta']],
            'rows' => BlogTag::orderBy('name')->get()->map(fn ($t) => self::row($t)),
            'createFields' => self::canCreate() ? [['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 100]] : null,
            'allowCreate' => self::canCreate(),
            'meta' => ['title' => 'Seleccionar etiquetas', 'noun' => ['etiqueta', 'etiquetas'], 'placeholder' => 'Buscar o escribir una etiqueta nueva…'],
        ], fn ($v) => $v !== null);
    }

    private function authors(): array
    {
        $fixed = 'Los usuarios se dan de alta en Usuarios.';

        return [
            'columns' => [['key' => 'name', 'label' => 'Autor'], ['key' => 'position', 'label' => 'Puesto']],
            'rows' => User::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'position'])
                ->map(fn ($u) => ['id' => $u->id, 'label' => Grid::userName($u), 'name' => Grid::userName($u), 'position' => $u->position]),
            'meta' => ['title' => 'Seleccionar autor', 'noun' => ['autor', 'autores'], 'placeholder' => 'Buscar autor…', 'locked' => ['new' => $fixed, 'edit' => $fixed, 'toggle' => $fixed]],
        ];
    }

    /** ?q= busca por nombre o SKU; ?ids[]= devuelve esos productos (los marcados que ya no están en la última búsqueda). */
    private function products(Request $request): array
    {
        $ids = array_slice(array_filter(array_map('intval', (array) $request->query('ids', []))), 0, FichaController::MAX_PRODUCTS);
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $rows = Products::query()->with('brand:id,name')
            ->when($ids, fn ($w) => $w->whereIn('id', $ids))
            ->when($q !== '', function ($w) use ($q) {
                foreach (preg_split('/\s+/', $q) as $word) {
                    $like = '%' . addcslashes($word, '%_\\') . '%';
                    $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                }
            })
            ->orderByDesc('publish_on_website')->orderByDesc('is_active')->orderBy('name')
            ->limit($ids ? FichaController::MAX_PRODUCTS : self::PRODUCTS_MAX)->get();
        $fixed = 'Productos del catálogo: aquí solo se eligen.';

        return [
            'columns' => [['key' => 'sku', 'label' => 'SKU', 'mono' => true, 'width' => '120px'], ['key' => 'name', 'label' => 'Producto'], ['key' => 'brand', 'label' => 'Marca', 'width' => '110px'],
                ['key' => 'price', 'label' => 'Precio', 'type' => 'number', 'width' => '110px'], ['key' => 'status', 'label' => 'En la tienda', 'width' => '100px']],
            'rows' => $rows->map(fn ($p) => FichaController::product($p)),
            'serverSearch' => true,
            'meta' => ['title' => 'Agregar productos', 'noun' => ['producto', 'productos'], 'placeholder' => 'Buscar por nombre o SKU…', 'width' => '860px', 'locked' => ['new' => $fixed, 'edit' => $fixed, 'toggle' => $fixed]],
        ];
    }

    private function name(Request $request, string $table, ?int $id = null): string
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique($table, 'name')->ignore($id)]],
            ['name.required' => 'Escribe el nombre.', 'name.max' => 'El nombre admite máximo 100 caracteres.', 'name.unique' => 'Ya existe «' . $request->input('name') . '».'])['name'];
    }

    private static function slug(string $table, string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            throw ValidationException::withMessages(['name' => 'El nombre necesita al menos una letra o un número.']);
        }
        for ($slug = $base, $i = 2; DB::table($table)->where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    private static function row(Model $m): array
    {
        return ['id' => $m->id, 'label' => $m->name, 'name' => $m->name, 'posts' => (int) ($m->posts_count ?? 0)];
    }

    private static function canCreate(): bool
    {
        return Grid::can('blog', 'create') || Grid::can('blog', 'edit');
    }
}

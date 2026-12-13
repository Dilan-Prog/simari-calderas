<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MaterialType;
use App\Models\Products;
use App\Models\Setting;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Ayuda de valores F4 («lupa») de la vista SAP de Productos.
 *
 * GET  admin.products-v2.f4 {entity} → {columns, rows, createFields?}
 * POST admin.products-v2.f4 {entity} → alta rápida, devuelve {row}
 *
 * Las filas llevan id, label (texto que se pinta en el campo), inactive y una
 * llave por columna. La búsqueda y el orden se hacen en el navegador.
 */
class ValueHelpController extends Controller
{
    private const ENTITIES = ['brands', 'categories', 'suppliers', 'tags', 'material-types', 'currencies', 'units', 'availability', 'products'];

    private const UNITS = [
        'pieza' => 'Pieza', 'juego' => 'Juego', 'kit' => 'Kit',
        'metro' => 'Metro', 'kg' => 'Kilogramo', 'litro' => 'Litro',
    ];

    private const AVAILABILITY = [
        'available' => ['Disponible', 'Se puede comprar en la tienda.'],
        'on_order' => ['Sobre pedido', 'Se vende con tiempo de entrega.'],
        'out_of_stock' => ['Agotado', 'Se muestra, pero no se puede comprar.'],
    ];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        return response()->json(match ($entity) {
            'brands' => $this->brands(),
            'categories' => $this->categories(),
            'suppliers' => $this->suppliers(),
            'tags' => $this->tags(),
            'material-types' => $this->materialTypes(),
            'currencies' => $this->currencies(),
            'units' => $this->units(),
            'availability' => $this->availability(),
            'products' => $this->products($request),
        });
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('products', 'edit') || $user->hasPermission('products', 'create')), 403);

        return match ($entity) {
            'brands' => $this->createBrand($request),
            'suppliers' => $this->createSupplier($request),
            'tags' => $this->createTag($request),
            'material-types' => $this->createMaterialType($request),
            default => abort(405, 'Esta lista no permite altas desde la ayuda.'),
        };
    }

    // ---------------------------------------------------------------- listas

    private function brands(): array
    {
        $counts = Products::query()->whereNotNull('brand_id')->selectRaw('brand_id, COUNT(*) c')->groupBy('brand_id')->pluck('c', 'brand_id');
        $rows = Brand::query()->orderBy('name')->get(['id', 'name', 'is_active'])->map(fn ($b) => [
            'id' => $b->id,
            'label' => $b->name,
            'name' => $b->name,
            'products' => (int) ($counts[$b->id] ?? 0),
            'status' => $b->is_active ? 'Activa' : 'Inactiva',
            'inactive' => ! $b->is_active,
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Marca'],
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number'],
                ['key' => 'status', 'label' => 'Estatus'],
            ],
            'rows' => $rows,
            'createFields' => [['key' => 'name', 'label' => 'Marca', 'required' => true, 'maxlength' => 120]],
        ];
    }

    private function categories(): array
    {
        $all = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'name', 'is_active'])->keyBy('id');
        $counts = Products::query()->selectRaw('category_id, COUNT(*) c')->groupBy('category_id')->pluck('c', 'category_id');

        $path = function ($cat) use ($all) {
            $names = [];
            $seen = [];
            while ($cat && ! isset($seen[$cat->id]) && count($names) < 6) {
                $seen[$cat->id] = true;
                array_unshift($names, $cat->name);
                $cat = $cat->parent_id ? $all->get($cat->parent_id) : null;
            }

            return implode(' › ', $names);
        };

        $rows = $all->map(function ($c) use ($path, $counts, $all) {
            $full = $path($c);
            $parent = $c->parent_id && $all->get($c->parent_id) ? $path($all->get($c->parent_id)) : '—';

            return [
                'id' => $c->id,
                'label' => $full,
                'name' => $c->name,
                'parent' => $parent,
                'products' => (int) ($counts[$c->id] ?? 0),
                'status' => $c->is_active ? 'Activa' : 'Inactiva',
                'inactive' => ! $c->is_active,
            ];
        })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Categoría'],
                ['key' => 'parent', 'label' => 'Ruta'],
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number'],
                ['key' => 'status', 'label' => 'Estatus'],
            ],
            'rows' => $rows,
        ];
    }

    private function suppliers(): array
    {
        $labels = ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'];
        $rows = Supplier::query()->orderBy('company_name')->get(['id', 'company_name', 'rfc', 'contact_name', 'phone', 'status'])->map(fn ($s) => [
            'id' => $s->id,
            'label' => $s->company_name,
            'name' => $s->company_name,
            'rfc' => $s->rfc,
            'contact' => $s->contact_name,
            'phone' => $s->phone,
            'status' => $labels[$s->status] ?? ucfirst((string) $s->status),
            'inactive' => $s->status !== 'active',
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Proveedor'],
                ['key' => 'rfc', 'label' => 'RFC'],
                ['key' => 'contact', 'label' => 'Contacto'],
                ['key' => 'phone', 'label' => 'Teléfono'],
                ['key' => 'status', 'label' => 'Estatus'],
            ],
            'rows' => $rows,
            'createFields' => [
                ['key' => 'company_name', 'label' => 'Razón social', 'required' => true, 'maxlength' => 150],
                ['key' => 'rfc', 'label' => 'RFC', 'maxlength' => 20],
                ['key' => 'contact_name', 'label' => 'Contacto', 'maxlength' => 150],
                ['key' => 'phone', 'label' => 'Teléfono', 'maxlength' => 20],
            ],
        ];
    }

    private function tags(): array
    {
        $counts = [];
        $labels = [];
        Products::query()->whereNotNull('tags')->pluck('tags')->each(function ($tags) use (&$counts, &$labels) {
            foreach ((array) $tags as $tag) {
                $tag = trim((string) $tag);
                if ($tag === '') {
                    continue;
                }
                $k = mb_strtolower($tag);
                $labels[$k] = $labels[$k] ?? $tag;
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        });
        $rows = collect($labels)->map(fn ($label, $k) => [
            'id' => $label,
            'label' => $label,
            'name' => $label,
            'products' => $counts[$k],
        ])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Etiqueta'],
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number'],
            ],
            'rows' => $rows,
            'createFields' => [['key' => 'name', 'label' => 'Etiqueta nueva', 'required' => true, 'maxlength' => 60]],
        ];
    }

    private function materialTypes(): array
    {
        if (! class_exists(MaterialType::class) || ! \Illuminate\Support\Facades\Schema::hasTable('material_types')) {
            return ['columns' => [], 'rows' => []];
        }
        $counts = Products::query()->whereNotNull('material_type_id')->selectRaw('material_type_id, COUNT(*) c')->groupBy('material_type_id')->pluck('c', 'material_type_id');
        $rows = MaterialType::query()->orderByDesc('is_standard')->orderBy('code')->get()->map(fn ($t) => [
            'id' => $t->id,
            'label' => $t->name,
            'code' => $t->code,
            'name' => $t->name,
            'description' => $t->description,
            'products' => (int) ($counts[$t->id] ?? 0),
            'status' => $t->is_active ? 'Activo' : 'Inactivo',
            'inactive' => ! $t->is_active,
        ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Tipo'],
                ['key' => 'code', 'label' => 'Código'],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'status', 'label' => 'Estatus'],
            ],
            'rows' => $rows,
            'createFields' => [
                ['key' => 'code', 'label' => 'Código', 'required' => true, 'maxlength' => 6],
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 60],
                ['key' => 'description', 'label' => 'Descripción', 'maxlength' => 255],
            ],
        ];
    }

    private function currencies(): array
    {
        $rate = (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5);

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código'],
                ['key' => 'name', 'label' => 'Moneda'],
                ['key' => 'symbol', 'label' => 'Símbolo'],
                ['key' => 'rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ],
            'rows' => [
                ['id' => 'MXN', 'label' => 'MXN · Peso mexicano', 'code' => 'MXN', 'name' => 'Peso mexicano', 'symbol' => '$', 'rate' => '1.00 (base)'],
                ['id' => 'USD', 'label' => 'USD · Dólar estadounidense', 'code' => 'USD', 'name' => 'Dólar estadounidense', 'symbol' => 'US$', 'rate' => number_format($rate, 2)],
            ],
        ];
    }

    private function units(): array
    {
        $rows = [];
        foreach (self::UNITS as $code => $name) {
            $rows[] = ['id' => $code, 'label' => $name, 'code' => $code, 'name' => $name];
        }

        return [
            'columns' => [['key' => 'name', 'label' => 'Unidad'], ['key' => 'code', 'label' => 'Código']],
            'rows' => $rows,
        ];
    }

    private function availability(): array
    {
        $rows = [];
        foreach (self::AVAILABILITY as $code => [$name, $desc]) {
            $rows[] = ['id' => $code, 'label' => $name, 'name' => $name, 'description' => $desc, 'code' => $code];
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Disponibilidad'],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'code', 'label' => 'Código'],
            ],
            'rows' => $rows,
        ];
    }

    private function products(Request $request): array
    {
        $exclude = array_filter(array_map('intval', (array) $request->input('exclude', [])));
        $q = trim((string) $request->input('q', ''));
        $query = Products::query()->with(['category:id,name', 'brand:id,name'])
            ->select(['id', 'sku', 'name', 'category_id', 'brand_id', 'price', 'currency', 'is_active'])
            ->when($exclude, fn ($w) => $w->whereNotIn('id', $exclude))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('model', 'like', $like));
            })
            ->orderByDesc('id')
            ->limit(500);

        $rows = $query->get()->map(fn ($p) => [
            'id' => $p->id,
            'label' => trim($p->sku . ' · ' . $p->name, ' ·'),
            'sku' => $p->sku,
            'name' => $p->name,
            'category' => optional($p->category)->name,
            'brand' => optional($p->brand)->name,
            'price' => '$' . number_format((float) $p->price, 2) . ' ' . ($p->currency ?: 'MXN'),
            'status' => $p->is_active ? 'Activo' : 'Inactivo',
        ])->values();

        return [
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU'],
                ['key' => 'name', 'label' => 'Producto'],
                ['key' => 'category', 'label' => 'Categoría'],
                ['key' => 'brand', 'label' => 'Marca'],
                ['key' => 'price', 'label' => 'Precio', 'type' => 'number'],
                ['key' => 'status', 'label' => 'Estatus'],
            ],
            'rows' => $rows,
        ];
    }

    // ---------------------------------------------------------------- altas rápidas

    private function createBrand(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')],
        ], [
            'name.required' => 'Escribe el nombre de la marca.',
            'name.unique' => 'Ya existe una marca con ese nombre.',
        ]);
        $name = trim($data['name']);
        $base = Str::slug($name) ?: 'marca';
        $slug = $base;
        $i = 2;
        while (Brand::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);

        return response()->json(['row' => [
            'id' => $brand->id, 'label' => $brand->name, 'name' => $brand->name,
            'products' => 0, 'status' => 'Activa', 'inactive' => false,
        ]], 201);
    }

    private function createSupplier(Request $request): JsonResponse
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
        $supplier = Supplier::create([
            'company_name' => trim($data['company_name']),
            'rfc' => isset($data['rfc']) && $data['rfc'] !== '' ? mb_strtoupper(trim($data['rfc'])) : null,
            'contact_name' => $data['contact_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'status' => 'active',
        ]);

        return response()->json(['row' => [
            'id' => $supplier->id, 'label' => $supplier->company_name, 'name' => $supplier->company_name,
            'rfc' => $supplier->rfc, 'contact' => $supplier->contact_name, 'phone' => $supplier->phone,
            'status' => 'Activo', 'inactive' => false,
        ]], 201);
    }

    /** Las etiquetas viven en products.tags (JSON): el alta solo regresa la etiqueta escrita. */
    private function createTag(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']], ['name.required' => 'Escribe la etiqueta.']);
        $tag = trim(preg_replace('/\s+/u', ' ', $data['name']));

        return response()->json(['row' => ['id' => $tag, 'label' => $tag, 'name' => $tag, 'products' => 0]], 201);
    }

    private function createMaterialType(Request $request): JsonResponse
    {
        abort_unless(class_exists(MaterialType::class), 404);
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9]{2,6}$/', Rule::unique('material_types', 'code')],
            'name' => ['required', 'string', 'max:60', Rule::unique('material_types', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'code.required' => 'Escribe el código.',
            'code.regex' => 'El código lleva de 2 a 6 letras o números, sin espacios.',
            'code.unique' => 'Ya existe un tipo con ese código.',
            'name.required' => 'Escribe el nombre.',
            'name.unique' => 'Ya existe un tipo con ese nombre.',
        ]);
        $type = MaterialType::create($data + ['is_active' => true]);

        return response()->json(['row' => [
            'id' => $type->id, 'label' => $type->name, 'code' => $type->code, 'name' => $type->name,
            'description' => $type->description, 'products' => 0, 'status' => 'Activo', 'inactive' => false,
        ]], 201);
    }
}

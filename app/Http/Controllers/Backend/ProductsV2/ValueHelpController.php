<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MaterialType;
use App\Models\Products;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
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
    private const ENTITIES = ['brands', 'categories', 'suppliers', 'tags', 'material-types', 'currencies', 'units', 'availability', 'products', 'supplier-skus'];

    /** Tipo de cada unidad (columna «Tipo» del diseño). */
    private const UNIT_KINDS = ['pieza' => 'Conteo', 'juego' => 'Conteo', 'kit' => 'Conteo', 'metro' => 'Longitud', 'kg' => 'Peso', 'litro' => 'Volumen'];

    private const UNITS = [
        'pieza' => 'Pieza', 'juego' => 'Juego', 'kit' => 'Kit',
        'metro' => 'Metro', 'kg' => 'Kilogramo', 'litro' => 'Litro',
    ];

    /** code => [nombre, descripción, color del punto], en el orden del diseño. Predeterminada: «Borrador». */
    public const AVAILABILITY = [
        'draft' => ['Borrador', 'En captura · no se muestra ni se vende', '#6b7280'],
        'available' => ['Disponible', 'En stock y listo para envío', '#16a34a'],
        'on_order' => ['Sobre pedido', 'Se fabrica o se pide al recibir la orden', '#ea580c'],
        'out_of_stock' => ['Agotado', 'Sin inventario disponible', '#dc2626'],
    ];

    /** Módulo de permisos de cada catálogo (mismos nombres que sus pantallas clásicas). */
    public const MODULES = ['brands' => 'brands', 'categories' => 'categories', 'suppliers' => 'suppliers'];

    /** Encabezado del diálogo por lista: título, sustantivo [singular, plural], placeholder, ancho y predeterminado. */
    private const META = [
        'brands' => ['Seleccionar marca', ['marca', 'marcas'], 'Buscar por marca…', null, null],
        'categories' => ['Seleccionar categoría', ['categoría', 'categorías'], 'Buscar por categoría o ruta…', null, null],
        'suppliers' => ['Seleccionar proveedor', ['proveedor', 'proveedores'], 'Buscar por proveedor, RFC, contacto o teléfono…', '820px', null],
        'tags' => ['Seleccionar etiquetas', ['etiqueta', 'etiquetas'], 'Buscar o escribir una etiqueta nueva…', null, null],
        'material-types' => ['Seleccionar tipo de material', ['tipo', 'tipos'], 'Buscar por tipo, código o descripción…', null, null],
        'currencies' => ['Seleccionar moneda', ['moneda', 'monedas'], 'Buscar por código o moneda…', '640px', ['MXN', 'Usar predeterminada (MXN)']],
        'units' => ['Seleccionar unidad de medida', ['unidad', 'unidades'], 'Buscar por código o unidad…', '600px', ['pieza', 'Usar predeterminada (Pieza)']],
        'availability' => ['Seleccionar disponibilidad', ['disponibilidad', 'disponibilidades'], 'Buscar por nombre, descripción o código…', '680px', ['draft', 'Usar predeterminada (Borrador)']],
        'supplier-skus' => ['Seleccionar SKU del proveedor', ['SKU', 'SKU'], 'Buscar por SKU o nombre del proveedor…', '760px', null],
        'products' => ['Seleccionar producto', ['producto', 'productos'], 'Buscar por SKU o nombre…', '900px', null],
    ];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        $data = match ($entity) {
            'brands' => $this->brands(),
            'categories' => $this->categories(),
            'suppliers' => $this->suppliers(),
            'tags' => $this->tags(),
            'material-types' => $this->materialTypes(),
            'currencies' => $this->currencies(),
            'units' => $this->units(),
            'availability' => $this->availability(),
            'products' => $this->products($request),
            'supplier-skus' => $this->supplierSkus($request),
        };
        [$title, $noun, $ph, $width, $default] = self::META[$entity];
        $data['meta'] = array_filter([
            'title' => $title, 'noun' => $noun, 'placeholder' => $ph, 'width' => $width,
            'default' => $default ? ['id' => $default[0], 'label' => $default[1]] : null,
            // Motivo que se muestra en el tooltip de + ✎ ⏻ cuando la lista no lo permite.
            'locked' => $this->lockedReasons($entity, $data) ?: null,
        ]);
        // El servidor decide el alta por permisos: el campo ya no necesita allow-create.
        $data['allowCreate'] = ! empty($data['createFields']);

        return response()->json($data);
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);
        $user = $request->user();
        abort_unless($user && ($user->hasPermission('products', 'edit') || $user->hasPermission('products', 'create')), 403);

        $module = self::MODULES[$entity] ?? null;
        if ($module) {
            abort_unless($user->hasPermission($module, 'create'), 403, 'No tienes permiso para dar de alta en esta lista.');
        }

        return match ($entity) {
            'brands' => $this->createBrand($request),
            'categories' => $this->createCategory($request),
            'suppliers' => $this->createSupplier($request),
            'tags' => $this->createTag($request),
            'material-types' => $this->createMaterialType($request),
            'supplier-skus' => $this->createSupplierSku($request),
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
            'inUse' => ($counts[$b->id] ?? 0) > 0 ? '«' . $b->name . '» tiene productos asociados: no se puede eliminar, solo desactivar.' : null,
        ])->values();

        $fields = [['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 120]];

        return array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Marca'],
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number', 'width' => '84px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
        ]) + $this->crudUrls('brands', $fields, $fields, true);
    }

    private function categories(): array
    {
        $all = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'name', 'is_active'])->keyBy('id');
        $counts = Products::query()->selectRaw('category_id, COUNT(*) c')->groupBy('category_id')->pluck('c', 'category_id');
        $extra = \Illuminate\Support\Facades\Schema::hasTable('product_category_map')
            ? \Illuminate\Support\Facades\DB::table('product_category_map')->selectRaw('category_id, COUNT(*) c')->groupBy('category_id')->pluck('c', 'category_id')
            : collect();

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

        $rows = $all->map(function ($c) use ($path, $counts, $extra, $all) {
            $full = $path($c);
            $parent = $c->parent_id && $all->get($c->parent_id) ? $path($all->get($c->parent_id)) : '—';

            $kids = $all->where('parent_id', $c->id)->count();
            $n = (int) ($counts[$c->id] ?? 0) + (int) ($extra[$c->id] ?? 0);

            return [
                'id' => $c->id,
                'label' => $full,
                'name' => $c->name,
                'parent' => $parent,
                'parent_id' => $c->parent_id ? (string) $c->parent_id : '',
                'products' => (int) ($counts[$c->id] ?? 0),
                'status' => $c->is_active ? 'Activa' : 'Inactiva',
                'inactive' => ! $c->is_active,
                'inUse' => $kids ? '«' . $c->name . '» tiene subcategorías: no se puede eliminar.'
                    : ($n ? '«' . $c->name . '» tiene productos: no se puede eliminar, solo desactivar.' : null),
            ];
        })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        // Padre: hasta 3 niveles, así que solo se ofrecen categorías de nivel 1 o 2.
        $depth = function ($c) use ($all) {
            $d = 1;
            $seen = [];
            while ($c && $c->parent_id && ! isset($seen[$c->id]) && $d < 10) {
                $seen[$c->id] = true;
                $c = $all->get($c->parent_id);
                $d++;
            }

            return $d;
        };
        $options = [['v' => '', 't' => '— Ninguna (categoría principal) —']];
        foreach ($rows as $r) {
            if ($depth($all->get($r['id'])) <= 2) {
                $options[] = ['v' => (string) $r['id'], 't' => $r['label']];
            }
        }
        $fields = [
            ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 120],
            ['key' => 'parent_id', 'label' => 'Categoría padre', 'options' => $options],
        ];

        return array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Categoría'],
                ['key' => 'parent', 'label' => 'Padre (ruta)', 'width' => '180px'],
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number', 'width' => '84px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
        ]) + $this->crudUrls('categories', $fields, $fields, true);
    }

    private function suppliers(): array
    {
        $labels = ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'];
        $rows = Supplier::query()->orderBy('company_name')->get(['id', 'company_name', 'rfc', 'contact_name', 'phone', 'status'])->map(fn ($s) => [
            'id' => $s->id,
            'label' => $s->company_name,
            'name' => $s->company_name,
            'company_name' => $s->company_name,
            'rfc' => $s->rfc,
            'contact_name' => $s->contact_name,
            'contact' => $s->contact_name,
            'phone' => $s->phone,
            'status' => $labels[$s->status] ?? ucfirst((string) $s->status),
            'inactive' => $s->status !== 'active',
        ])->values();

        $fields = [
            ['key' => 'company_name', 'label' => 'Razón social', 'required' => true, 'maxlength' => 150],
            ['key' => 'rfc', 'label' => 'RFC', 'maxlength' => 20],
            ['key' => 'contact_name', 'label' => 'Contacto', 'maxlength' => 150],
            ['key' => 'phone', 'label' => 'Teléfono', 'maxlength' => 20],
        ];

        return array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Proveedor'],
                ['key' => 'rfc', 'label' => 'RFC', 'mono' => true, 'width' => '128px'],
                ['key' => 'contact', 'label' => 'Contacto', 'width' => '150px'],
                ['key' => 'phone', 'label' => 'Teléfono', 'width' => '116px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '96px'],
            ],
            'rows' => $rows,
        ]) + $this->crudUrls('suppliers', $fields, $fields, false);
    }

    /**
     * Catálogo del proveedor elegido (?supplier_id=): su SKU, el nombre con que lo vende y el costo.
     * La fila se identifica por el SKU, que es lo que se guarda en el producto (primary_supplier_sku).
     */
    private function supplierSkus(Request $request): array
    {
        $supplierId = (int) $request->query('supplier_id');
        $supplier = $supplierId ? Supplier::find($supplierId) : null;
        $rows = ! $supplier ? collect() : SupplierCatalogItem::query()->where('supplier_id', $supplier->id)->orderBy('sku')->get()
            ->map(fn ($i) => $this->supplierSkuRow($i))->values();

        $fields = [
            ['key' => 'sku', 'label' => 'SKU del proveedor', 'required' => true, 'maxlength' => 100],
            ['key' => 'name', 'label' => 'Nombre con que lo vende', 'required' => true, 'maxlength' => 150],
            ['key' => 'cost', 'label' => 'Costo (MXN)', 'maxlength' => 14],
        ];
        $canManage = $supplier && $this->canCreateProducts() && $this->canDo('suppliers', 'edit');

        return array_filter([
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU del proveedor', 'mono' => true, 'width' => '160px'],
                ['key' => 'name', 'label' => 'Nombre del proveedor'],
                ['key' => 'cost_txt', 'label' => 'Costo', 'type' => 'number', 'width' => '120px'],
            ],
            'rows' => $rows,
            'createFields' => $canManage ? $fields : null,
            'createUrl' => $canManage ? route('admin.products-v2.f4.store', ['entity' => 'supplier-skus', 'supplier_id' => $supplier->id]) : null,
            'editFields' => $canManage ? $fields : null,
            'editUrl' => $canManage ? route('admin.products-v2.f4.supplier-sku.update', ['supplier' => $supplier->id, 'sku' => 0]) : null,
        ]);
    }

    public static function supplierSkuRow(SupplierCatalogItem $i): array
    {
        return [
            'id' => $i->sku,
            'label' => $i->sku,
            'sku' => $i->sku,
            'name' => $i->name,
            'description' => $i->name,
            'cost' => $i->cost !== null ? (string) $i->cost : '',
            'cost_txt' => $i->cost !== null ? '$' . number_format((float) $i->cost, 2) : '—',
            'inactive' => false,
        ];
    }

    /** Reglas del formulario de la lupa «SKU del proveedor» (alta y edición). */
    public static function supplierSkuRules(int $supplierId, ?int $ignoreId = null): array
    {
        return [
            'sku' => ['required', 'string', 'max:100', Rule::unique('supplier_catalog_items', 'sku')->where('supplier_id', $supplierId)->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'cost' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public const SUPPLIER_SKU_MESSAGES = [
        'sku.required' => 'Escribe el SKU del proveedor.',
        'sku.unique' => 'Este proveedor ya tiene ese SKU.',
        'name.required' => 'Escribe el nombre con que lo vende el proveedor.',
        'cost.regex' => 'Costo: solo número con hasta 2 decimales.',
    ];

    private function createSupplierSku(Request $request): JsonResponse
    {
        abort_unless($this->canDo('suppliers', 'edit'), 403, 'No tienes permiso para editar el catálogo de Proveedores.');
        $supplier = Supplier::findOrFail((int) $request->query('supplier_id', $request->input('supplier_id')));
        $request->merge(['sku' => trim((string) $request->input('sku')), 'cost' => str_replace([',', '$', ' '], '', (string) $request->input('cost'))]);
        $data = $request->validate(self::supplierSkuRules($supplier->id), self::SUPPLIER_SKU_MESSAGES);
        $item = SupplierCatalogItem::create([
            'supplier_id' => $supplier->id,
            'sku' => $data['sku'],
            'name' => trim($data['name']),
            'cost' => ($data['cost'] ?? '') !== '' ? $data['cost'] : null,
        ]);

        return response()->json(['row' => self::supplierSkuRow($item)], 201);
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
                ['key' => 'products', 'label' => 'Productos', 'type' => 'number', 'width' => '96px'],
            ],
            'rows' => $rows,
            'createFields' => $this->canCreateProducts() ? [['key' => 'name', 'label' => 'Etiqueta nueva', 'required' => true, 'maxlength' => 60]] : null,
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
            'standard' => (bool) $t->is_standard,
        ])->values();

        $user = request()->user();
        $canEdit = $user && $user->hasPermission('products', 'edit')
            && \Illuminate\Support\Facades\Route::has('admin.products-v2.material-types.update');

        return array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Tipo', 'width' => '200px'],
                ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '70px'],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => $rows,
            // Edición y activación: reutiliza las rutas de «Administrar tipos de material».
            'editUrl' => $canEdit ? route('admin.products-v2.material-types.update', ['materialType' => 0]) : null,
            'toggleUrl' => $canEdit ? route('admin.products-v2.material-types.toggle-active', ['materialType' => 0]) : null,
            'editFields' => $canEdit ? [
                ['key' => 'code', 'label' => 'Código', 'readonly' => true, 'maxlength' => 6],
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 60, 'standardReadonly' => true],
                ['key' => 'description', 'label' => 'Descripción', 'maxlength' => 255],
            ] : null,
            'createFields' => ! $this->canCreateProducts() ? null : [
                ['key' => 'code', 'label' => 'Código', 'required' => true, 'maxlength' => 6],
                ['key' => 'name', 'label' => 'Nombre', 'required' => true, 'maxlength' => 60],
                ['key' => 'description', 'label' => 'Descripción', 'maxlength' => 255],
            ],
        ]);
    }

    private function currencies(): array
    {
        $rate = (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5);

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '84px'],
                ['key' => 'name', 'label' => 'Moneda'],
                ['key' => 'symbol', 'label' => 'Símbolo', 'width' => '76px'],
                ['key' => 'rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'width' => '150px'],
            ],
            'rows' => [
                ['id' => 'MXN', 'label' => 'MXN · Peso mexicano', 'code' => 'MXN', 'name' => 'Peso mexicano', 'symbol' => '$', 'rate' => '1.00 (base)'],
                ['id' => 'USD', 'label' => 'USD · Dólar estadounidense', 'code' => 'USD', 'name' => 'Dólar estadounidense', 'symbol' => 'US$', 'rate' => number_format($rate, 2) . ' MXN'],
            ],
        ];
    }

    private function units(): array
    {
        $rows = [];
        foreach (self::UNITS as $code => $name) {
            $rows[] = ['id' => $code, 'label' => $name, 'code' => $code, 'name' => $name, 'kind' => self::UNIT_KINDS[$code] ?? ''];
        }

        return [
            'columns' => [['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '96px'], ['key' => 'name', 'label' => 'Unidad'], ['key' => 'kind', 'label' => 'Tipo', 'width' => '130px']],
            'rows' => $rows,
        ];
    }

    private function availability(): array
    {
        $rows = [];
        foreach (self::AVAILABILITY as $code => [$name, $desc, $dot]) {
            $rows[] = ['id' => $code, 'label' => $name, 'name' => $name, 'description' => $desc, 'code' => $code, 'dot' => $dot, 'status' => 'Activa'];
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Disponibilidad', 'width' => '150px', 'dot' => true],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'code', 'label' => 'Código', 'mono' => true, 'width' => '120px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '86px'],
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
                ['key' => 'sku', 'label' => 'SKU', 'mono' => true, 'width' => '96px'],
                ['key' => 'name', 'label' => 'Producto'],
                ['key' => 'category', 'label' => 'Categoría', 'width' => '160px'],
                ['key' => 'brand', 'label' => 'Marca', 'width' => '84px'],
                ['key' => 'price', 'label' => 'Precio', 'type' => 'number', 'width' => '104px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '70px'],
            ],
            'rows' => $rows,
        ];
    }

    // ---------------------------------------------------------------- permisos y motivos

    private function canDo(string $module, string $action): bool
    {
        $user = request()->user();

        return (bool) ($user && $user->hasPermission($module, $action));
    }

    private function canCreateProducts(): bool
    {
        return $this->canDo('products', 'edit') || $this->canDo('products', 'create');
    }

    /**
     * createFields / editUrl / toggleUrl / deleteUrl de un catálogo con su propio módulo
     * de permisos. Cada pieza solo va si el usuario puede hacer esa acción.
     */
    private function crudUrls(string $entity, array $createFields, array $editFields, bool $withDelete): array
    {
        $module = self::MODULES[$entity];
        $args = ['entity' => $entity, 'id' => 0];
        $canEdit = $this->canDo($module, 'edit');

        return array_filter([
            'createFields' => $this->canCreateProducts() && $this->canDo($module, 'create') ? $createFields : null,
            'editFields' => $canEdit ? $editFields : null,
            'editUrl' => $canEdit ? route('admin.products-v2.f4.update', $args) : null,
            'toggleUrl' => $canEdit ? route('admin.products-v2.f4.toggle', $args) : null,
            'deleteUrl' => $withDelete && $this->canDo($module, 'delete') ? route('admin.products-v2.f4.destroy', $args) : null,
        ]);
    }

    /** Por qué + ✎ ⏻ están apagados en esta lista (tooltip). Vacío = usa el texto genérico. */
    private function lockedReasons(string $entity, array $data): array
    {
        $fixed = 'Lista fija del sistema: no se edita desde aquí.';
        $noPerm = 'No tienes permiso para esto en ' . (['brands' => 'Marcas', 'categories' => 'Categorías', 'suppliers' => 'Proveedores'][$entity] ?? 'Productos') . '.';

        return match ($entity) {
            'currencies', 'units', 'availability' => ['new' => $fixed, 'edit' => $fixed, 'toggle' => $fixed],
            'products' => ['new' => 'Lista de productos del catálogo: aquí solo se elige.', 'edit' => 'Lista de productos del catálogo: aquí solo se elige.', 'toggle' => 'Lista de productos del catálogo: aquí solo se elige.'],
            'tags' => array_filter([
                'new' => empty($data['createFields']) ? 'No tienes permiso para editar productos.' : null,
                'edit' => 'Sin editar ni eliminar: no hay catálogo de etiquetas, cada producto guarda las suyas como texto libre. Para quitar una, desmárcala aquí.',
                'toggle' => 'Las etiquetas no se activan ni desactivan: son texto libre del producto.',
            ]),
            'suppliers' => array_filter([
                'new' => empty($data['createFields']) ? $noPerm : null,
                'edit' => empty($data['editUrl']) ? $noPerm : null,
                'toggle' => empty($data['toggleUrl']) ? $noPerm : null,
            ]),
            'brands', 'categories' => array_filter([
                'new' => empty($data['createFields']) ? $noPerm : null,
                'edit' => empty($data['editUrl']) ? $noPerm : null,
                'toggle' => empty($data['toggleUrl']) ? $noPerm : null,
            ]),
            'material-types' => array_filter([
                'edit' => empty($data['editUrl']) ? 'No tienes permiso para editar productos.' : null,
                'toggle' => empty($data['toggleUrl']) ? 'No tienes permiso para editar productos.' : null,
            ]),
            default => [],
        };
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

    private function createCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:product_categories,id'],
        ], [
            'name.required' => 'Escribe el nombre de la categoría.',
            'parent_id.exists' => 'La categoría padre no existe.',
        ]);
        $parent = ! empty($data['parent_id']) ? Category::find($data['parent_id']) : null;
        F4CatalogController::assertDepth($parent);
        $category = new Category();
        $category->name = trim($data['name']);
        $category->slug = \App\Http\Controllers\Backend\CategoryController::uniqueSlug($parent, Str::slug($category->name));
        $category->parent_id = $parent?->id;
        $category->is_active = true;
        $category->sort_order = 0;
        $category->save();

        return response()->json(['row' => F4CatalogController::categoryRow($category)], 201);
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

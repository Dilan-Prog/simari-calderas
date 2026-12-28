<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\CategorySpecTemplate;
use App\Models\ProductDraft;
use App\Models\ProductLock;
use App\Models\ProductSectionAssignment;
use App\Models\Products;
use App\Models\Setting;
use App\Models\WarehouseProductStock;
use App\Services\ProductSkuGenerator;
use App\Services\Products\ProductObjectPage;
use App\Support\CategoryPaths;
use App\Support\SapUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ficha de producto estilo SAP (vista nueva, /admin/productos-v2/{id}).
 *
 * Solo arma la pantalla: Ver, Editar y Crear. Guardar NO pasa por aquí: el JS manda el formulario
 * (mismos nombres de campo que la vista clásica) a admin.products.store / admin.products.update con
 * Accept: application/json, para que la app móvil y la vista clásica sigan usando exactamente la
 * misma validación. Ver la nota 66-Productos-SAP-Plan-de-Integracion de la bóveda.
 */
class FichaController extends Controller
{
    /** Pestañas de la ficha, en orden. La clave es la que viaja en ?tab=. */
    public const TABS = [
        'informacion'      => 'Información básica',
        'imagenes'         => 'Imágenes',
        'precio'           => 'Precio e inventario',
        'organizacion'     => 'Organización',
        'especificaciones' => 'Especificaciones y documentación',
        'bloques'          => 'Bloques',
        'borrador'         => 'Borrador',
    ];

    /** Vista del modo ver (página de objeto SAP, tablero 15). La arma ProductObjectPage. */
    public const OBJECT_PAGE_VIEW = 'admin.products-v2.ver.show';

    public const DOCUMENT_SLOTS = [
        // campo del formulario => [tipo en product_documents, etiqueta, accept]
        'doc_ficha'         => ['ficha', 'Ficha técnica', '.pdf'],
        'doc_manual'        => ['manual', 'Manual de instalación', '.pdf'],
        'doc_catalogo'      => ['catalogo', 'Catálogo', '.pdf'],
        'doc_certificacion' => ['certificacion', 'Certificaciones', '.pdf'],
        'doc_garantia'      => ['garantia', 'Garantía', '.pdf'],
        'doc_otro'          => ['otro', 'Documento adicional', '.pdf,.doc,.docx'],
    ];

    public function show(Request $request, string $id)
    {
        $product = Products::with([
            'category', 'brand', 'images', 'documents', 'suppliers',
            'additionalCategories:product_categories.id,product_categories.name',
        ])->findOrFail($id);

        // Proveedor y SKU del proveedor en Información básica (18 dic 2026): el principal (o el primero) del producto.
        $primary = $product->suppliers->firstWhere('pivot.is_primary', true) ?? $product->suppliers->first();
        $product->setAttribute('prefill_supplier', $primary ? ['id' => $primary->id, 'label' => $primary->company_name, 'sku' => $primary->pivot->sku] : null);

        $mode = $request->query('modo') === 'editar' ? 'editar' : 'ver';
        if ($mode === 'editar' && !$this->can('products', 'edit')) {
            $mode = 'ver';
        }

        // Bloqueo completo (fase 6): Editar lo toma; si otro usuario lo tiene, se abre en Solo ver con el aviso.
        $lock = null;
        $requestedEdit = $mode === 'editar';
        if (ProductLock::available() && auth()->id()) {
            $lock = $mode === 'editar'
                ? ProductLock::acquire($product->id, (int) auth()->id(), array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'informacion')
                : ProductLock::heldByOther($product->id, (int) auth()->id());
            if ($lock) {
                $mode = 'ver';
            }
        }

        $data = $this->viewData($product, $mode, $request);
        $data['lock'] = $lock ? $lock->describe() : null;
        $data['lockRequestedEdit'] = $lock !== null && $requestedEdit;

        // Modo ver = página de objeto SAP (tablero 15). Se queda en la ficha: Editar, el aviso de «quisiste editar
        // pero otro lo tiene» (su diálogo vive en la ficha) y la pestaña Borrador (el flujo de borradores es de la ficha).
        $tab = (string) $request->query('tab');
        if ($mode === 'ver' && !$data['lockRequestedEdit'] && $tab !== 'borrador' && view()->exists(self::OBJECT_PAGE_VIEW)) {
            $verTabs = array_column(ProductObjectPage::TABS, 0);
            $data['activeTab'] = in_array($tab, $verTabs, true) ? $tab : 'informacion';
            $data['page'] = ProductObjectPage::build($product, [
                'canEdit'     => $data['canEdit'],
                'canCreate'   => $data['canCreate'],
                'canDelete'   => $data['canDelete'],
                'canSeeCosts' => $data['canSeeCosts'],
                'ivaRate'     => $data['ivaRate'],
                'gateway'     => $data['gateway'],
            ]);

            return view(self::OBJECT_PAGE_VIEW, $data);
        }

        return view('admin.products-v2.ficha.show', $data);
    }

    public function create(Request $request)
    {
        abort_unless($this->can('products', 'create'), 403);

        $product = new Products([
            'currency'                => 'MXN',
            'stock_unit'              => 'pieza',
            'price_includes_tax'      => true,
            'is_active'               => false, // va con la disponibilidad «Borrador» de abajo
            'publish_on_website'      => true,
            'show_in_merchant_center' => true,
            'is_new'                  => true,
            'stock'                   => 0,
        ]);
        $product->availability = 'draft'; // como el diseño: un producto nuevo arranca en «Borrador»
        $product->sku = ProductSkuGenerator::next();
        $product->setRelation('images', collect());
        $product->setRelation('documents', collect());
        $product->setRelation('suppliers', collect());
        $product->setRelation('additionalCategories', collect());

        $from = null;
        if ($request->filled('from')) {
            $from = Products::with(['category', 'brand', 'suppliers'])->find((int) $request->query('from'));
            if ($from) {
                $this->prefillFrom($product, $from);
            }
        }

        $data = $this->viewData($product, 'crear', $request);
        $data['fromProduct'] = $from;

        return view('admin.products-v2.ficha.show', $data);
    }

    /** ¿El slug está libre? Normaliza igual que store()/update() (Str::slug). */
    public function slugCheck(Request $request): JsonResponse
    {
        $slug = Str::slug((string) $request->query('slug', ''));
        if ($slug === '') {
            return response()->json(['slug' => '', 'available' => false, 'used_by' => null]);
        }

        $query = Products::withTrashed()->where('slug', $slug); // un slug en la papelera sigue ocupado
        if ($request->filled('ignore')) {
            $query->where('id', '!=', (int) $request->query('ignore'));
        }
        $owner = $query->first(['id', 'name']);

        return response()->json([
            'slug'      => $slug,
            'available' => $owner === null,
            'used_by'   => $owner ? ['id' => $owner->id, 'name' => $owner->name] : null,
        ]);
    }

    /** Copia los datos de «Empezar desde otro producto»: nunca nombre, SKU, SKU del proveedor ni imágenes. */
    private function prefillFrom(Products $product, Products $from): void
    {
        foreach ([
            'brand_id', 'category_id', 'price', 'cost', 'compare_price', 'price_includes_tax', 'currency',
            'stock_unit', 'reorder_point', 'shipping_cost', 'free_shipping_threshold', 'short_description',
            'seo_description', 'tags', 'model', 'weight', 'height', 'width', 'length',
        ] as $field) {
            $product->{$field} = $from->{$field};
        }
        if (Schema::hasColumn('products', 'material_type_id')) {
            $product->material_type_id = $from->material_type_id;
        }
        $product->specifications = $from->specifications;
        $product->lead_time_text = $from->lead_time_text;
        $product->warranty_text = $from->warranty_text;
        $product->setRelation('category', $from->category);
        $product->setRelation('brand', $from->brand);

        $primary = $from->suppliers->firstWhere('pivot.is_primary', true) ?? $from->suppliers->first();
        $product->setAttribute('prefill_supplier', $primary ? ['id' => $primary->id, 'label' => $primary->company_name] : null);
    }

    /** Bloques asignados al producto (contador de la pestaña «Bloques»; misma fuente que el panel). */
    private function blockCount(Products $product): int
    {
        if (!$product->exists || !Schema::hasTable('product_section_assignments')) {
            return 0;
        }

        return ProductSectionAssignment::where('product_id', $product->id)->whereHas('section')->count();
    }

    private function viewData(Products $product, string $mode, Request $request): array
    {
        $paths = new CategoryPaths();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'informacion';

        $materialTypes = $this->materialTypes();
        $currentType = null;
        if (!empty($product->material_type_id)) {
            $currentType = collect($materialTypes)->firstWhere('id', (int) $product->material_type_id);
        }

        $specs = $product->specifications;
        if (is_string($specs)) {
            $specs = json_decode($specs, true);
        }

        $tags = $product->tags;
        if (is_string($tags)) {
            $tags = json_decode($tags, true);
        }

        $warehouseStock = collect();
        if ($product->exists) {
            $warehouseStock = WarehouseProductStock::with('warehouse:id,name')
                ->where('product_id', $product->id)
                ->get()
                ->map(fn ($row) => [
                    'warehouse' => $row->warehouse->name ?? ('Almacén ' . $row->warehouse_id),
                    'quantity'  => (float) $row->quantity,
                ]);
        }

        $boms = $product->exists ? $product->boms()->get(['id', 'version', 'is_active']) : collect();

        $canonicalProduct = null;
        if ($product->canonical_product_id) {
            $canonicalProduct = Products::find($product->canonical_product_id, ['id', 'name', 'sku']);
        }

        return [
            'product'          => $product,
            'mode'             => $mode,
            'activeTab'        => $tab,
            'tabs'             => self::TABS,
            'documentSlots'    => self::DOCUMENT_SLOTS,
            'categoryPath'     => $product->category_id ? $paths->path((int) $product->category_id) : '',
            'additionalCats'   => $product->additionalCategories->map(fn ($c) => [
                'id' => $c->id, 'label' => $paths->path((int) $c->id) ?: $c->name,
            ])->values(),
            'materialTypes'    => $materialTypes,
            'currentType'      => $currentType,
            'specs'            => is_array($specs) ? $specs : [],
            'faqs'             => is_array($product->faqs) ? $product->faqs : [],
            'tagsList'         => is_array($tags) ? array_values($tags) : [],
            'warehouseStock'   => $warehouseStock,
            'boms'             => $boms,
            'canonicalProduct' => $canonicalProduct,
            'gateway'          => $this->gatewayCommission(),
            'ivaRate'          => (float) Setting::get('ecommerce.iva_rate', 16),
            'usdRate'          => (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5),
            'canEdit'          => $this->can('products', 'edit'),
            'canCreate'        => $this->can('products', 'create'),
            'canDelete'        => $this->can('products', 'delete'),
            'canSeeCosts'      => class_exists(SapUi::class) && method_exists(SapUi::class, 'canSeeCosts') ? SapUi::canSeeCosts() : true,
            'hasMaterialTypes' => Schema::hasTable('material_types') && Schema::hasColumn('products', 'material_type_id'),
            'fromProduct'      => null,
            'lock'             => null,
            'lockRequestedEdit' => false,
            'isAdmin'          => (bool) optional(auth()->user())->isAdmin(),
            'blockCount'       => $this->blockCount($product),
            'draft'            => $this->ownDraft($product),
            'specTemplates'    => CategorySpecTemplate::available() ? CategorySpecTemplate::forCategory($product->category_id ? (int) $product->category_id : null) : [],
            'hasSpecTemplates' => CategorySpecTemplate::available(),
        ];
    }

    /** Borrador propio (versión aparte) del producto, con su tabla de cambios y el estado para retomarlo. */
    private function ownDraft(Products $product): ?array
    {
        if (!$product->exists || !auth()->id() || !Schema::hasTable('product_drafts')) {
            return null;
        }
        $draft = ProductDraft::with('user')->where('product_id', $product->id)->where('user_id', auth()->id())->first();

        return $draft ? DraftController::summary($draft, $product) + ['state' => $draft->payload['state'] ?? null] : null;
    }

    /** Tipos de material (tabla de CORE). Si aún no existe la migración, lista vacía. */
    private function materialTypes(): array
    {
        if (!Schema::hasTable('material_types')) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('material_types')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'description', 'is_active'])
            ->map(fn ($t) => [
                'id' => (int) $t->id, 'code' => $t->code, 'name' => $t->name,
                'description' => $t->description, 'is_active' => (bool) $t->is_active,
            ])->all();
    }

    /**
     * Comisión de la pasarela para el margen estimado: la del primer método de pago activo que tenga
     * comisión configurada en Tienda › Métodos de pago (details.comision_percent / comision_fija).
     */
    private function gatewayCommission(): ?array
    {
        return ProductObjectPage::gatewayCommission();
    }

    private function can(string $module, string $action): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasPermission($module, $action);
    }
}

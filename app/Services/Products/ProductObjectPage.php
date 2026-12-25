<?php

namespace App\Services\Products;

use App\Http\Controllers\Backend\ProductsV2\FichaController;
use App\Http\Controllers\Backend\ProductsV2\HistoryController;
use App\Models\CategorySpecTemplate;
use App\Models\Collection;
use App\Models\HomeSection;
use App\Models\PaymentMethod;
use App\Models\ProductSectionAssignment;
use App\Models\Products;
use App\Models\Setting;
use App\Models\WarehouseProductStock;
use App\Support\CategoryPaths;
use App\Support\SapUi;
use App\Support\UploadPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Producto en «modo ver» (tablero 15 · ProductoVer.dc.html): arma TODO lo que pinta la página de objeto SAP.
 *
 * La vista solo recorre este arreglo; aquí vive la lógica (formatos, margen, semáforos, permisos de costos).
 * Un dato sin fuente real se deja en null y la vista lo pinta «—». Los campos del diseño que no tienen columna
 * en la base se listan en `gaps` (para el reporte; no se muestran).
 *
 * Contrato: side-session-notes/…/contrato-producto-modo-ver.md
 */
class ProductObjectPage
{
    public const PILL_OK   = ['fg' => '#15803d', 'bg' => '#e6f4ea', 'dot' => '#16a34a'];
    public const PILL_NO   = ['fg' => '#4b5563', 'bg' => '#f0f1f3', 'dot' => '#9ca3af'];
    public const PILL_BLUE = ['fg' => '#1d4ed8', 'bg' => '#e8effd', 'dot' => '#2563eb'];
    public const PILL_BAD  = ['fg' => '#b91c1c', 'bg' => '#fde8e8', 'dot' => '#dc2626'];

    /** availability => [texto, fg, bg, dot] (PV_AV del diseño). */
    public const AVAILABILITY = [
        'draft'        => ['Borrador', '#6b7280', '#f0f1f3', '#6b7280'],
        'available'    => ['Disponible', '#15803d', '#e6f4ea', '#16a34a'],
        'on_order'     => ['Sobre pedido', '#a16207', '#fef3c7', '#d97706'],
        'out_of_stock' => ['Agotado', '#b91c1c', '#fde8e8', '#dc2626'],
        'discontinued' => ['Descontinuado', '#6d28d9', '#f1ebfd', '#7c3aed'],
    ];

    /** Pestañas del modo ver: [clave, etiqueta, icono] (PV_TABS del diseño). */
    public const TABS = [
        ['informacion', 'Información básica', 'info'],
        ['imagenes', 'Imágenes', 'img'],
        ['precio', 'Precio e inventario', 'price'],
        ['organizacion', 'Organización', 'org'],
        ['especificaciones', 'Especificaciones y documentación', 'spec'],
        ['bloques', 'Bloques', 'block'],
        ['registro', 'Registro', 'clock'],
    ];

    public const CURRENCIES = ['MXN' => 'Peso mexicano', 'USD' => 'Dólar estadounidense'];

    /** Estados de pedido de la tienda que cuentan como venta. */
    private const SOLD_ORDER_STATUSES = ['pagado', 'en_preparacion', 'enviado', 'entregado'];

    private Products $p;
    private array $ctx;
    private string $cur;
    /** @var array<int,string> */
    private array $gaps = [];
    private ?array $history = null;

    /**
     * @param array{canEdit?:bool,canDelete?:bool,canCreate?:bool,canSeeCosts?:bool,ivaRate?:float,gateway?:?array} $ctx
     *        Lo que falte se calcula con el usuario en sesión y los ajustes.
     */
    public static function build(Products $product, array $ctx = []): array
    {
        return (new self($product, $ctx))->payload();
    }

    /**
     * Comisión de la pasarela para el margen estimado: el primer método de pago activo con comisión configurada
     * en Tienda › Métodos de pago (details.comision_percent / comision_fija). La usa también la ficha.
     */
    public static function gatewayCommission(): ?array
    {
        $method = PaymentMethod::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->first(fn ($m) => is_array($m->details) && filled($m->details['comision_percent'] ?? null));

        if (!$method) {
            return null;
        }

        return [
            'name'    => $method->name,
            'percent' => (float) $method->details['comision_percent'],
            'fixed'   => (float) ($method->details['comision_fija'] ?? 0),
        ];
    }

    private function __construct(Products $product, array $ctx)
    {
        $product->loadMissing([
            'category', 'brand', 'images', 'documents', 'suppliers',
            'additionalCategories:product_categories.id,product_categories.name',
        ]);
        $this->p = $product;

        $user = auth()->user();
        $can = fn (string $a) => $user !== null && $user->hasPermission('products', $a);
        $this->ctx = $ctx + [
            'canEdit'     => $can('edit'),
            'canDelete'   => $can('delete'),
            'canCreate'   => $can('create'),
            'canSeeCosts' => SapUi::canSeeCosts(),
            'ivaRate'     => (float) Setting::get('ecommerce.iva_rate', 16),
        ];
        if (!array_key_exists('gateway', $this->ctx)) {
            $this->ctx['gateway'] = self::gatewayCommission();
        }
        $this->cur = strtoupper((string) ($product->currency ?: 'MXN'));
    }

    private function payload(): array
    {
        $p = $this->p;
        $paths = new CategoryPaths();
        $type = $this->materialType();
        $supplier = $this->primarySupplier();
        $wh = $this->warehouses();
        $m = $this->margin();
        $av = $this->availability();
        $hist = $this->historySummary();
        $images = $this->images();
        $docs = $this->documents();
        $catLabel = $p->category_id ? ($paths->path((int) $p->category_id) ?: optional($p->category)->name) : null;
        $unit = $p->stock_unit ? Str::ucfirst((string) $p->stock_unit) : null;
        $unitPlural = $this->unitPlural($p->stock_unit);
        $statePill = $p->is_active ? self::PILL_OK : self::PILL_NO;
        $stateText = $p->is_active ? 'Activo' : 'Inactivo';
        $whSub = $wh['rows']
            ? implode(' · ', array_map(fn ($r) => $r['name'] . ' ' . $r['qty'], $wh['rows']))
            : null;
        $supplierSku = $supplier ? ($supplier->pivot->sku ?: null) : null;
        $supplierSku = $supplierSku ?: ($p->supplier_sku ?: null);

        $typeChip = $type ? [['t' => $type['code'], 'tip' => 'Clave del tipo de material', 'kind' => 'type']] : [];
        $catChip = $catLabel ? [['t' => $catLabel, 'tip' => 'Categoría principal: ' . $catLabel, 'kind' => 'cat']] : [];
        $storeUrl = $p->slug && Route::has('product.show') ? route('product.show', $p->slug) : null;

        // ---- Encabezado
        $header = [
            'id'         => $p->id,
            'sku'        => $p->sku,
            'name'       => $p->name,
            'typeCode'   => $type['code'] ?? null,
            'typeName'   => $type['name'] ?? null,
            'cover'      => isset($images[0]) ? ['url' => $images[0]['url'], 'file' => $images[0]['file'], 'alt' => $images[0]['alt']] : $this->productCover(),
            'updated'    => $this->dt($p->updated_at),
            'updatedBy'  => $hist['updatedBy'],
            'slug'       => $p->slug,
            'storeUrl'   => $storeUrl,
            'editUrl'    => route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']),
            'copyUrl'    => Route::has('admin.products-v2.create') ? route('admin.products-v2.create', ['from' => $p->id]) : null,
            'historyUrl' => Route::has('admin.products-v2.history') ? route('admin.products-v2.history', $p->id) : null,
            'listUrl'    => route('admin.products-v2.index'),
        ];

        // ---- Mosaicos
        $canCost = $this->ctx['canSeeCosts'];
        $tiles = [
            $this->tile('Precio', $this->moneyBare($p->price), $this->cur . ' · ' . ($p->price_includes_tax ? 'IVA incluido ' : 'más IVA ') . $this->num($this->ctx['ivaRate']) . ' %', 'precio'),
            $this->tile(
                'Costo',
                $canCost ? $this->moneyBare($p->cost) : null,
                $canCost ? ($supplier && $supplier->pivot->cost !== null ? $this->cur . ' · proveedor ' . $this->moneyBare($supplier->pivot->cost) : $this->cur) : 'Sin permiso para ver costos',
                'precio'
            ),
            $this->tile(
                'Margen',
                $m['pct'] !== null ? $this->pct($m['pct']) : null,
                $m['pct'] !== null ? $m['tag'] . ($m['markup'] !== null ? ' · markup ' . $this->pct($m['markup']) : '') : ($canCost ? 'Sin precio o costo' : 'Sin permiso para ver costos'),
                'precio',
                [1 => 'bad', 2 => 'warn', 3 => 'good'][$m['level']] ?? 'default'
            ),
            $this->tile(
                'Existencia total',
                $this->int($wh['total']['qty']) . ' ' . $this->unitPlural($p->stock_unit, $wh['total']['qty']),
                trim(($whSub ? $whSub . ' · ' : '') . 'apartado ' . $this->int($wh['total']['reserved'])),
                'precio'
            ),
            $this->tile('Disponibilidad', $av['t'], $p->lead_time_text ? 'Entrega ' . $p->lead_time_text : null, 'precio', 'default', $av['pill']),
            $this->tile('Estado', $stateText, $p->publish_on_website ? 'Publicado en sitio web' : 'No publicado', 'informacion', 'default', $statePill),
        ];

        // ---- Pestañas
        $counts = ['imagenes' => (string) count($images), 'especificaciones' => (string) count(array_filter($docs, fn ($d) => $d['has']))];
        $tabs = array_map(fn ($t) => ['key' => $t[0], 'label' => $t[1], 'icon' => $t[2], 'count' => $counts[$t[0]] ?? null], self::TABS);

        // ---- Información básica
        $gen = [
            $this->row('Nombre', $p->name, ['strong' => true]),
            $this->row('Tipo de material', null, ['chips' => $typeChip, 'sub' => $type['name'] ?? null]),
            $this->row('SKU', $p->sku, ['mono' => true, 'strong' => true]),
            $this->row('Slug (URL)', $p->slug ? '…/producto/' . $p->slug : null, ['href' => $storeUrl]),
            $this->row('Marca', optional($p->brand)->name),
            $this->row('Categoría principal', null, ['chips' => $catChip]),
            $this->row('Modelo', $p->model, ['mono' => true]),
            $this->row('Unidad de medida', $unit),
            $this->row('Proveedor', $supplier->company_name ?? null),
            $this->row('SKU del proveedor', $supplierSku, ['mono' => true]),
        ];
        $state = [
            $this->row('Estado', $stateText, ['pill' => $statePill]),
            $this->row('Disponibilidad', $av['t'], ['pill' => $av['pill']]),
            $this->row('En sitio web', $p->publish_on_website ? 'Publicado' : 'No publicado', ['pill' => $p->publish_on_website ? self::PILL_OK : self::PILL_NO]),
            $this->row('Existencia', $this->int($wh['total']['qty']) . ' ' . $this->unitPlural($p->stock_unit, $wh['total']['qty']), ['strong' => true, 'sub' => $whSub]),
            $this->row('Creado', $this->dt($p->created_at), ['sub' => $hist['createdBy']]),
            $this->row('Modificado', $this->dt($p->updated_at), ['sub' => $hist['updatedBy']]),
        ];
        $longHtml = trim((string) $p->description) !== '' ? (string) $p->description : null;
        $desc = [
            'short'    => filled($p->short_description) ? (string) $p->short_description : null,
            'longHtml' => $longHtml,
            'chars'    => mb_strlen((string) $p->short_description) + mb_strlen(trim(html_entity_decode(strip_tags((string) $p->description)))),
        ];
        $this->gap('Información básica › Descripción: viñetas clave/valor (no hay campo; la descripción larga es HTML libre)');

        $supplierCard = null;
        if ($supplier) {
            $st = [
                'active'    => ['Activo', self::PILL_OK],
                'inactive'  => ['Inactivo', self::PILL_NO],
                'suspended' => ['Suspendido', self::PILL_BAD],
            ][$supplier->status] ?? [($supplier->status ? Str::headline($supplier->status) : null), self::PILL_NO];
            $supplierCard = [
                'rows' => [
                    $this->row('Razón social', $supplier->company_name, ['strong' => true]),
                    $this->row('Estado', $st[0], ['pill' => $st[1]]),
                    $this->row('RFC', $supplier->rfc, ['mono' => true]),
                    $this->row('Contacto', $supplier->contact_name, ['sub' => $supplier->phone ?: null]),
                    $this->row('SKU del proveedor', $supplier->pivot->sku, ['mono' => true]),
                    $this->row('Costo del proveedor', $canCost ? $this->money($supplier->pivot->cost) : null),
                    $this->row('Días de entrega', $supplier->pivot->lead_time_days !== null ? $this->int($supplier->pivot->lead_time_days) . ' días' : null),
                ],
                'href' => Route::has('admin.suppliers.show') ? route('admin.suppliers.show', $supplier->id) : null,
            ];
        }

        // ---- Precio e inventario
        $priceRows = [
            $this->row('Precio de venta', $this->money($p->price), ['strong' => true]),
            $this->row('Precio de comparación', $this->money($p->compare_price), ['strike' => true, 'sub' => $p->compare_price ? 'se muestra tachado' : null]),
            $this->row('Costo', $canCost ? $this->money($p->cost) : null, ['sub' => $canCost ? null : 'Sin permiso para ver costos']),
            $this->row('Moneda', $this->cur, ['sub' => self::CURRENCIES[$this->cur] ?? null]),
            $this->row('IVA', $p->price_includes_tax ? 'Incluido en el precio' : 'Se suma al precio', ['pill' => $p->price_includes_tax ? self::PILL_OK : self::PILL_NO, 'sub' => $this->num($this->ctx['ivaRate']) . ' %']),
        ];
        $availableQty = $wh['total']['available'];
        $reorder = $p->reorder_point !== null ? (float) $p->reorder_point : null;
        $replenish = [
            $this->row('Unidad de medida', $unit),
            $this->row('Punto de reorden', $reorder !== null ? $this->int($reorder) . ' ' . $this->unitPlural($p->stock_unit, $reorder) : null, ['sub' => $reorder !== null ? ($availableQty > $reorder ? 'arriba del mínimo' : 'en el mínimo') : null]),
            $this->row('Tiempo de entrega', $p->lead_time_text),
            $this->row('Disponibilidad', $av['t'], ['pill' => $av['pill']]),
        ];
        $ship = $p->shippingInfo();
        // Igual que la ficha de la tienda: si una pieza alcanza el mínimo, no se cotiza flete.
        $shipFree = $ship['qualifies'] && ! $p->is_discontinued;
        $needsFreight = $ship['quoted'] && ! $shipFree;
        $shipping = [
            $this->row('Costo de envío adicional', $p->shipping_cost !== null ? $this->money($p->shipping_cost) : null),
            $this->row('Envío gratis a partir de', $p->free_shipping_threshold !== null ? $this->money($p->free_shipping_threshold) : null),
            $this->row('Peso de envío', $p->weight !== null && (float) $p->weight > 0 ? $this->num((float) $p->weight) . ' kg' : null),
            $this->row('Requiere flete', $needsFreight ? 'Sí' : 'No', ['pill' => $needsFreight ? self::PILL_BLUE : self::PILL_NO, 'sub' => $needsFreight ? 'se cotiza aparte' : ($shipFree ? 'envío gratis: su precio alcanza el mínimo' : null)]),
        ];

        // ---- Organización
        $addCats = $p->additionalCategories->map(function ($c) use ($paths) {
            $t = $paths->path((int) $c->id) ?: $c->name;

            return ['t' => $t, 'tip' => 'Categoría adicional: ' . $t, 'kind' => 'catAlt'];
        })->values()->all();
        $tags = $this->tags();
        $tagChips = array_map(fn ($t) => ['t' => $t, 'tip' => 'Etiqueta: ' . $t, 'kind' => 'tag'], $tags);
        $cls = [
            $this->row('Tipo de material', null, ['chips' => $typeChip, 'sub' => $type['name'] ?? null]),
            $this->row('Categoría principal', null, ['chips' => $catChip]),
            $this->row('Categorías adicionales', null, ['chips' => $addCats]),
            $this->row('Colecciones', null, ['chips' => array_map(fn ($c) => ['t' => $c, 'tip' => 'Colección: ' . $c, 'kind' => 'tag'], $this->collections())]),
            $this->row('Marca', optional($p->brand)->name),
        ];
        $visDef = [
            ['publish_on_website', 'Publicar en sitio web'],
            ['show_in_merchant_center', 'Google Merchant Center'],
            ['is_featured', 'Destacado'],
            ['is_new', 'Nuevo'],
            ['accepts_msi', 'Meses sin intereses'],
        ];
        $vis = array_map(fn ($v) => $this->row($v[1], $p->{$v[0]} ? 'Sí' : 'No', ['pill' => $p->{$v[0]} ? self::PILL_OK : self::PILL_NO]), $visDef);
        $visOn = count(array_filter($visDef, fn ($v) => (bool) $p->{$v[0]}));
        $seoT = (string) $p->seo_title;
        $seoD = (string) $p->seo_description;
        $seo = [
            $this->row('Título SEO', $seoT, ['sub' => $seoT !== '' ? mb_strlen($seoT) . ' car.' : null]),
            $this->row('Meta descripción', $seoD, ['sub' => $seoD !== '' ? mb_strlen($seoD) . ' car.' : null]),
            $this->row('Slug (URL)', $p->slug, ['mono' => true]),
        ];
        $seoOk = $seoT !== '' && $seoD !== '' && mb_strlen($seoT) <= 60 && mb_strlen($seoD) <= 160;

        // ---- Registro
        $sales = $this->sales();
        $quotesOpen = $this->openQuotes();
        $log = [
            'rows' => [
                $this->row('ID interno', (string) $p->id, ['mono' => true]),
                $this->row('Creado', $this->dt($p->created_at), ['sub' => $hist['createdBy']]),
                $this->row('Última modificación', $this->dt($p->updated_at), ['sub' => $hist['updatedBy']]),
                $this->row('Origen', $hist['origin']),
                $this->row('Cotizaciones abiertas', $quotesOpen !== null ? (string) $quotesOpen : null, ['href' => $quotesOpen !== null && Route::has('admin.quotes.index') ? route('admin.quotes.index') : null]),
                $this->row('Vendidas (12 meses)', $sales ? $this->int($sales['units']) . ' ' . $this->unitPlural($p->stock_unit, $sales['units']) : null, ['sub' => $sales && $sales['amount'] ? $this->money($sales['amount']) : null]),
                $this->row('Última venta', $sales['lastDate'] ?? null, ['sub' => !empty($sales['lastOrder']) ? 'Pedido ' . $sales['lastOrder'] : null]),
                $this->row('Historial', $header['historyUrl'] ? 'Ver todos los cambios' : null, ['href' => $header['historyUrl']]),
            ],
            'changes'     => $hist['changes'],
            'historyHref' => $header['historyUrl'],
        ];

        return [
            'header'    => $header,
            'tiles'     => $tiles,
            'tabs'      => $tabs,
            'statePill' => ['t' => $stateText] + $statePill,
            'info'      => ['gen' => $gen, 'state' => $state, 'desc' => $desc, 'supplier' => $supplierCard],
            'images'    => ['items' => $images],
            'price'     => [
                'currency'   => $this->cur,
                'rows'       => $priceRows,
                'margin'     => ['pct' => $m['pct'], 'level' => $m['level'], 'tag' => $m['tag'], 'widthPct' => $m['width'], 'rows' => $m['rows']],
                'warehouses' => $wh + ['unit' => $unit, 'movementsHref' => Route::has('admin.inventory.index') ? route('admin.inventory.index', ['product_id' => $p->id]) : null],
                'replenish'  => $replenish,
                'shipping'   => $shipping,
            ],
            'org' => [
                'cls'      => $cls,
                'tags'     => $tagChips,
                'tagRows'  => [
                    $this->row('Etiquetas', count($tags) ? count($tags) . ' ' . (count($tags) === 1 ? 'etiqueta' : 'etiquetas') : null),
                    $this->row('Se usan en', 'Búsqueda y filtros de la tienda'),
                ],
                'vis'      => $vis,
                'visOn'    => $visOn,
                'visAll'   => count($visDef),
                'seo'      => $seo,
                'seoState' => $seoOk ? 'Completo' : 'Revisar',
            ],
            'specs'  => $this->specs() + ['docs' => $docs],
            'blocks' => ['zones' => $this->blocks()],
            'log'    => $log,
            'perm'   => [
                'canEdit'     => (bool) $this->ctx['canEdit'],
                'canDelete'   => (bool) $this->ctx['canDelete'],
                'canCreate'   => (bool) $this->ctx['canCreate'],
                'canSeeCosts' => (bool) $canCost,
            ],
            'gaps' => array_values(array_unique($this->gaps)),
        ];
    }

    // ------------------------------------------------------------------ secciones

    private function materialType(): ?array
    {
        $id = $this->p->material_type_id ?? null;
        if (!$id || !Schema::hasTable('material_types')) {
            return null;
        }
        $t = DB::table('material_types')->where('id', $id)->first(['code', 'name']);

        return $t ? ['code' => $t->code, 'name' => $t->name] : null;
    }

    /** Proveedor principal (pivote is_primary); si ninguno lo es, el primero. */
    private function primarySupplier()
    {
        $s = $this->p->suppliers;

        return $s->first(fn ($x) => (bool) $x->pivot->is_primary) ?? $s->first();
    }

    private function availability(): array
    {
        $a = self::AVAILABILITY[$this->p->availability] ?? null;
        if (!$a) {
            return ['t' => $this->p->availability ? (string) $this->p->availability_label : null, 'pill' => self::PILL_NO];
        }

        return ['t' => $a[0], 'pill' => ['fg' => $a[1], 'bg' => $a[2], 'dot' => $a[3]]];
    }

    /** Existencia por almacén: saldo de warehouse_product_stock, apartado de stock_reservations (activas). */
    private function warehouses(): array
    {
        $this->gap('Precio e inventario › Almacenes: clave corta del almacén (QRO/MTY) — la tabla warehouses no tiene columna de clave');

        $rows = [];
        $tq = 0.0;
        $tr = 0.0;
        if ($this->p->exists) {
            $reserved = [];
            $unassigned = 0.0;
            if (Schema::hasTable('stock_reservations')) {
                $res = DB::table('stock_reservations')
                    ->where('product_id', $this->p->id)
                    ->where('status', 'activa')
                    ->groupBy('warehouse_id')
                    ->selectRaw('warehouse_id, SUM(quantity) as reserved')
                    ->get();
                foreach ($res as $r) {
                    if ($r->warehouse_id === null) {
                        $unassigned += (float) $r->reserved;
                    } else {
                        $reserved[(int) $r->warehouse_id] = (float) $r->reserved;
                    }
                }
            }
            $hasLoc = Schema::hasColumn('warehouse_product_stock', 'location_id') && Schema::hasTable('warehouse_locations');
            $stock = WarehouseProductStock::with($hasLoc ? ['warehouse:id,name', 'location:id,code,name'] : ['warehouse:id,name'])
                ->where('product_id', $this->p->id)
                ->orderBy('warehouse_id')
                ->get();
            foreach ($stock as $s) {
                $q = (float) $s->quantity;
                $r = $reserved[(int) $s->warehouse_id] ?? 0.0;
                $loc = $hasLoc && $s->location ? trim(($s->location->code ?: '') . ($s->location->name && $s->location->name !== $s->location->code ? ' · ' . $s->location->name : '')) : null;
                $rows[] = [
                    'code'      => null,
                    'name'      => $s->warehouse->name ?? ('Almacén ' . $s->warehouse_id),
                    'qty'       => $this->int($q),
                    'reserved'  => $this->int($r),
                    'available' => $this->int($q - $r),
                    'location'  => $loc ?: null,
                ];
                $tq += $q;
                $tr += $r;
            }
            $tr += $unassigned;
        }

        // Sin saldos por almacén: el total es la existencia del producto (columna stock).
        if (!$rows) {
            $tq = (float) ($this->p->stock ?? 0);
        }

        return [
            'rows'  => $rows,
            'total' => ['qty' => $tq, 'reserved' => $tr, 'available' => $tq - $tr],
        ];
    }

    /** Margen con las mismas reglas del diseño/ficha: precio capturado con o sin IVA, comisión de la pasarela estimada. */
    private function margin(): array
    {
        $p = $this->p;
        $r = (float) $this->ctx['ivaRate'];
        $price = $p->price !== null ? (float) $p->price : null;
        $cost = $this->ctx['canSeeCosts'] && $p->cost !== null && (float) $p->cost > 0 ? (float) $p->cost : null;
        $out = ['pct' => null, 'markup' => null, 'level' => 0, 'tag' => null, 'width' => 0, 'rows' => []];
        $row = fn ($l, $v, $o = []) => ['l' => $l, 'v' => $v, 'strong' => $o['strong'] ?? false, 'est' => $o['est'] ?? false, 'sep' => $o['sep'] ?? false];

        if (!$price || $price <= 0) {
            $out['rows'] = [$row('Precio de venta (sin IVA)', null)];

            return $out;
        }

        $withIva = $p->price_includes_tax ? $price : $price * (1 + $r / 100);
        $base = $withIva / (1 + $r / 100);
        $compare = $p->compare_price !== null && (float) $p->compare_price > 0 ? (float) $p->compare_price : null;
        $kBase = $compare ? ($p->price_includes_tax ? $compare : $compare * (1 + $r / 100)) / (1 + $r / 100) : null;
        $gw = $this->ctx['gateway'];
        $comm = $gw ? $withIva * $gw['percent'] / 100 + $gw['fixed'] : null;

        $rows = [
            $row('Precio de venta (sin IVA)', $this->money($base)),
            $row('IVA ' . $this->num($r) . ' %', '+ ' . $this->money($withIva - $base)),
            $row('Precio con IVA', $this->money($withIva), ['strong' => true]),
        ];

        if ($cost === null) {
            $rows[] = $row('Costo', null, ['sep' => true]);
            $out['rows'] = $rows;

            return $out;
        }

        $util = $base - $cost;
        $mPct = $util / $base * 100;
        $markup = $util / $cost * 100;
        $level = $mPct < 15 ? 1 : ($mPct < 30 ? 2 : 3);
        $net = $comm !== null ? $util - $comm : null;

        $rows[] = $row('Costo', '− ' . $this->money($cost), ['sep' => true]);
        $rows[] = $row('Utilidad bruta por pieza', $this->money($util), ['strong' => true]);
        $rows[] = $row('Margen · Markup', $this->pct($mPct) . ' · ' . $this->pct($markup));
        $rows[] = $row('Descuento vs. precio de comparación', $kBase && $kBase > $base ? '− ' . $this->pct(($kBase - $base) / $kBase * 100) : null);
        $rows[] = $row('Utilidad y margen sin descuento', $kBase && $kBase > $base ? $this->money($kBase - $cost) . ' · ' . $this->pct(($kBase - $cost) / $kBase * 100) : null);
        $rows[] = $row('Comisión de pasarela', $comm !== null ? '− ' . $this->money($comm) : null, ['sep' => true, 'est' => true]);
        $rows[] = $row('Utilidad neta estimada', $net !== null ? $this->money($net) . ' · ' . $this->pct($net / $base * 100) : null, ['strong' => true, 'est' => true]);

        return [
            'pct'    => round($mPct, 1),
            'markup' => round($markup, 1),
            'level'  => $level,
            'tag'    => ['', 'Margen bajo', 'Margen medio', 'Margen sano'][$level],
            'width'  => max(4, min(100, $mPct * 2)),
            'rows'   => $rows,
        ];
    }

    private function images(): array
    {
        $imgs = $this->p->images->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
        $out = [];
        foreach ($imgs as $i => $img) {
            $out[] = [
                'url'   => $img->url,
                'file'  => $this->basename($img->image_url),
                'meta'  => $this->imageMeta($img->image_url),
                'alt'   => filled($img->alt_text) ? $img->alt_text : ($i === 0 && filled($this->p->cover_image_alt) ? $this->p->cover_image_alt : null),
                'cover' => $i === 0,
                'pos'   => $i + 1,
            ];
        }

        return $out;
    }

    private function productCover(): ?array
    {
        $u = $this->p->cover_image_url;
        if (!$u) {
            return null;
        }

        return ['url' => UploadPath::url($u), 'file' => $this->basename($u), 'alt' => $this->p->cover_image_alt ?: null];
    }

    /** «1200×900 · 180 KB» leído del archivo si está en este servidor; si no, ''. */
    private function imageMeta(?string $path): string
    {
        $full = $this->localFile($path);
        if (!$full) {
            return '';
        }
        $parts = [];
        $dim = @getimagesize($full);
        if ($dim && $dim[0]) {
            $parts[] = $dim[0] . '×' . $dim[1];
        }
        $parts[] = $this->bytes((int) @filesize($full));

        return implode(' · ', $parts);
    }

    private function documents(): array
    {
        $byType = $this->p->documents->keyBy('type');
        $out = [];
        foreach (FichaController::DOCUMENT_SLOTS as $slot) {
            [$type, $label] = $slot;
            $d = $byType->get($type);
            $full = $d ? $this->localFile($d->path) : null;
            $out[] = [
                't'    => $label,
                'file' => $d->original_name ?? null,
                'url'  => $d ? $d->url : null,
                'size' => $full ? $this->bytes((int) @filesize($full)) : null,
                'date' => $d && $d->created_at ? \Illuminate\Support\Carbon::parse($d->created_at)->format('d/m/Y') : null,
                'has'  => (bool) $d,
            ];
        }

        return $out;
    }

    /** Especificaciones: plantilla de la categoría (con unidad) + las propias del producto; un solo grupo. */
    private function specs(): array
    {
        $this->gap('Especificaciones › grupos (Eléctricas, Desempeño, Combustible, Construcción): las especificaciones se guardan planas; se muestran en un solo grupo');

        $raw = $this->p->specifications;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        $values = [];
        foreach (is_array($raw) ? $raw : [] as $k => $v) {
            if (is_array($v)) {
                $k = $v['key'] ?? $v['name'] ?? $k;
                $v = $v['value'] ?? '';
            }
            if (!is_string($k) || trim($k) === '') {
                continue;
            }
            $values[mb_strtolower(trim($k))] = [trim($k), is_scalar($v) ? trim((string) $v) : ''];
        }

        $template = CategorySpecTemplate::available() && $this->p->category_id
            ? CategorySpecTemplate::forCategory((int) $this->p->category_id)
            : [];

        $rows = [];
        foreach ($template as $t) {
            $key = mb_strtolower($t['name']);
            $v = $values[$key][1] ?? '';
            unset($values[$key]);
            $rows[] = ['l' => $t['name'], 'v' => $v !== '' ? $v : null, 'u' => $v !== '' ? ($t['unit'] ?: null) : null];
        }
        foreach ($values as [$l, $v]) {
            $rows[] = ['l' => $l, 'v' => $v !== '' ? $v : null, 'u' => null];
        }

        $n = count(array_filter($rows, fn ($r) => $r['v'] !== null));
        $groups = $rows ? [['t' => 'Especificaciones', 'n' => $n . ' de ' . count($rows), 'rows' => $rows]] : [];

        return ['groups' => $groups, 'sub' => $n . ' de ' . count($rows) . ' con valor'];
    }

    /** Bloques del producto por zona (misma fuente que el panel de Bloques: product_section_assignments). */
    private function blocks(): array
    {
        $zones = [
            HomeSection::ZONE_STACK   => ['t' => 'Pila principal', 'd' => 'Bloques a todo el ancho, debajo de la ficha del producto.', 'items' => []],
            HomeSection::ZONE_SIDEBAR => ['t' => 'Columna lateral', 'd' => 'Junto al producto, arriba de «Medios de pago».', 'items' => []],
        ];
        if ($this->p->exists && Schema::hasTable('product_section_assignments')) {
            $rows = ProductSectionAssignment::where('product_id', $this->p->id)
                ->with('section')
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->filter(fn ($a) => $a->section);
            foreach ($rows as $a) {
                $s = $a->section;
                $z = $s->zone ?: HomeSection::ZONE_STACK;
                if (!isset($zones[$z])) {
                    $z = HomeSection::ZONE_STACK;
                }
                $tpl = $s->page === HomeSection::PAGE_PRODUCT_TEMPLATE;
                $zones[$z]['items'][] = [
                    'n'        => (string) (count($zones[$z]['items']) + 1),
                    't'        => $s->name ?: ($s->title ?: Str::headline((string) $s->type) . ' #' . $s->id),
                    'kind'     => $tpl ? 'Plantilla' : 'Propia',
                    'kindTone' => $tpl ? 'tpl' : 'own',
                    'visible'  => (bool) $a->is_visible,
                ];
            }
        }

        return array_values(array_map(function ($z) {
            $vis = count(array_filter($z['items'], fn ($i) => $i['visible']));
            $z['cnt'] = $vis . ' de ' . count($z['items']) . ' visibles';

            return $z;
        }, $zones));
    }

    private function tags(): array
    {
        $t = $this->p->tags;
        if (is_string($t)) {
            $t = json_decode($t, true);
        }

        return array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : '', is_array($t) ? $t : []), fn ($x) => $x !== ''));
    }

    /** Colecciones donde aparece el producto: manuales (collection_products) y automáticas (sus reglas). */
    private function collections(): array
    {
        if (!$this->p->exists || !Schema::hasTable('collections')) {
            return [];
        }
        $names = [];
        try {
            foreach (Collection::with('rules')->orderBy('sort_order')->orderBy('name')->get() as $c) {
                $in = $c->type === 'manual'
                    ? DB::table('collection_products')->where('collection_id', $c->id)->where('product_id', $this->p->id)->exists()
                    : $c->containsProduct((int) $this->p->id); // reglas/grupos + incluidos − excluidos
                if ($in) {
                    $names[] = $c->name;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $names;
    }

    /** Creado por / modificado por / origen y los últimos 8 cambios: misma bitácora que el Historial v2. */
    private function historySummary(): array
    {
        $out = ['createdBy' => null, 'updatedBy' => null, 'origin' => null, 'changes' => []];
        if (!$this->p->exists || !Schema::hasTable('system_logs')) {
            return $out;
        }
        try {
            $data = app(HistoryController::class)->data(Request::create('/', 'GET'), (int) $this->p->id)->getData(true);
        } catch (\Throwable $e) {
            report($e);

            return $out;
        }
        $entries = $data['entries'] ?? [];
        if (!$entries) {
            return $out;
        }
        $created = collect($entries)->firstWhere('field', '__created');
        $out['createdBy'] = $created['user_name'] ?? null;
        $out['origin'] = $created && ($created['source'] ?? 'sin_registrar') !== 'sin_registrar' ? $created['source_label'] : null;
        $out['updatedBy'] = $entries[0]['user_name'] ?? null;
        $out['changes'] = array_map(fn ($e) => [
            'date'   => $e['performed_at'] ? $this->dt(\Illuminate\Support\Carbon::parse($e['performed_at'])) : null,
            'user'   => $e['user_name'] ?: 'Sistema',
            'field'  => $e['label'],
            'before' => ($e['old_display'] ?? '') !== '' ? $e['old_display'] : '—',
            'after'  => ($e['new_display'] ?? '') !== '' ? $e['new_display'] : '—',
        ], array_slice($entries, 0, 8));

        return $out;
    }

    /** Cotizaciones abiertas (borrador o enviada) que llevan este producto. */
    private function openQuotes(): ?int
    {
        if (!$this->p->exists || !Schema::hasTable('quote_items') || !Schema::hasTable('quotes')) {
            return null;
        }

        return (int) DB::table('quote_items')
            ->join('quotes', 'quotes.id', '=', 'quote_items.quote_id')
            ->where('quote_items.product_id', $this->p->id)
            ->whereIn('quotes.status', ['draft', 'sent'])
            ->distinct()
            ->count('quotes.id');
    }

    /** Ventas de la tienda (pedidos pagados en adelante) de los últimos 12 meses y la última venta. */
    private function sales(): ?array
    {
        if (!$this->p->exists || !Schema::hasTable('store_order_items') || !Schema::hasTable('store_orders')) {
            $this->gap('Registro › Vendidas (12 meses) / Última venta: no hay tabla de pedidos');

            return null;
        }
        $base = DB::table('store_order_items')
            ->join('store_orders', 'store_orders.id', '=', 'store_order_items.store_order_id')
            ->where('store_order_items.product_id', $this->p->id)
            ->whereIn('store_orders.status', self::SOLD_ORDER_STATUSES);

        $agg = (clone $base)->where('store_orders.created_at', '>=', now()->subMonths(12))
            ->selectRaw('COALESCE(SUM(store_order_items.quantity),0) as units, COALESCE(SUM(store_order_items.line_total),0) as amount')
            ->first();
        $last = (clone $base)->orderByDesc('store_orders.created_at')->first(['store_orders.created_at', 'store_orders.order_number']);

        return [
            'units'     => (float) ($agg->units ?? 0),
            'amount'    => (float) ($agg->amount ?? 0),
            'lastDate'  => $last ? \Illuminate\Support\Carbon::parse($last->created_at)->format('d/m/Y') : null,
            'lastOrder' => $last->order_number ?? null,
        ];
    }

    // ------------------------------------------------------------------ helpers

    private function row(string $l, $v, array $o = []): array
    {
        $v = is_string($v) ? trim($v) : $v;

        return [
            'l'      => $l,
            'v'      => ($v === null || $v === '') ? null : (string) $v,
            'sub'    => isset($o['sub']) && $o['sub'] !== '' ? (string) $o['sub'] : null,
            'mono'   => (bool) ($o['mono'] ?? false),
            'strong' => (bool) ($o['strong'] ?? false),
            'strike' => (bool) ($o['strike'] ?? false),
            'pill'   => ($v === null || $v === '') ? null : ($o['pill'] ?? null),
            'chips'  => array_values($o['chips'] ?? []),
            'href'   => $o['href'] ?? null,
        ];
    }

    private function tile(string $l, ?string $v, ?string $s, string $tab, string $tone = 'default', ?array $pill = null): array
    {
        return ['l' => $l, 'v' => $v, 's' => $s, 'tone' => $tone, 'pill' => $v !== null ? $pill : null, 'tab' => $tab];
    }

    private function gap(string $g): void
    {
        $this->gaps[] = $g;
    }

    /** $1,250.00 MXN (negativos con «−»). */
    private function money($n): ?string
    {
        if ($n === null || $n === '') {
            return null;
        }
        $n = (float) $n;

        return ($n < 0 ? '−' : '') . '$' . number_format(abs($n), 2) . ' ' . $this->cur;
    }

    /** Lo mismo sin la moneda (mosaicos). */
    private function moneyBare($n): ?string
    {
        $m = $this->money($n);

        return $m === null ? null : Str::beforeLast($m, ' ');
    }

    private function int($n): string
    {
        $n = (float) $n;

        return floor($n) == $n ? number_format($n) : number_format($n, 2);
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2), '0'), '.');
    }

    private function pct(float $n): string
    {
        return number_format($n, 1) . ' %';
    }

    private function dt($d): ?string
    {
        return $d ? $d->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i') : null;
    }

    private function unitPlural(?string $unit, $qty = null): string
    {
        $u = mb_strtolower(trim((string) $unit)) ?: 'pieza';
        if ($qty !== null && (float) $qty == 1.0) {
            return $u;
        }

        if (Str::endsWith($u, ['s', 'z']) || mb_strlen($u) <= 3) {
            return $u; // «kg», «m2», «pzas»: abreviaturas sin plural
        }

        return preg_match('/[aeiouáéíóú]$/u', $u) ? $u . 's' : $u . 'es';
    }

    private function basename(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        return basename(parse_url($path, PHP_URL_PATH) ?: $path);
    }

    private function localFile(?string $path): ?string
    {
        if (!$path || str_starts_with($path, 'http')) {
            return null;
        }
        try {
            $full = UploadPath::full($path);
        } catch (\Throwable $e) {
            return null;
        }

        return is_file($full) ? $full : null;
    }

    private function bytes(int $b): string
    {
        if ($b >= 1048576) {
            return number_format($b / 1048576, 1) . ' MB';
        }

        return max(1, (int) round($b / 1024)) . ' KB';
    }
}

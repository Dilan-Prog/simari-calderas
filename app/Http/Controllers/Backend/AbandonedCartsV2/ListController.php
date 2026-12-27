<?php

namespace App\Http\Controllers\Backend\AbandonedCartsV2;

use App\Http\Controllers\Controller;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Carritos abandonados v2 — «Índice de carritos abandonados» (Ecommerce-abandoned-carts.dc.html): hoja ALV con
 * indicadores, filtros (Buscar, Tipo, Sin actividad desde), variantes, lote y menú de fila. No se crean ni se editan:
 * solo se ven y se descartan.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'abandoned-carts-v2';

    public function index(Request $request)
    {
        $filters = CartCatalog::fieldFilters($request);
        $variant = (string) $request->query('variante', '');
        if ($variant === '' && ! $filters && ! $this->hasDefaultLayout()) {
            $variant = 'carritos'; // la pantalla abre en «Carritos +24h», como la clásica
        }

        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Carritos abandonados',
            'noun' => ['one' => 'carrito', 'many' => 'carritos'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por cliente, correo o teléfono…'],
                ['key' => 'tipo', 'label' => 'Tipo', 'all' => 'Carritos y checkouts', 'options' => [['value' => 'carrito', 'label' => 'Carritos abandonados'], ['value' => 'checkout', 'label' => 'Checkouts abandonados']]],
                ['key' => 'age', 'label' => 'Sin actividad desde', 'all' => 'Cualquier antigüedad', 'options' => array_merge(
                    self::ageOptions(), [['value' => 'reciente', 'label' => 'Entre 2 y 24 horas']],
                )],
            ],
            'variants' => [
                ['slug' => 'carritos', 'name' => 'Carritos +24h', 'desc' => 'Vista por defecto de la pantalla', 'query' => ['tipo' => 'carrito', 'age' => 'h24']],
                ['slug' => 'checkouts', 'name' => 'Checkouts abandonados', 'desc' => 'Llegaron a capturar datos de envío', 'query' => ['tipo' => 'checkout']],
                ['slug' => 'recientes', 'name' => 'Recientes (+2h)', 'desc' => 'Aún se pueden recuperar en caliente', 'query' => ['age' => 'reciente']],
                ['slug' => 'antiguos', 'name' => 'Antiguos (+7 días)', 'desc' => 'Candidatos a descartar', 'query' => ['age' => 'd7']],
                ['slug' => 'todos', 'name' => 'Todos', 'desc' => 'Sin filtro', 'query' => new \stdClass()],
            ],
            'kpis' => CartCatalog::kpis($filters),
            'bulk' => [
                ['id' => 'dismiss', 'label' => 'Descartar', 'kind' => 'status', 'permission' => ['abandoned-carts', 'edit'], 'title' => 'Dejan de aparecer en la lista'],
            ],
            'status' => CartCatalog::dialogConfig(),
            'emptyText' => 'No hay carritos abandonados. Aparecen solos cuando un cliente deja artículos sin comprar por más de 2 horas.',
            'urls' => [
                'data' => route('admin.abandoned-carts-v2.data'),
                'layouts' => route('admin.abandoned-carts-v2.layouts.index'),
                'show' => url('/admin/carritos-abandonados-v2') . '/__ID__',
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => $filters,
            'initialVariant' => $variant,
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Carritos abandonados',
            'index' => 'Índice de carritos abandonados',
            'subtitle' => 'Carritos y checkouts sin actividad reciente, listos para recuperación manual o automatizada.',
            'classic' => route('admin.abandoned-carts.index'),
            'scripts' => ['js/admin/sap/abandoned-carts.js'],
            'actions' => [
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                // «order-cancel» es la acción de logistics-list.js que abre el diálogo propio de la pantalla (cfg.status.dialog).
                ['id' => 'order-cancel', 'label' => 'Descartar', 'icon' => 'delete', 'danger' => true, 'group' => 2, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['abandoned-carts', 'edit'], 'tooltip' => 'Quitar de esta lista (pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 3, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por cliente, correo o teléfono'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 3, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = Grid::filterColumns(CartCatalog::rows($request), self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'acct' => 'acct_label', 'contact' => 'contact', 'items' => 'items', 'value' => 'value', 'last' => '_last',
            'age' => '_last', 'chk' => '_chk', 'folio' => 'id', 'phone' => 'phone',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Artículos', 'value' => number_format($rows->sum('items'))], ['label' => 'Valor', 'value' => Grid::money($rows->sum('value'))]],
            'kpis' => CartCatalog::kpis(CartCatalog::fieldFilters($request)),
        ]);
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Cliente / contacto', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 230, 'bold' => true, 'titleKey' => 'name'],
            ['key' => 'acct', 'label' => 'Tipo', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'cuenta', 'label' => 'Cuenta'], ['value' => 'invitado', 'label' => 'Invitado']]],
            ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text', 'width' => 230, 'titleKey' => 'contact'],
            ['key' => 'items', 'label' => '# Artículos', 'type' => 'int', 'width' => 95, 'sum' => true],
            ['key' => 'value', 'label' => 'Valor', 'title' => 'Valor (sin IVA)', 'type' => 'money', 'width' => 125, 'sum' => true],
            ['key' => 'last', 'label' => 'Última actividad', 'type' => 'text', 'width' => 145, 'mono' => true],
            ['key' => 'age', 'label' => 'Antigüedad', 'type' => 'enum', 'width' => 105, 'render' => 'pill', 'options' => self::ageOptions()],
            ['key' => 'chk', 'label' => 'Checkout iniciado', 'type' => 'text', 'width' => 145, 'mono' => true],
            ['key' => 'folio', 'label' => 'Carrito', 'type' => 'text', 'width' => 80, 'mono' => true, 'visible' => false],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'text', 'width' => 130, 'visible' => false],
        ]);
    }

    private static function ageOptions(): array
    {
        return collect(CartCatalog::AGES)->map(fn ($a, $k) => ['value' => $k, 'label' => $a[1]])->values()->all();
    }

    /** ¿El usuario guardó un layout predeterminado? Entonces ese manda al abrir. */
    private function hasDefaultLayout(): bool
    {
        return DB::table('sap_grid_layouts')->where('user_id', auth()->id())->where('grid_key', self::GRID_KEY)->where('is_default', true)->exists();
    }
}

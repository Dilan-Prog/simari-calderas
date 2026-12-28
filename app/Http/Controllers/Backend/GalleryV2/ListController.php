<?php

namespace App\Http\Controllers\Backend\GalleryV2;

use App\Http\Controllers\Controller;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Galería v2 — «Índice de galería» (Ecommerce-gallery.dc.html, aprobado el 26 dic 2026): hoja ALV a la izquierda y
 * vista previa de la imagen a la derecha (public/js/admin/sap/gallery-v2.js). Los duplicados siguen en su pantalla de
 * siempre (admin.gallery.index?tab=duplicados).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'gallery-v2';

    public function index(Request $request)
    {
        $dups = route('admin.gallery.index', ['tab' => 'duplicados']);
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Galería',
            'noun' => ['one' => 'imagen', 'many' => 'imágenes'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre, SKU, marca, categoría…'],
                ['key' => 'src', 'label' => 'Origen', 'all' => 'Todos los orígenes', 'options' => self::opts(['galeria' => 'Biblioteca (Galería)'] + ImageIndex::ORIGINS)],
                ['key' => 'use', 'label' => 'Uso', 'all' => 'Todas', 'options' => self::opts(['si' => 'En uso', 'no' => 'Sin uso'])],
                ['key' => 'dup', 'label' => 'Duplicadas', 'all' => 'Todas', 'options' => self::opts(['si' => 'Solo duplicadas', 'no' => 'Sin duplicado'])],
            ],
            'variants' => [
                ['slug' => 'galeria', 'name' => 'Galería', 'desc' => 'Todas las imágenes: la biblioteca y las que ya usa el sitio', 'query' => new \stdClass()],
                ['slug' => 'productos', 'name' => 'Productos', 'desc' => 'Imágenes en uso en productos', 'query' => ['src' => 'productos']],
                ['slug' => 'banners', 'name' => 'Banners', 'desc' => 'Imágenes de sliders y banners', 'query' => ['src' => 'banners']],
                ['slug' => 'duplicados', 'name' => 'Duplicados', 'desc' => 'Imágenes visualmente iguales', 'query' => ['dup' => 'si']],
            ],
            'kpis' => [],
            'bulk' => [
                // «client»: lo atiende gallery-v2.js, sin ir al servidor.
                ['id' => 'copy-url', 'label' => 'Copiar URL', 'kind' => 'client', 'title' => 'Copia la dirección de cada imagen seleccionada'],
                ['id' => 'dups', 'label' => 'Reemplazar duplicados', 'kind' => 'link', 'url' => $dups, 'permission' => ['gallery', 'edit'], 'title' => 'Abrir Duplicados para consolidar las imágenes iguales en una sola'],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['gallery', 'delete']],
            ],
            'emptyText' => 'Tu galería está vacía. Agrega las primeras imágenes con «Subir».',
            'urls' => [
                'data' => route('admin.gallery-v2.data'),
                'layouts' => route('admin.gallery-v2.layouts.index'),
                'show' => url('/admin/galeria-v2') . '/__ID__',
                'deps' => route('admin.gallery-v2.dependencies'),
                'destroy' => route('admin.gallery-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'gallery' => ['detail' => route('admin.gallery-v2.detail'), 'duplicates' => $dups],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Galería',
            'index' => 'Índice de galería',
            'subtitle' => 'Biblioteca de imágenes del sitio y las que ya usan productos, marcas, categorías, colecciones y banners.',
            'classic' => route('admin.gallery.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Subir', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['gallery', 'create'], 'href' => route('admin.gallery-v2.create'), 'tooltip' => 'Subir imágenes (JPG, PNG o WebP)'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir la ficha de la imagen (selecciona una fila)'],
                ['id' => 'scan', 'label' => 'Escanear duplicados', 'icon' => 'layers', 'group' => 2, 'href' => $dups, 'tooltip' => 'Abrir Duplicados: buscar imágenes repetidas y consolidarlas'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['gallery', 'delete'], 'tooltip' => 'Eliminar (no si está en uso; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre, SKU o dónde se usa'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.gallery-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $del = Grid::can('gallery', 'delete');
        $rows = collect(ImageIndex::all())->values()->map(fn ($r) => self::row($r, $del));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['name' => 'name', 'src' => 'src', 'uso' => 'used', 'who' => 'who', 'date' => '_date', 'est' => 'est_label']);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'En uso', 'value' => number_format($rows->where('use', 'si')->count())], ['label' => 'Sin uso', 'value' => number_format($rows->where('use', 'no')->count())]],
        ]);
    }

    /** Peso del archivo de UNA imagen (para la vista previa); las dimensiones las da el navegador. */
    public function detail(Request $request): JsonResponse
    {
        return response()->json(['size' => self::size((string) $request->query('path'))]);
    }

    /** «184 KB», o null si es externa o el archivo no está en este servidor. */
    public static function size(string $path): ?string
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, ':') || ! preg_match('/\.(jpe?g|png|webp|svg|gif|bmp)$/i', $path)) {
            return null;
        }
        $file = UploadPath::full($path);
        if (! is_file($file)) {
            return null;
        }
        $b = (int) filesize($file);

        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, $b / 1024)) . ' KB';
    }

    /** @return array{0: string, 1: string} */
    public static function status(array $r): array
    {
        return $r['dup'] ? ['Duplicada', 'warn'] : ($r['used'] ? ['En uso', 'ok'] : ['Sin uso', 'neu']);
    }

    public static function row(array $r, bool $canDelete): array
    {
        $st = self::status($r);
        $names = array_values(array_unique(array_map(fn ($u) => $u['kind'] . ': ' . $u['name'], $r['uses'])));
        $show = route('admin.gallery-v2.show', $r['id']);
        $menu = [
            ['id' => 'view', 'label' => 'Ver', 'url' => $show],
            ['id' => '-'],
            // La dirección va en url: gallery-v2.js la copia en vez de abrirla.
            ['id' => 'copy-url', 'label' => 'Copiar URL', 'url' => $r['img']],
            ['id' => 'full', 'label' => 'Ver en tamaño completo', 'url' => $r['img'], 'blank' => true],
        ];
        if ($r['dup']) {
            $menu[] = ['id' => 'dups', 'label' => 'Resolver duplicados', 'url' => route('admin.gallery.index', ['tab' => 'duplicados'])];
        }
        if ($canDelete) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $r['id'],
            'name' => $r['name'],
            'path' => $r['path'],
            'img' => $r['img'],
            'thumb' => $r['img'],
            'vista' => '',
            'initials' => 'IMG',
            'src' => implode(', ', $r['srcs']),
            'used' => $r['used'],
            'uso' => $r['used'] ? 'Usado en ' . $r['used'] : '—',
            'uso_title' => implode("\n", array_slice($names, 0, 8)) . (count($names) > 8 ? "\n…y " . (count($names) - 8) . ' más' : ''),
            'uses' => array_slice($names, 0, 4),
            'use' => $r['used'] ? 'si' : 'no',
            'dup' => $r['dup'] ? 'si' : 'no',
            'who' => $r['who'],
            'date' => $r['date'] ? SapDate::d($r['date']) : '—',
            'alt' => $r['alt'],
            'est' => $r['dup'] ? 'dup' : ($r['used'] ? 'uso' : 'libre'),
            'est_label' => $st[0],
            'est_tone' => $st[1],
            'url' => $show,
            'menu' => $menu,
            '_srcs' => array_keys($r['srcs']),
            '_date' => (string) $r['date'],
            '_search' => $r['name'] . ' ' . $r['path'] . ' ' . $r['sku'] . ' ' . $r['alt'] . ' ' . implode(' ', $names),
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'src', 'use', 'dup']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        if (isset($f['src'])) {
            $rows = $rows->filter(fn ($r) => in_array($f['src'], $r['_srcs'], true));
        }
        foreach (['use', 'dup'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    private static function opts(array $o): array
    {
        return array_map(fn ($k, $v) => ['value' => $k, 'label' => $v], array_keys($o), $o);
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'vista', 'label' => 'Vista', 'type' => 'text', 'width' => 70, 'render' => 'thumb', 'sortable' => false, 'filterable' => false],
            ['key' => 'name', 'label' => 'Archivo', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 270, 'bold' => true, 'mono' => true],
            ['key' => 'src', 'label' => 'Origen', 'type' => 'text', 'width' => 140, 'titleKey' => 'src'],
            ['key' => 'uso', 'label' => 'Uso', 'type' => 'text', 'width' => 100, 'titleKey' => 'uso_title'],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => self::opts(['uso' => 'En uso', 'libre' => 'Sin uso', 'dup' => 'Duplicada'])],
            ['key' => 'who', 'label' => 'Subida por', 'type' => 'text', 'width' => 130],
            ['key' => 'date', 'label' => 'Fecha', 'type' => 'text', 'width' => 100],
        ]);
    }
}

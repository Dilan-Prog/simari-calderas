<?php

namespace App\Http\Controllers\Backend\GalleryV2;

use App\Http\Controllers\Backend\GalleryController;
use App\Http\Controllers\Controller;
use App\Models\GalleryImage;
use App\Support\LogisticsV2\History;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Galería v2 — Subir y Ver (Ecommerce-gallery.dc.html). La subida es la de siempre (GalleryController::store); las
 * imágenes no se editan: el nombre y el ALT de biblioteca del diseño son propuesta y no existen en la base.
 */
class FichaController extends Controller
{
    public function create()
    {
        return $this->render(null);
    }

    public function show(int $image)
    {
        $r = ImageIndex::find($image);
        abort_if(! $r, 404);

        return $this->render($r);
    }

    public function store(Request $request): JsonResponse
    {
        $before = (int) GalleryImage::max('id');
        $res = app(GalleryController::class)->store($request);
        $body = $res->getData(true);
        if ($res->getStatusCode() !== 200) {
            return $res;
        }

        // Una foto ya subida antes vuelve a apuntar al mismo archivo: no se repite en la biblioteca.
        $new = GalleryImage::where('id', '>', $before)->where('uploaded_by', auth()->id())->orderBy('id')->get();
        $repeated = 0;
        foreach ($new as $k => $img) {
            if (GalleryImage::where('path', $img->path)->where('id', '<', $img->id)->exists()) {
                GalleryImage::whereKey($img->id)->delete();
                $new->forget($k);
                $repeated++;
            }
        }
        $n = $new->count();
        $msg = $n ? ($n === 1 ? 'Imagen subida.' : $n . ' imágenes subidas.') : '';
        if ($repeated) {
            $msg .= ($msg ? ' ' : '') . ($repeated === 1 ? '1 ya estaba en la galería.' : $repeated . ' ya estaban en la galería.');
        }
        if (! empty($body['failed'])) {
            $msg .= ' ' . $body['failed'] . ' no se ' . ($body['failed'] === 1 ? 'pudo' : 'pudieron') . ' procesar.';
        }

        return response()->json(['ok' => true, 'message' => trim($msg), 'uploaded' => $n, 'repeated' => $repeated,
            'redirect' => $n === 1 ? route('admin.gallery-v2.show', $new->first()->id) : route('admin.gallery-v2.index')]);
    }

    private function render(?array $r)
    {
        $create = $r === null;
        $index = route('admin.gallery-v2.index');
        $dups = route('admin.gallery.index', ['tab' => 'duplicados']);

        $uses = $history = $copies = [];
        if ($create) {
            $actions = [
                ['id' => 'save', 'label' => 'Subir', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Subir a la galería (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin subir (Esc)'],
            ];
            $tabs = [['key' => 'info', 'label' => 'Imágenes']];
            $head = ['eyebrow' => 'IMAGEN · BIBLIOTECA', 'name' => 'Subir imágenes', 'status' => ['Sin subir', 'neu'], 'idLabel' => 'Formatos', 'id' => 'JPG, PNG, WebP, GIF', 'keys' => [['Peso máximo', '8 MB por imagen']], 'chips' => []];
        } else {
            $uses = collect(array_merge($r['uses'], ImageIndex::textUsages($r['path'])))->unique(fn ($u) => $u['key'] . $u['field'] . $u['pos'])->values()->all();
            $n = count(array_unique(array_column($uses, 'key')));
            $history = $r['gallery_ids'] ? History::timeline('gallery_image', end($r['gallery_ids']), ['original_name' => 'el nombre', 'path' => 'el archivo'], 'la imagen') : [];
            if ($r['dup']) {
                $all = collect(ImageIndex::all())->keyBy('path');
                foreach ($r['dup']['paths'] as $p) {
                    if ($x = $all[$p] ?? null) {
                        $copies[] = ['name' => $x['name'], 'img' => $x['img'], 'used' => $x['used'], 'me' => $p === $r['path'], 'url' => route('admin.gallery-v2.show', $x['id'])];
                    }
                }
            }
            $size = ListController::size($r['path']);
            $actions = [
                ['id' => 'create', 'label' => 'Subir', 'icon' => 'create', 'group' => 0, 'href' => route('admin.gallery-v2.create'), 'permission' => ['gallery', 'create'], 'tooltip' => 'Subir imágenes'],
                ['id' => 'gal-copy', 'label' => 'Copiar URL', 'icon' => 'copy', 'group' => 2, 'tooltip' => 'Copiar la dirección de la imagen'],
                ['id' => 'test-track', 'label' => 'Ver en tamaño completo', 'icon' => 'external', 'group' => 2, 'tooltip' => 'Abrir la imagen en otra pestaña'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['gallery', 'delete'], 'tooltip' => 'Eliminar (no si está en uso)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
            $tabs = [
                ['key' => 'info', 'label' => 'Información'],
                ['key' => 'uso', 'label' => 'Dónde se usa', 'count' => $n],
                ['key' => 'duplicados', 'label' => 'Duplicados', 'count' => max(0, count($copies) - 1)],
                ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)],
            ];
            $r['used'] = $n;
            $head = [
                'eyebrow' => 'IMAGEN · ' . mb_strtoupper(implode(', ', $r['srcs'])),
                'name' => $r['name'], 'status' => ListController::status($r),
                'idLabel' => 'ID', 'id' => $r['gallery_ids'] ? 'IMG-' . $r['id'] : 'Fuera de la biblioteca',
                'keys' => [['Subida por', $r['who']], ['Fecha', $r['date'] ? SapDate::d($r['date']) : '—']],
                'chips' => [['EN USO', (string) $n], ['DUPLICADOS', (string) max(0, count($copies) - 1), $r['dup'] ? '#a16207' : '#17191c'], ['PESO', $size ?? '—']],
            ];
        }

        $f = [
            'mode' => $create ? 'crear' : 'ver',
            'section' => 'Ecommerce',
            'title' => $create ? 'Subir imágenes' : 'Imagen ' . $r['name'],
            'crumb' => 'Galería',
            'indexUrl' => $index,
            'classic' => route('admin.gallery.index'),
            'actions' => $actions,
            'pageKey' => 'gallery-v2-ficha',
            'tabs' => $tabs,
            'head' => $head + ['tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM21 15l-3.09-3.09a2 2 0 0 0-2.82 0L6 21'],
            'panels' => 'admin.gallery-v2.panels',
            'data' => ['r' => $r, 'create' => $create, 'uses' => $uses, 'copies' => $copies, 'history' => $history, 'dupsUrl' => $dups, 'maxFiles' => max(1, (int) ini_get('max_file_uploads')), 'size' => $size ?? null],
            'config' => [
                'mode' => $create ? 'crear' : 'ver', 'id' => $r['id'] ?? null, 'label' => $r['name'] ?? 'Subir imágenes',
                'noun' => ['one' => 'imagen', 'many' => 'imágenes'],
                'saveUrl' => route('admin.gallery-v2.store'), 'method' => 'POST',
                'indexUrl' => $index, 'showUrl' => $create ? null : route('admin.gallery-v2.show', $r['id']),
                'deps' => route('admin.gallery-v2.dependencies'), 'destroy' => route('admin.gallery-v2.destroy'),
                'testTrackUrl' => $r['img'] ?? null,
                'tabLabels' => ['info' => 'Imágenes'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}

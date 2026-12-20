<?php

namespace App\Http\Controllers\Backend\RedirectsV2;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Redirecciones v2 — Ficha (Crear / Ver / Editar / Copiar) con la ficha compartida de Logística v2. La URL anterior es
 * una ruta del sitio (/producto/…); la nueva, otra ruta o una dirección completa https://. No se permiten ciclos.
 */
class FichaController extends Controller
{
    public function create(Request $request)
    {
        $r = new Redirect(['status_code' => 301]);
        if ($request->filled('copy') && ($src = Redirect::find($request->copy))) {
            $r->new_path = $src->new_path;
            $r->status_code = $src->status_code;
        }

        return $this->render($r, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $r = Redirect::create($data);
        // Lo que ya redirigía a la URL anterior ahora salta directo a la nueva (sin cadenas).
        Redirect::where('new_path', $r->old_path)->where('id', '<>', $r->id)->update(['new_path' => $r->new_path]);

        return response()->json(['ok' => true, 'id' => $r->id, 'message' => 'Redirección creada: ' . $r->old_path . ' → ' . $r->new_path, 'redirect' => route('admin.redirects-v2.show', $r->id)]);
    }

    public function show(Redirect $redirect)
    {
        return $this->render($redirect, 'ver');
    }

    public function edit(Redirect $redirect)
    {
        return $this->render($redirect, 'editar');
    }

    public function update(Request $request, Redirect $redirect): JsonResponse
    {
        $redirect->update($this->validated($request, $redirect));

        return response()->json(['ok' => true, 'message' => 'Redirección actualizada.', 'redirect' => route('admin.redirects-v2.show', $redirect->id)]);
    }

    /** Ruta del sitio normalizada: sin dominio propio, con «/» inicial y sin «/» final. */
    public static function normPath(?string $v): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }
        $host = parse_url(url('/'), PHP_URL_HOST);
        if (preg_match('#^https?://#i', $v) && parse_url($v, PHP_URL_HOST) === $host) {
            $v = (string) (parse_url($v, PHP_URL_PATH) ?: '/') . (($q = parse_url($v, PHP_URL_QUERY)) ? '?' . $q : '');
        }
        if (preg_match('#^https?://#i', $v)) {
            return $v;
        }
        $v = '/' . ltrim($v, '/');

        return $v === '/' ? $v : rtrim($v, '/');
    }

    private function validated(Request $request, ?Redirect $r): array
    {
        $request->merge(['old_path' => self::normPath($request->input('old_path')), 'new_path' => self::normPath($request->input('new_path'))]);
        $data = $request->validate([
            'old_path' => ['required', 'string', 'max:500', 'regex:#^/[^\s]*$#', 'not_in:/', Rule::unique('redirects', 'old_path')->ignore($r?->id)],
            'new_path' => ['required', 'string', 'max:500', 'regex:#^(/|https?://)[^\s]*$#i', 'different:old_path'],
            'status_code' => ['required', Rule::in(['301', '302', 301, 302])],
        ], [
            'old_path.required' => 'Escribe la URL anterior.',
            'old_path.regex' => 'La URL anterior es una ruta de este sitio, por ejemplo /producto/mi-producto (sin espacios).',
            'old_path.not_in' => 'No se puede redirigir la página de inicio.',
            'old_path.unique' => 'Esa URL anterior ya tiene una redirección; edítala en lugar de crear otra.',
            'new_path.required' => 'Escribe la URL nueva.',
            'new_path.regex' => 'La URL nueva es una ruta (/producto/…) o una dirección completa https://… sin espacios.',
            'new_path.different' => 'La URL nueva debe ser distinta de la anterior.',
        ]);

        // Sin ciclos: siguiendo la URL nueva no se debe volver a la anterior.
        $seen = [];
        $cur = $data['new_path'];
        while ($next = Redirect::where('old_path', $cur)->when($r, fn ($q) => $q->where('id', '<>', $r->id))->value('new_path')) {
            if ($next === $data['old_path'] || isset($seen[$next])) {
                throw ValidationException::withMessages(['new_path' => 'Formaría un ciclo: ' . $cur . ' ya redirige de regreso a ' . $data['old_path'] . '.']);
            }
            $seen[$next] = true;
            $cur = $next;
        }
        $data['status_code'] = (int) $data['status_code'];

        return $data;
    }

    private function render(Redirect $r, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.redirects-v2.show', $r->id);
        $index = route('admin.redirects-v2.index');
        $chain = $create ? collect() : Redirect::where('new_path', $r->old_path)->orderBy('old_path')->pluck('old_path');

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva redirección', 'icon' => 'create', 'group' => 0, 'href' => route('admin.redirects-v2.create'), 'permission' => ['products', 'create'], 'tooltip' => 'Nueva redirección'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['products', 'edit'], 'tooltip' => 'Editar la redirección'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.redirects-v2.create', ['copy' => $r->id]), 'permission' => ['products', 'create'], 'tooltip' => 'Nueva redirección con el mismo destino'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['products', 'delete'], 'tooltip' => 'Eliminar: la URL anterior vuelve a dar 404'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }
        $code = (int) ($r->status_code ?: 301);
        $tipo = $r->old_path ? ListController::TYPES[ListController::type($r->old_path)] : '—';

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva redirección' : 'Redirección ' . $r->old_path,
            'crumb' => 'Redirecciones',
            'indexUrl' => $index,
            'classic' => null,
            'actions' => $actions,
            'pageKey' => 'redirects-v2-ficha',
            'tabs' => [['key' => 'general', 'label' => 'General']],
            'head' => [
                'tint' => '#e8effd', 'tileColor' => '#1d4ed8', 'initials' => (string) $code,
                'eyebrow' => 'REDIRECCIÓN',
                'name' => $r->old_path ?: 'Nueva redirección',
                'status' => $code === 302 ? ['302 · Temporal', 'warn'] : ['301 · Permanente', 'ok'],
                'idLabel' => 'Tipo', 'id' => $tipo,
                'keys' => [['URL nueva', $r->new_path ?: '—'], ['Actualizada', $r->updated_at ? SapDate::dt($r->updated_at) : '—']],
                'chips' => [['TAMBIÉN LLEGAN', (string) $chain->count()]],
            ],
            'panels' => 'admin.redirects-v2.panels',
            'data' => ['r' => $r, 'ro' => $ro, 'create' => $create, 'chain' => $chain],
            'config' => [
                'mode' => $mode, 'id' => $r->id, 'label' => $r->old_path ?: 'Nueva redirección',
                'noun' => ['one' => 'redirección', 'many' => 'redirecciones'],
                'saveUrl' => $create ? route('admin.redirects-v2.store') : route('admin.redirects-v2.update', $r->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.redirects-v2.dependencies'), 'destroy' => route('admin.redirects-v2.destroy'),
                'tabLabels' => ['general' => 'General'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}

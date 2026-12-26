<?php

namespace App\Http\Controllers\Backend\CollectionsV2;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Support\InternalLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colecciones v2 — Eliminar (definitivo). Nada la bloquea (los productos no se tocan): avisa de lo que se borra con ella,
 * de los enlaces internos y secciones que la usan, pide escribir el slug (una sola fila) y ofrece desactivarla.
 */
class DeleteController extends Controller
{
    /** Tablas de secciones cuyo config puede mostrar una colección (carruseles «Colección»). */
    private const SECTION_TABLES = ['home_sections', 'service_sections', 'collection_sections', 'category_sections'];

    public function dependencies(Request $request): JsonResponse
    {
        $all = Collection::whereIn('id', $this->ids($request))->with(ProductCount::relations())->withCount(['manualProducts', 'sections'])->orderBy('name')->get();
        $one = $all->count() === 1 ? $all->first() : null;
        $counts = ProductCount::for($all);

        return response()->json([
            'items' => $all->map(fn (Collection $c) => [
                'id' => $c->id,
                'label' => $c->name . ' · /coleccion/' . $c->slug,
                'meta' => $c->is_active ? 'Activa' : 'Inactiva',
                'blockers' => [],
                'warnings' => $this->warnings($c, $counts[$c->id], $all->count() <= 20),
            ])->values(),
            'note' => 'Se borran la colección, su lista de productos y sus reglas automáticas. Los productos no se tocan. Queda registrado en Auditoría.',
            'confirm' => $one?->slug,
            'alternative' => $one && $one->is_active ? [
                'label' => 'Desactivar en su lugar (la página deja de ser pública)', 'url' => route('admin.collections-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Colección desactivada: su página deja de ser pública.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $all = Collection::whereIn('id', $this->ids($request))->get();
        if ($all->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower($all->first()->slug)) {
            return response()->json(['message' => 'Escribe el slug «' . $all->first()->slug . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el slug para confirmar.']]], 422);
        }
        DB::transaction(fn () => $all->each(fn (Collection $c) => $c->delete()));
        $n = $all->count();

        return response()->json(['ok' => true, 'deleted' => $all->modelKeys(), 'skipped' => [], 'message' => $n === 1 ? 'Colección eliminada.' : $n . ' colecciones eliminadas.']);
    }

    private function warnings(Collection $c, int $prods, bool $links): array
    {
        $out = [];
        if ($prods) {
            $out[] = self::n($prods, 'producto agrupado', 'productos agrupados') . ($c->type === 'manual' ? ' a mano' : ' por reglas automáticas') . ': no se ' . ($prods === 1 ? 'borra, solo deja' : 'borran, solo dejan') . ' de agruparse';
        }
        $rules = $c->rules->count();
        if ($c->type !== 'manual' && $rules) {
            $out[] = $rules === 1 ? 'Su regla automática se borra con ella' : 'Sus ' . $rules . ' reglas automáticas se borran con ella';
        }
        if ($c->sections_count) {
            $out[] = self::n($c->sections_count, 'bloque', 'bloques') . ' del editor en vivo se ' . ($c->sections_count === 1 ? 'borra' : 'borran') . ' con ella';
        }
        $used = self::sectionsUsing($c->id);
        if ($used) {
            $out[] = self::n($used, 'sección del sitio muestra', 'secciones del sitio muestran') . ' los productos de esta colección: ' . ($used === 1 ? 'quedaría vacía' : 'quedarían vacías');
        }
        $url = '/coleccion/' . $c->slug;
        $found = $links ? InternalLinks::find($url) : ['links' => 0, 'items' => []];
        $where = collect($found['items'])->take(3)->map(fn ($i) => $i['type'] . ' «' . $i['name'] . '»')->implode(', ');
        $out[] = $url . ' dejará de existir (404)' . ($found['links'] ? ': ' . self::n($found['links'], 'enlace del sitio apunta', 'enlaces del sitio apuntan') . ' aquí (' . $where . (count($found['items']) > 3 ? '…' : '') . ')' : '');

        return $out;
    }

    public static function sectionsUsing(int $id): int
    {
        $n = 0;
        foreach (self::SECTION_TABLES as $t) {
            if (Schema::hasTable($t)) {
                $q = DB::table($t)->whereIn('config->collection_id', [$id, (string) $id]);
                $n += $t === 'collection_sections' ? $q->where('collection_id', '!=', $id)->count() : $q->count();
            }
        }

        return $n;
    }

    private static function n(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

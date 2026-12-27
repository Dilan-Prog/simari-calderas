<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use App\Models\PoolCalculatorLead;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Inicio - Secciones v2 — Eliminar (definitivo) con lo que de verdad cambia en el sitio. Una plantilla en uso pide escribir
 * su nombre (es la confirmación del clásico, confirm=1) y por eso se borra de una en una. Ofrece desactivar en su lugar.
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $all = HomeSection::whereIn('id', $this->ids($request))->withCount(['slides', 'productAssignments'])->orderBy('page')->orderBy('sort_order')->orderBy('id')->get();
        $one = $all->count() === 1 ? $all->first() : null;

        return response()->json([
            'items' => $all->map(fn (HomeSection $s) => [
                'id' => $s->id,
                'label' => Sections::label($s),
                'meta' => (Sections::PAGES[$s->page] ?? $s->page) . ' · ' . (Sections::TYPES[$s->type] ?? $s->type) . ' · ' . ($s->is_active ? 'Activa' : 'Inactiva'),
                'blockers' => ! $one && self::inUse($s) ? ['se usa en ' . Sections::n($s->product_assignments_count, 'producto', 'productos') . '; elimínala por separado para confirmarlo'] : [],
                'warnings' => $this->warnings($s),
            ])->values(),
            'note' => 'Se borra la sección con su configuración. Queda registrado en Auditoría.',
            'confirm' => $one && self::inUse($one) ? Sections::label($one) : null,
            'alternative' => $one && $one->is_active && Grid::can('home-sections', 'edit') ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.home-sections-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Sección desactivada: deja de verse en el sitio y conserva su configuración.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $all = HomeSection::whereIn('id', $this->ids($request))->with('slides')->withCount('productAssignments')->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Las secciones ya no existen.', 'deleted' => [], 'skipped' => []], 422);
        }
        $one = $all->count() === 1 ? $all->first() : null;
        if ($one && self::inUse($one) && trim((string) $request->input('confirm')) !== trim(Sections::label($one))) {
            $m = 'Escribe «' . Sections::label($one) . '» para confirmar: se usa en ' . Sections::n($one->product_assignments_count, 'producto', 'productos') . '.';

            return response()->json(['message' => $m, 'errors' => ['confirm' => [$m]]], 422);
        }
        [$skip, $go] = $one ? [collect(), $all] : $all->partition(fn (HomeSection $s) => self::inUse($s));
        DB::transaction(function () use ($go) {
            foreach ($go as $s) {
                $s->slides->each->delete(); // uno por uno, para que cada slide quede en Auditoría
                $res = app(ClassicSections::class)->destroy(new Request(['confirm' => 1]), (string) $s->id);
                abort_if($res->getStatusCode() !== 200, $res->getStatusCode(), 'No se pudo eliminar «' . Sections::label($s) . '».');
            }
        });

        return response()->json([
            'ok' => true, 'deleted' => $go->pluck('id')->values()->all(),
            'skipped' => $skip->map(fn ($s) => ['id' => $s->id, 'label' => Sections::label($s), 'reason' => 'Se usa en productos'])->values()->all(),
            'message' => $go->count() === 1 ? 'Sección eliminada.' : $go->count() . ' secciones eliminadas.',
        ]);
    }

    private static function inUse(HomeSection $s): bool
    {
        return $s->page === HomeSection::PAGE_PRODUCT_TEMPLATE && $s->product_assignments_count > 0;
    }

    private function warnings(HomeSection $s): array
    {
        $out = [];
        $n = (int) $s->product_assignments_count;
        if (! $s->is_active) {
            $out[] = 'Está inactiva: hoy no se ve en el sitio';
        } elseif ($s->page === 'home') {
            [$i, $total] = Sections::position($s);
            $out[] = 'Visible en la portada, posición ' . $i . ' de ' . $total;
        } elseif ($s->page === 'collection') {
            $out[] = 'Visible en las páginas de colección que no tienen bloques propios';
        } elseif ($s->page === 'product') {
            $out[] = config('shop.product_global_sections') ? 'Visible en todas las páginas de producto' : 'Las secciones globales de producto están apagadas: hoy no se ve en el sitio';
        }
        if ($s->page === 'product_template') {
            $out[] = $n ? Sections::n($n, 'producto usa', 'productos usan') . ' esta plantilla: desaparece de ' . ($n === 1 ? 'él' : 'todos ellos') : 'Ningún producto usa esta plantilla';
        } elseif ($s->page === 'product_custom' && $n) {
            $out[] = 'Es propia del producto «' . $s->productAssignments()->with('product')->first()?->product?->name . '»: desaparece de su página';
        }
        if ($s->slides_count) {
            $out[] = $s->slides_count == 1 ? 'Su slide se borra con ella (la imagen sigue en Galería)' : 'Sus ' . $s->slides_count . ' slides se borran con ella (las imágenes siguen en Galería)';
        }
        if ($src = $s->productSourceLabel()) {
            $out[] = 'Toma sus productos de «' . $src . '»: ni los productos ni su origen se tocan';
        }
        if ($s->type === 'pool_calculator' && ($leads = PoolCalculatorLead::where('home_section_id', $s->id)->count())) {
            $out[] = Sections::n($leads, 'solicitud recibida', 'solicitudes recibidas') . ' por la calculadora: se conservan, sin la referencia a esta sección';
        }

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

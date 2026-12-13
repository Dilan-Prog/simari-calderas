<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Services\AudienceBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Audiencias v2 — diálogo Eliminar (M.eliminar del diseño: modo «definitivo», sin papelera ni alternativa,
 * confirmar escribiendo el nombre). «Dónde se usa» con datos reales: lista de correo vinculada (se conserva con sus
 * miembros), miembros manuales (se quitan; los leads siguen en su bandeja) y campañas que usan la lista.
 * Nada bloquea: todo son avisos.
 */
class DeleteController extends Controller
{
    public function __construct(private AudienceBuilder $builder)
    {
    }

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']],
            ['ids.required' => 'Selecciona una o más audiencias.']);
        $list = Audience::with('emailList:id,name')->whereIn('id', $data['ids'])->orderBy('name')->get();
        if ($list->isEmpty()) {
            return response()->json(['message' => 'Las audiencias elegidas ya no existen.'], 404);
        }

        return response()->json(['items' => $list->map(fn (Audience $a) => $this->item($a))->values()]);
    }

    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'action' => ['nullable', 'in:delete'],
        ]);
        $list = Audience::whereIn('id', $data['ids'])->get();
        if ($list->isEmpty()) {
            return response()->json(['message' => 'Las audiencias elegidas ya no existen.'], 404);
        }
        $ids = $list->pluck('id')->all();
        $n = count($ids);
        DB::transaction(function () use ($ids) {
            DB::table('audience_members')->whereIn('audience_id', $ids)->delete();
            Audience::whereIn('id', $ids)->delete();
        });

        return response()->json([
            'ok' => true, 'deleted' => $ids,
            'message' => ($n === 1 ? '«' . $list[0]->name . '» se eliminó' : $n . ' audiencias se eliminaron') . ' definitivamente. Los leads y clientes no se tocaron.',
        ]);
    }

    private function item(Audience $a): array
    {
        $warn = fn (string $t) => ['label' => $t, 'effect_text' => 'No impide; se conserva como está.'];
        $w = [];
        if ($a->emailList) {
            $w[] = $warn('Lista de correo «' . $a->emailList->name . '»: se conserva con sus miembros y deja de sincronizarse');
        }
        if ($a->isManual()) {
            $m = $a->members()->count();
            if ($m) {
                $w[] = $warn($m . ($m === 1 ? ' miembro manual: se quita' : ' miembros manuales: se quitan') . ' de la audiencia; los leads siguen en su bandeja');
            }
        }
        $c = ListController::campaignsUsing($a->email_list_id);
        if ($c) {
            $w[] = $warn($c . ($c === 1 ? ' campaña' : ' campañas') . ' de Email Marketing ' . ($c === 1 ? 'usa' : 'usan') . ' la lista: no se afecta');
        }
        if (! $w) {
            $w[] = $warn('No tiene lista de correo vinculada ni campañas');
        }
        $count = $this->builder->cachedCount($a);
        $list = $a->emailList;

        return [
            'id' => $a->id,
            'label' => (string) $a->name,
            'status' => ! $count ? ['Vacía', 'neu'] : ($list ? ['Sincronizada', 'ok'] : ['Sin lista', 'info']),
            'meta' => implode(' · ', [Shape::code($a->id), Shape::TYPES[$a->isManual() ? 'manual' : 'dinamica'], number_format($count) . ' miembros']),
            'can_delete' => true,
            'blockers' => [],
            'warnings' => $w,
            'url' => Shape::showUrl($a->id),
        ];
    }
}

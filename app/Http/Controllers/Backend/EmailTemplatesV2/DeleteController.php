<?php

namespace App\Http\Controllers\Backend\EmailTemplatesV2;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Support\EmailTemplates\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plantillas de correo v2 — Eliminar: no deja si es del sistema o si algún envío sale con ella; ofrece «Desactivar». */
class DeleteController extends Controller
{
    public function __construct(private Usage $usage)
    {
    }

    public function dependencies(Request $request): JsonResponse
    {
        $items = EmailTemplate::whereIn('id', $this->ids($request))->orderBy('name')->get();
        $one = $items->count() === 1 ? $items->first() : null;

        return response()->json([
            'items' => $items->map(fn (EmailTemplate $t) => [
                'id' => $t->id, 'label' => $t->name, 'meta' => $t->subject,
                'blockers' => array_filter([$this->why($t)]),
                'warnings' => $t->is_active ? ['Dejará de aparecer en la lista de plantillas para elegir'] : [],
            ])->values(),
            'note' => 'Los correos ya enviados no cambian. Queda registrado en Auditoría.',
            'confirm' => $one?->name,
            'alternative' => $one && $one->is_active && ! $this->why($one) ? [
                'label' => 'Desactivar en su lugar (deja de ofrecerse, sin borrarla)', 'url' => route('admin.email-templates-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]], 'message' => 'Plantilla desactivada: ya no se ofrece.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $items = EmailTemplate::whereIn('id', $this->ids($request))->get();
        if ($items->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower(trim($items->first()->name))) {
            return response()->json(['message' => 'Escribe «' . $items->first()->name . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el nombre para confirmar.']]], 422);
        }
        $deleted = [];
        $skipped = [];
        foreach ($items as $t) {
            if ($why = $this->why($t)) {
                $skipped[] = ['id' => $t->id, 'label' => $t->name, 'reason' => $why];

                continue;
            }
            $t->delete();
            $deleted[] = $t->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . '.', 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json(['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped, 'message' => $n === 1 ? 'Plantilla eliminada.' : $n . ' plantillas eliminadas.']);
    }

    private function why(EmailTemplate $t): ?string
    {
        return ListController::busy($t, $this->usage);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\LeadQuickReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Respuestas rápidas v2 — diálogo Eliminar (M.eliminar del diseño: modo «definitivo», sin papelera;
 * alternativa «Desactivar (desmarcar «Activa»): se oculta del compositor sin perderla»).
 * check() arma «Dónde se usa» con datos reales (canales donde aparece hoy); nada bloquea: todo son avisos.
 * apply() borra definitivamente o desactiva (la alternativa). Desactivar se deshace con «lote» → activate.
 */
class QuickReplyDeleteController extends Controller
{
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona una o más respuestas rápidas.']);

        abort_unless(LeadQuickReply::supported(), 404);
        $replies = LeadQuickReply::whereIn('id', $data['ids'])->orderBy('sort_order')->orderBy('id')->get();
        if ($replies->isEmpty()) {
            return response()->json(['message' => 'Las respuestas rápidas elegidas ya no existen.'], 404);
        }

        return response()->json(['items' => $replies->map(fn (LeadQuickReply $r) => self::item($r))->values()]);
    }

    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['delete', 'deactivate'])],
        ], ['action.in' => 'Acción no válida: usa Eliminar definitivamente o Desactivar.']);

        abort_unless(LeadQuickReply::supported(), 404);
        $replies = LeadQuickReply::whereIn('id', $data['ids'])->get();
        if ($replies->isEmpty()) {
            return response()->json(['message' => 'Las respuestas rápidas elegidas ya no existen.'], 404);
        }

        $ids = $replies->pluck('id')->all();
        $names = $replies->pluck('name')->all();
        $n = count($ids);
        $what = $n === 1 ? '«' . $names[0] . '»' : $n . ' respuestas rápidas';

        if ($data['action'] === 'deactivate') {
            LeadQuickReply::whereIn('id', $ids)->update(['is_active' => false, 'updated_at' => now()]);

            return response()->json([
                'ok' => true, 'deleted' => [], 'deactivated' => $ids,
                'message' => $what . ($n === 1 ? ' quedó inactiva' : ' quedaron inactivas') . ': se oculta' . ($n === 1 ? '' : 'n') . ' del compositor.',
            ]);
        }

        LeadQuickReply::whereIn('id', $ids)->delete();

        return response()->json([
            'ok' => true, 'deleted' => $ids, 'deactivated' => [],
            'message' => $what . ($n === 1 ? ' se eliminó' : ' se eliminaron') . ' definitivamente.',
        ]);
    }

    /** Un registro del diálogo: etiqueta, estado, meta (Mensaje · Canales · Orden) y «Dónde se usa». */
    public static function item(LeadQuickReply $r): array
    {
        $row = QuickReplyListController::row($r);
        $ch = $row['channels'];
        $chList = array_map(fn ($c) => QuickReplyListController::CHANNEL_LABELS[$c], $ch);
        $chText = count($chList) > 1 ? implode(', ', array_slice($chList, 0, -1)) . ' y ' . end($chList) : ($chList[0] ?? '');

        $warnings = [];
        if ($r->is_active && $ch) {
            $warnings[] = ['label' => 'Aparece hoy en ' . count($ch) . ' ' . (count($ch) === 1 ? 'canal' : 'canales') . ': ' . $chText, 'effect_text' => 'No impide; se conserva como está.', 'link' => $row['url'] . '?tab=respuesta'];
        } else {
            $warnings[] = ['label' => 'Hoy no aparece en el compositor (está inactiva o sin canales)', 'effect_text' => 'No impide; se conserva como está.'];
        }
        $warnings[] = ['label' => 'Los mensajes ya enviados con esta respuesta no cambian', 'effect_text' => 'No impide; se conserva como está.'];
        $warnings[] = ['label' => 'No queda rastro de quién la borró (propuesta: registrar en Auditoría)', 'effect_text' => 'No impide; se conserva como está.'];

        return [
            'id' => $r->id,
            'label' => (string) $r->name,
            'status' => $r->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
            'is_active' => (bool) $r->is_active,
            'meta' => implode(' · ', array_filter([$row['short'], $row['channels_label'] !== '—' ? $row['channels_label'] : '', (string) $row['sort_order']], fn ($x) => $x !== '')),
            'can_delete' => true,
            'blockers' => [],
            'warnings' => $warnings,
            'url' => $row['url'],
        ];
    }
}

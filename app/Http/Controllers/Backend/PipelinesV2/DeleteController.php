<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Services\Deals\PipelineDependencies;
use App\Services\PipelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pipelines v2 — diálogo Eliminar (M.eliminar del diseño: definitivo, alternativa «Desactivar el pipeline»,
 * confirmar escribiendo el nombre). dependencies() arma «Dónde se usa» (PipelineDependencies); destroy() exige
 * el nombre exacto y, si hay negocios o conversaciones, el pipeline destino («Mover negocios a», mismo tipo,
 * con etapas) → PipelineService::deletePipeline($p, $targetId) los reasigna con historial.
 */
class DeleteController extends Controller
{
    public function __construct(private PipelineService $service, private PipelineDependencies $deps)
    {
    }

    public function dependencies(Pipeline $pipeline): JsonResponse
    {
        return response()->json($this->deps->for($pipeline));
    }

    public function destroy(Request $request, Pipeline $pipeline): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['nullable', 'string', 'max:200'],
            'target_id' => ['nullable', 'integer'],
        ]);
        if (trim((string) ($data['confirm'] ?? '')) !== $pipeline->name) {
            throw ValidationException::withMessages(['confirm' => 'Escribe exactamente «' . $pipeline->name . '» para confirmar.']);
        }

        $info = $this->deps->for($pipeline);
        $moved = $info['deals'] + $info['conversations'];
        $target = isset($data['target_id']) ? (int) $data['target_id'] : null;
        if ($moved > 0 && ! $target) {
            throw ValidationException::withMessages(['target_id' => 'Elige en «Mover negocios a» el pipeline de ' . $info['channel_label'] . ' que recibe sus ' . $moved . ' ' . ($moved === 1 ? 'registro' : 'registros') . '.']);
        }
        if ($moved > 0 && ! collect($info['targets'])->contains('id', $target)) {
            throw ValidationException::withMessages(['target_id' => 'El destino debe ser otro pipeline de ' . $info['channel_label'] . ' con etapas.']);
        }

        $name = $pipeline->name;
        try {
            $this->service->deletePipeline($pipeline, $moved > 0 ? $target : null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['target_id' => [$e->getMessage()]]], 422);
        }

        $targetName = $target ? Pipeline::find($target)?->name : null;

        return response()->json([
            'ok' => true,
            'deleted' => $pipeline->id,
            'moved' => $moved,
            'message' => '«' . $name . '» se eliminó' . ($moved && $targetName ? '; ' . $moved . ' ' . ($moved === 1 ? 'registro pasó' : 'registros pasaron') . ' a «' . $targetName . '»' : '') . '.',
        ]);
    }
}

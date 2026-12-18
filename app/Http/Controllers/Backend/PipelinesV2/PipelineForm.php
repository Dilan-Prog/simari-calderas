<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Models\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validación de la ficha de Pipelines v2 con los mensajes del diseño (M.validate de VentasCRM-pipeline.dc.html)
 * y traducción al formato de PipelineService (stages[] con is_won/is_lost/required_fields).
 */
class PipelineForm
{
    /** @return array{name:string, channel:?string, is_default:?bool, is_active:?bool, stages:?array, removed:array} */
    public static function validate(Request $request, ?Pipeline $pipeline = null): array
    {
        $input = $request->all();
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        $v = validator($input, [
            'name' => ['required', 'string', 'max:150'],
            'channel' => [$pipeline ? 'nullable' : 'sometimes', 'string', Rule::in(array_keys(PipelineCatalog::CHANNELS))],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'stages' => ['sometimes', 'array', 'max:40'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:150'],
            'stages.*.probability' => ['required', 'integer', 'min:0', 'max:100'],
            'stages.*.wip_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'stages.*.kind' => ['nullable', Rule::in(array_keys(PipelineCatalog::KINDS))],
            'stages.*.required_fields' => ['nullable', 'array'],
            'stages.*.required_fields.*' => ['string', Rule::in(array_keys(PipelineCatalog::REQUIRED_FIELDS))],
            'removed' => ['sometimes', 'array'],
            'removed.*.id' => ['required', 'integer'],
            'removed.*.target_id' => ['nullable', 'integer'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite hasta 150 caracteres.',
            'channel.in' => 'Elige Negocios o Chats.',
            'stages.*.name.required' => 'La etapa necesita nombre.',
            'stages.*.name.max' => 'El nombre de la etapa admite hasta 150 caracteres.',
            'stages.*.probability.required' => 'La probabilidad debe estar entre 0 y 100 %.',
            'stages.*.probability.integer' => 'La probabilidad debe estar entre 0 y 100 %.',
            'stages.*.probability.min' => 'La probabilidad debe estar entre 0 y 100 %.',
            'stages.*.probability.max' => 'La probabilidad debe estar entre 0 y 100 %.',
            'stages.*.wip_limit.integer' => 'El límite WIP debe ser un número mayor que 0 o quedar vacío.',
            'stages.*.wip_limit.min' => 'El límite WIP debe ser un número mayor que 0 o quedar vacío.',
            'stages.*.wip_limit.max' => 'El límite WIP debe ser un número mayor que 0 o quedar vacío.',
            'stages.*.kind.in' => 'Elige Abierta, Ganada o Perdida.',
            'stages.*.required_fields.*.in' => 'Ese campo no se puede exigir para entrar a la etapa.',
        ]);

        $v->after(function ($v) use ($input, $pipeline) {
            $name = $input['name'] ?? null;
            if (is_string($name) && $name !== '' && PipelineCatalog::nameTaken($name, $pipeline?->id)) {
                $v->errors()->add('name', 'Ya existe un pipeline con ese nombre.');
            }
            // Nombres de etapa repetidos dentro del mismo pipeline.
            $seen = [];
            foreach (($input['stages'] ?? []) as $i => $s) {
                $n = PipelineCatalog::norm(trim((string) ($s['name'] ?? '')));
                if ($n === '') {
                    continue;
                }
                if (isset($seen[$n])) {
                    $v->errors()->add("stages.$i.name", 'Ya hay otra etapa con ese nombre.');
                }
                $seen[$n] = true;
            }
        });

        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $data = $v->validated();

        $stages = null;
        if (array_key_exists('stages', $data)) {
            // validated() arma el arreglo regla por regla: una etapa sin «id» puede quedar al final. El orden
            // del editor (índice original) es el orden de las etapas.
            ksort($data['stages']);
            $stages = array_map(function ($s) {
                $kind = $s['kind'] ?? 'open';
                $fields = array_values(array_unique($s['required_fields'] ?? []));

                return array_filter([
                    'id' => isset($s['id']) ? (int) $s['id'] : null,
                    'name' => trim($s['name']),
                    'probability' => (int) $s['probability'],
                    'wip_limit' => isset($s['wip_limit']) && $s['wip_limit'] !== '' ? (int) $s['wip_limit'] : null,
                    'is_won' => $kind === 'won',
                    'is_lost' => $kind === 'lost',
                ], fn ($x) => $x !== null) + ['wip_limit' => null, 'required_fields' => $fields ?: null];
            }, array_values($data['stages']));
        }

        return [
            'name' => $data['name'],
            'channel' => $data['channel'] ?? null,
            'is_default' => array_key_exists('is_default', $data) && $data['is_default'] !== null ? (bool) $data['is_default'] : null,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null ? (bool) $data['is_active'] : null,
            'stages' => $stages,
            'removed' => array_values($data['removed'] ?? []),
        ];
    }
}

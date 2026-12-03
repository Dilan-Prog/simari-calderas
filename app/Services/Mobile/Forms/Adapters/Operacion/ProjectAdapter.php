<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Project;
use App\Models\ProjectPhase;
use App\Services\Erp\DocumentFlow;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\ProjectService;
use App\Support\Mobile\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Proyectos (ProjectService). Alta, edición y estado sin internet. Las fases se
 * mandan completas en `phases` (ProjectService::syncPhases las borra y recrea):
 * si la edición trae `phases`, se exige que la versión base coincida (409 si
 * alguien guardó el proyecto mientras tanto). Sin `phases` las fases no se tocan.
 */
class ProjectAdapter extends OperacionAdapter
{
    private function service(): ProjectService
    {
        return app(ProjectService::class);
    }

    public function rules(?Model $record = null): array
    {
        return [
            'name'                    => ['required', 'string', 'max:255'],
            'description'             => ['nullable', 'string'],
            'customer_id'             => ['nullable', 'integer', 'exists:customers,id'],
            'company'                 => ['nullable', 'string', 'max:255'],
            'manager_user_id'         => ['nullable', 'integer', 'exists:users,id'],
            'estimated_duration_days' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'estimated_time'          => ['nullable', 'string', 'max:255'],
            'start_date'              => ['nullable', 'date'],
            'due_date'                => ['nullable', 'date'],
            'status'                  => ['nullable', Rule::in(array_keys(Project::STATUSES))],
            'notes'                   => ['nullable', 'string'],
            'phases'                  => ['nullable', 'array'],
            'phases.*.name'           => ['nullable', 'string', 'max:255'],
            'phases.*.description'    => ['nullable', 'string'],
            'phases.*.requirements'   => ['nullable', 'string'],
            'phases.*.status'         => ['nullable', Rule::in(array_keys(ProjectPhase::STATUSES))],
            'phases.*.progress'       => ['nullable', 'integer', 'min:0', 'max:100'],
            'phases.*.start_date'     => ['nullable', 'date'],
            'phases.*.end_date'       => ['nullable', 'date'],
            'phases.*.assignees'      => ['nullable', 'array'],
            'phases.*.assignees.*'    => ['integer', 'exists:users,id'],
        ];
    }

    public function validate(array $data, ?Model $record = null): array
    {
        $rules = $this->rules($record);
        if (filled($data['start_date'] ?? null)) {
            $rules['due_date'][] = 'after_or_equal:start_date'; // igual que el panel: solo si hay inicio
        }

        return $this->validateWith($data, $rules, [], ['due_date' => 'fecha compromiso', 'start_date' => 'fecha de inicio']);
    }

    public function values(Model $record): array
    {
        $out = parent::values($record);
        $out['phases'] = $record->phases()->with('assignees:id')->get()->map(fn ($p) => [
            'id'           => $p->id,
            'name'         => $p->name,
            'description'  => $p->description,
            'requirements' => $p->requirements,
            'status'       => $p->status,
            'progress'     => (int) $p->progress,
            'start_date'   => $this->dateValue($p->start_date),
            'end_date'     => $this->dateValue($p->end_date),
            'assignees'    => $p->assignees->pluck('id')->all(),
        ])->values()->all();

        return $out;
    }

    private function attributes(array $v): array
    {
        $data = $v;
        unset($data['phases']);

        return $data;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(
            fn () => $this->service()->create($this->attributes($v), $v['phases'] ?? [], $ctx->user->id),
            3
        ));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);
        $phases = array_key_exists('phases', $data) ? ($v['phases'] ?? []) : null;

        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record, $v, $phases, $ctx) {
            /** @var Project $project */
            $project = Project::lockForUpdate()->findOrFail($record->getKey());
            if ($phases !== null) {
                $this->assertVersion($project, $ctx, 'El proyecto cambió en el servidor; revisa las fases antes de guardar.');
            }
            $project = $this->service()->update($project, $this->attributes($v), $phases);
            if ($phases !== null) {
                $project->touch(); // nueva versión aunque solo cambien las fases
            }
            $this->service()->syncDocumentFlow($project);

            return $project;
        }));
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->asUser($ctx, function () use ($record) {
            DocumentFlow::unlinkAll($record);
            $record->delete();
        });
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'status') {
            throw $this->unknownAction($action);
        }
        $v = $this->validateWith($data, ['status' => ['required', Rule::in(array_keys(Project::STATUSES))]], [], ['status' => 'estado']);

        return $this->asUser($ctx, fn () => $this->service()->changeStatus($record, $v['status']));
    }
}

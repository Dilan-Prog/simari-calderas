<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Models\Workflow;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Automatizaciones: desde la app solo se encienden y apagan (con internet).
 * El editor, las altas y el borrado se quedan en el panel.
 *
 * Mismo efecto que WorkflowController::toggleActive (actualiza `is_active`), pero
 * con el estado explícito en vez de invertirlo: repetir la petición no lo
 * vuelve a cambiar.
 */
class AutomationAdapter extends BaseAdapter
{
    public function values(Model $record): array
    {
        /** @var Workflow $record */
        return [
            'is_active' => (bool) $record->is_active,
            'name'      => $record->name,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Las automatizaciones se crean en el panel web.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Las automatizaciones se editan en el panel web.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Las automatizaciones se borran en el panel web.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Workflow $record */
        if (! in_array($action, ['activate', 'deactivate'], true) || $record->is_template) {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }

        $active = $action === 'activate';
        if ((bool) $record->is_active !== $active) {
            $record->update(['is_active' => $active]);
        }

        return $record->fresh();
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        if ($record->is_template) {
            return false;
        }

        return match ($action) {
            'activate'   => ! $record->is_active,
            'deactivate' => (bool) $record->is_active,
            default      => false,
        };
    }
}

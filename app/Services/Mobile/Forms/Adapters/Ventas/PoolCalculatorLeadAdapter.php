<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\PoolCalculatorLead;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Leads de la calculadora de alberca: solo «Vincular a cotización»
 * (PoolCalculatorLeadController::markMatched). Los leads los crea la web pública.
 */
class PoolCalculatorLeadAdapter extends BaseAdapter
{
    public function values(Model $record): array
    {
        /** @var PoolCalculatorLead $record */
        return ['status' => $record->status, 'quote_id' => $record->matched_quote_id];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Estos leads los crea la calculadora pública.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Estos leads no se editan desde la app.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Estos leads no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'link_quote') {
            return parent::action($action, $record, $data, $ctx);
        }

        // Misma regla que el panel: la cotización debe existir.
        $validated = Validator::make($data, ['quote_id' => 'required|integer|exists:quotes,id'], [], ['quote_id' => 'cotización'])->validate();

        /** @var PoolCalculatorLead $record */
        $record->update(['status' => 'cotizado', 'matched_quote_id' => (int) $validated['quote_id']]);

        return $record->fresh();
    }
}

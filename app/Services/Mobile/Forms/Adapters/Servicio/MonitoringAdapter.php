<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Http\Controllers\Backend\MonitoringController;
use App\Models\MonitoringEntry;
use App\Models\MonitoringEquipment;
use App\Models\MonitoringProgram;
use App\Models\MonitoringProgramItem;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Monitoreo de agua y químicos.
 *
 *  - Acción «record_entry» (offline validate): lectura o dosis de un elemento del
 *    programa, con las validaciones de MonitoringController::validateEntry (elemento del
 *    programa, equipo del cliente, fecha dentro del programa). in_range lo calcula el modelo.
 *  - Alta/edición del programa con sus elementos y alta de equipos: solo con conexión
 *    (validateProgram / syncItems / validateEquipment del panel, y la confirmación de
 *    borrado en cascada de elementos con registros).
 *
 * Las validaciones del panel son métodos privados del controlador; se invocan tal cual
 * (Closure::call) para no duplicar reglas. Si se mueven a un servicio, cambiar aquí.
 */
class MonitoringAdapter extends ServicioAdapter
{
    public function modelClass(): string
    {
        return MonitoringProgram::class;
    }

    /** Llama a un método (privado) del controlador del panel con su propio $this. */
    private function panel(string $method, ...$args): mixed
    {
        $controller = app(MonitoringController::class);

        return (fn (...$a) => $this->{$method}(...$a))->call($controller, ...$args);
    }

    private function request(array $data): Request
    {
        return Request::create('/', 'POST', $data);
    }

    // ── Programa (solo online) ────────────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->panel('validateProgram', $this->request($data));

        return DB::transaction(function () use ($v, $ctx) {
            $program = MonitoringProgram::create([
                'customer_id'        => $v['customer_id'],
                'name'               => $v['name'],
                'start_date'         => $v['start_date'],
                'weeks'              => $v['weeks'],
                'status'             => $v['status'],
                'notes'              => $v['notes'] ?? null,
                'created_by_user_id' => $ctx->user->id,
            ]);
            $this->panel('syncItems', $program, $v['items'] ?? []);

            return $program->fresh();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var MonitoringProgram $record */
        $this->ensureVersion($record, $ctx);
        $request = $this->request($data);
        $v = $this->panel('validateProgram', $request);

        // Igual que MonitoringController::update: quitar elementos con registros pide confirmación.
        $submitted = collect($v['items'] ?? [])->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        $withEntries = $record->items()->withCount('entries')->get()
            ->reject(fn (MonitoringProgramItem $i) => in_array($i->id, $submitted, true))
            ->filter(fn (MonitoringProgramItem $i) => $i->entries_count > 0);

        if ($withEntries->isNotEmpty() && ! $request->boolean('confirm_cascade')) {
            $names = $withEntries->map(fn ($i) => $i->name . ' (' . $i->entries_count . ' registros)')->implode(', ');
            throw ValidationException::withMessages([
                'items' => 'No se pueden quitar elementos con registros sin confirmar: ' . $names . '.',
            ]);
        }

        return DB::transaction(function () use ($record, $v) {
            $record->update([
                'customer_id' => $v['customer_id'],
                'name'        => $v['name'],
                'start_date'  => $v['start_date'],
                'weeks'       => $v['weeks'],
                'status'      => $v['status'],
                'notes'       => $v['notes'] ?? null,
            ]);
            $this->panel('syncItems', $record, $v['items'] ?? []);

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        // Borra en cascada elementos y registros: solo desde el panel.
        throw $this->notAvailable('borrado');
    }

    public function values(Model $record): array
    {
        /** @var MonitoringProgram $record */
        return [
            'customer_id'     => $record->customer_id,
            'name'            => $record->name,
            'start_date'      => $record->start_date?->format('Y-m-d'),
            'weeks'           => (int) $record->weeks,
            'status'          => $record->status,
            'notes'           => $record->notes,
            'items'           => $record->items()->get()->map(fn (MonitoringProgramItem $i) => [
                'id'                 => $i->id,
                'kind'               => $i->kind,
                'name'               => $i->name,
                'unit'               => $i->unit,
                'limit_min'          => $i->limit_min,
                'limit_max'          => $i->limit_max,
                'product_id'         => $i->product_id,
                'planned_daily_dose' => $i->planned_daily_dose,
                'start_week'         => (int) $i->start_week,
                'end_week'           => (int) $i->end_week,
            ])->values()->all(),
            'confirm_cascade' => false,
        ];
    }

    // ── Acciones ──────────────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var MonitoringProgram $record */
        return match ($action) {
            'record_entry'  => $this->recordEntry($record, $data, $ctx),
            'add_equipment' => $this->addEquipment($record, $data),
            default         => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    /** MonitoringController::storeEntry (registro hecho por el personal). */
    private function recordEntry(MonitoringProgram $program, array $data, WriteContext $ctx): Model
    {
        $v = $this->panel('validateEntry', $this->request($data), $program);
        $item = $program->items()->findOrFail($v['item_id']);

        MonitoringEntry::create([
            'program_id'          => $program->id,
            'item_id'             => $item->id,
            'equipment_id'        => $v['equipment_id'] ?? null,
            'entry_type'          => $item->isChemical() ? MonitoringEntry::TYPE_DOSE : MonitoringEntry::TYPE_READING,
            'entry_date'          => $v['entry_date'],
            'value'               => $v['value'],
            'note'                => $v['note'] ?? null,
            'recorded_by_user_id' => $ctx->user->id,
        ]);

        // No se toca el programa (updated_at) para no provocar 409 en otros registros encolados.
        return $program;
    }

    /** MonitoringController::storeEquipment, para el cliente del programa. */
    private function addEquipment(MonitoringProgram $program, array $data): Model
    {
        $v = $this->panel('validateEquipment', $this->request($data));

        MonitoringEquipment::create($v + [
            'customer_id' => $program->customer_id,
            'created_via' => 'staff',
        ]);

        return $program;
    }
}

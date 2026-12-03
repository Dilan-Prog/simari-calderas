<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Models\ServiceLog;
use App\Models\TechnicalService;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Calendario de Servicios: la única escritura es «Reprogramar» (fecha y hora).
 *
 * Mismas reglas que Backend\ServiceCalendarController::reschedule (la lógica vive en
 * el controlador, no hay servicio que llamar): 422 si el servicio está completado o
 * cancelado, sin cambios no deja bitácora, si cambia actualiza fecha/hora (y
 * week_number si lo tenía) y deja ServiceLog `rescheduled`.
 *
 * Para la Bandeja de salida la app manda además la fecha/hora que veía
 * (original_date / original_time): si en el servidor ya no coinciden → 409.
 */
class ServiceCalendarAdapter extends ServicioAdapter
{
    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    public function modelClass(): string
    {
        return TechnicalService::class;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw $this->notAvailable('alta');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw $this->notAvailable('edición');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw $this->notAvailable('borrado');
    }

    public function values(Model $record): array
    {
        /** @var TechnicalService $record */
        return [
            'service_date' => $record->service_date?->format('Y-m-d'),
            'service_time' => $record->service_time ? substr((string) $record->service_time, 0, 5) : null,
            'status'       => $record->status,
        ];
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'reschedule') {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }
        /** @var TechnicalService $record */
        $v = $this->validateAction($action, $data, [
            'service_date'  => ['required', 'date_format:Y-m-d'],
            'service_time'  => ['nullable', 'regex:' . self::TIME],
            'original_date' => ['nullable', 'date_format:Y-m-d'],
            'original_time' => ['nullable', 'regex:' . self::TIME],
        ]);

        if (in_array($record->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('No se puede reprogramar un servicio en estado ' . $record->status_label . '.');
        }

        $oldDate = $record->service_date?->format('Y-m-d');
        $oldTime = $record->service_time ? substr((string) $record->service_time, 0, 5) : null;

        // Detección de conflicto: lo que la app tenía vs. lo que hay hoy en el servidor.
        if (array_key_exists('original_date', $data) || array_key_exists('original_time', $data)) {
            $origDate = $v['original_date'] ?? null;
            $origTime = filled($v['original_time'] ?? null) ? substr($v['original_time'], 0, 5) : null;
            $dateMoved = array_key_exists('original_date', $data) && $origDate !== $oldDate;
            $timeMoved = array_key_exists('original_time', $data) && $origTime !== $oldTime;
            if ($dateMoved || $timeMoved) {
                throw $this->conflict(
                    'Este servicio ya fue reprogramado en el servidor (ahora: ' . ($oldDate ?? 'sin fecha') . ' ' . ($oldTime ?? '') . '). Revisa la fecha antes de volver a intentarlo.',
                    $record
                );
            }
        }

        $newDate = Carbon::parse($v['service_date'])->format('Y-m-d');
        $newTime = filled($v['service_time'] ?? null) ? substr($v['service_time'], 0, 5) : $oldTime;

        if ($newDate === $oldDate && $newTime === $oldTime) {
            return $record; // sin cambios: igual que el panel, no deja bitácora
        }

        DB::transaction(function () use ($record, $newDate, $newTime, $oldDate, $oldTime, $ctx) {
            $update = ['service_date' => $newDate, 'service_time' => $newTime];
            if ($record->week_number) {
                $update['week_number'] = Carbon::parse($newDate)->isoWeek;
            }
            $record->update($update);

            ServiceLog::create([
                'service_id'           => $record->id,
                'action'               => 'rescheduled',
                'comment'              => 'Reprogramado desde el calendario: ' . ($oldDate ?? '—') . ' ' . ($oldTime ?? '') . ' → ' . $newDate . ' ' . ($newTime ?? ''),
                'performed_by_user_id' => $ctx->user->id,
            ]);
        });

        return $record->fresh();
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'reschedule' && ! in_array($record->status, ['completed', 'cancelled'], true);
    }
}

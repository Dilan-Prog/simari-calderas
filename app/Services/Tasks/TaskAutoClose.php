<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Services\WorkflowActionExecutor;

/**
 * «Se cierra sola» (Tareas v2): las tareas que crea una automatización porque faltaba un dato de contacto
 * (flag_missing_contact → auto_close_on 'email'|'whatsapp') se cierran solas cuando el registro relacionado
 * ya tiene ese dato, con el mismo criterio que usan los envíos de la automatización
 * (WorkflowActionExecutor::hasContactFor). Se cierran una sola vez: si alguien la reabre,
 * TaskActions apaga auto_close_on y ya no se vuelve a cerrar.
 */
class TaskAutoClose
{
    const CHANNEL_LABELS = [
        'email'    => 'correo',
        'whatsapp' => 'WhatsApp',
    ];

    public function __construct(private WorkflowActionExecutor $executor)
    {
    }

    /** Revisa una tarea; la cierra y regresa true si ya se cumple la condición. */
    public function check(Task $task): bool
    {
        $channel = $task->auto_close_on;
        if (! isset(self::CHANNEL_LABELS[$channel]) || $task->auto_closed_at || $task->status === 'closed' || $task->trashed()) {
            return false;
        }

        $taskable = $task->taskable;
        if (! $taskable || ! $this->executor->hasContactFor($taskable, $channel)) {
            return false;
        }

        $now = now();
        $task->update(array_filter([
            'status'         => 'closed',
            'closed_at'      => $task->closed_at ? null : $now,
            'auto_closed_at' => $now,
        ]));

        $label = $task->taskableLabel() ?? 'El registro relacionado';
        $task->logEvent('status', 'Cerrada automáticamente: ' . $label . ' ya tiene ' . self::CHANNEL_LABELS[$channel], null);

        return true;
    }

    /** Revisa todas las tareas pendientes de cerrarse solas; regresa cuántas cerró. */
    public function sweep(): int
    {
        $closed = 0;
        Task::query()
            ->whereNotNull('auto_close_on')->whereNull('auto_closed_at')
            ->where('status', '!=', 'closed')
            ->whereNotNull('taskable_type')->whereNotNull('taskable_id')
            ->orderBy('id')
            ->each(function (Task $task) use (&$closed) {
                if ($this->check($task)) {
                    $closed++;
                }
            });

        return $closed;
    }
}

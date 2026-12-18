<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Acciones de Tareas v2 sobre una tarea (las usan la hoja, el tablero, la ficha y las acciones en lote).
 * Cada cambio real queda en task_events con el mismo texto que el TaskController clásico, y en
 * system_logs por LogsActivity. Devuelven true si hubo cambio.
 */
class TaskActions
{
    /** Pasa a «Cerrada» y fija closed_at la primera vez (mismo criterio que el clásico). */
    public function complete(Task $task, ?User $actor): bool
    {
        if ($task->status === 'closed') {
            return false;
        }

        return $this->setStatus($task, 'closed', $actor);
    }

    /** Regresa a «Abierto»; closed_at se conserva como historial. */
    public function reopen(Task $task, ?User $actor): bool
    {
        if ($task->status !== 'closed') {
            return false;
        }

        return $this->setStatus($task, 'open', $actor);
    }

    public function setStatus(Task $task, string $status, ?User $actor): bool
    {
        abort_unless(array_key_exists($status, Task::STATUSES), 422);
        if ($task->status === $status) {
            return false;
        }
        // «Se cierra sola»: si la había cerrado el sistema, reabrirla (a cualquier estado) apaga el cierre automático.
        $disableAutoClose = $task->status === 'closed' && $status !== 'closed' && $task->auto_closed_at && $task->auto_close_on;
        $data = ['status' => $status];
        if ($status === 'closed' && ! $task->closed_at) {
            $data['closed_at'] = now();
        }
        if ($disableAutoClose) {
            $data['auto_close_on'] = null;
        }
        $task->update($data);
        $task->logEvent('status', 'Estatus actualizado a «' . Task::statusLabel($status) . '»', $actor?->id);
        if ($disableAutoClose) {
            $task->logEvent('edited', 'Cierre automático desactivado al reabrir', $actor?->id);
        }

        return true;
    }

    /** Cambia el responsable (null = sin asignar). */
    public function reassign(Task $task, ?int $userId, ?User $actor): bool
    {
        if ((int) $task->assigned_to === (int) $userId) {
            return false;
        }
        $task->update(['assigned_to' => $userId]);
        $task->load('assignee');
        $task->logEvent('assigned', 'Responsable cambiado a ' . ($task->assignee?->full_name ?? 'Sin asignar'), $actor?->id);

        return true;
    }

    /**
     * Mueve la fecha límite: '1d' | '3d' | '1w'. Sin fecha, parte de ahora (a las 09:00 del día destino).
     * Las cerradas no se posponen.
     */
    public function postpone(Task $task, string $by, ?User $actor): bool
    {
        $days = ['1d' => 1, '3d' => 3, '1w' => 7][$by] ?? null;
        abort_unless($days !== null, 422);
        if ($task->status === 'closed') {
            return false;
        }
        $before = $task->due_at;
        $new = $before ? $before->copy()->addDays($days) : now()->addDays($days)->setTime(9, 0);

        return $this->setDue($task, $new, $actor, $before);
    }

    public function setDue(Task $task, ?Carbon $due, ?User $actor, ?Carbon $before = null): bool
    {
        $before = $before ?? $task->due_at;
        if (($before?->format('Y-m-d H:i')) === ($due?->format('Y-m-d H:i'))) {
            return false;
        }
        $task->update(['due_at' => $due]);
        $task->logEvent('edited', 'Fecha límite cambiada: ' . ($before?->format('d/m/Y H:i') ?? '—') . ' → ' . ($due?->format('d/m/Y H:i') ?? '—'), $actor?->id);

        return true;
    }

    public function setPriority(Task $task, ?string $priority, ?User $actor): bool
    {
        abort_unless($priority === null || array_key_exists($priority, Task::PRIORITIES), 422);
        if ($task->priority === $priority) {
            return false;
        }
        $before = $task->priority;
        $task->update(['priority' => $priority]);
        $label = fn ($v) => $v ? (Task::PRIORITIES[$v] ?? $v) : '—';
        $task->logEvent('edited', 'Prioridad cambiada: ' . $label($before) . ' → ' . $label($priority), $actor?->id);

        return true;
    }

    public function addNote(Task $task, string $body, ?User $actor): void
    {
        $body = trim($body);
        if ($body === '') {
            return;
        }
        $task->notes()->create(['body' => $body, 'user_id' => $actor?->id]);
        $task->logEvent('note', 'Nota agregada', $actor?->id);
    }

    /** Borrado lógico (igual que el clásico): queda en «Todas» como «Eliminada por …». */
    public function delete(Task $task, User $actor): bool
    {
        if ($task->trashed()) {
            return false;
        }
        $task->update(['deleted_by' => $actor->id]);
        $task->logEvent('deleted', 'Tarea eliminada', $actor->id);
        $task->delete();

        return true;
    }

    /** Deshacer el borrado. */
    public function restore(Task $task, User $actor): bool
    {
        if (! $task->trashed()) {
            return false;
        }
        $task->restore();
        $task->update(['deleted_by' => null]);
        $task->logEvent('restored', 'Tarea restaurada', $actor->id);

        return true;
    }
}

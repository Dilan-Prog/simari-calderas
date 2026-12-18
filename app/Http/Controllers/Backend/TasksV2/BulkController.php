<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tareas v2 — acciones en lote de la hoja, del menú de fila y del Tablero (arrastrar entre estados).
 * POST /admin/tareas-v2/lote {action, ids[], …}. Todo pasa por TaskActions (task_events con el texto del clásico).
 *
 *   complete                         Completar (pasa a «Cerrada»)
 *   status    status | values{id:s}  Cambiar estado (Tablero) o deshacerlo
 *   reassign  user_id(null) | values Reasignar (null = Sin asignar) o deshacerlo
 *   postpone  by: 1d|3d|1w           Posponer
 *   due       values{id: fecha|null} Deshacer Posponer
 *   priority  priority | values      Cambiar prioridad o deshacerlo
 *   delete                           Eliminar (borrado lógico, deleted_by)
 *   restore                          Deshacer Eliminar
 *
 * Responde {ok, updated, message, previous:{id: valor anterior}} para que el JS ofrezca «Deshacer».
 * Las eliminadas solo admiten restore.
 */
class BulkController extends Controller
{
    public const ACTIONS = ['complete', 'status', 'reassign', 'postpone', 'due', 'priority', 'delete', 'restore'];

    public function __construct(private TaskActions $actions)
    {
    }

    public function run(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['nullable', Rule::in(array_keys(Task::STATUSES))],
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'by' => ['nullable', Rule::in(['1d', '3d', '1w'])],
            'values' => ['nullable', 'array'],
        ], [
            'action.in' => 'Acción en lote no válida.',
            'ids.required' => 'Selecciona al menos una tarea.',
            'ids.min' => 'Selecciona al menos una tarea.',
            'status.in' => 'Estado no válido.',
            'priority.in' => 'Prioridad no válida: usa Alta, Media o Baja.',
            'user_id.exists' => 'El responsable elegido ya no existe.',
            'by.in' => 'Posponer admite +1 día, +3 días o +1 semana.',
        ]);

        $action = $data['action'];
        $values = (array) ($data['values'] ?? []);
        $this->requireArgs($action, $request, $values);

        $actor = $request->user();
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $tasks = ($action === 'restore' ? Task::onlyTrashed() : Task::query())->whereIn('id', $ids)->with('assignee')->get();

        $previous = [];
        $updated = 0;
        foreach ($tasks as $task) {
            $id = $task->id;
            if ($values && in_array($action, ['status', 'reassign', 'due', 'priority'], true) && ! array_key_exists($id, $values)) {
                continue;
            }
            $before = match ($action) {
                'complete', 'status' => $task->status,
                'reassign' => $task->assigned_to !== null ? (int) $task->assigned_to : null,
                'postpone', 'due' => $task->due_at?->format('Y-m-d H:i'),
                'priority' => $task->priority,
                default => null,
            };
            $changed = match ($action) {
                'complete' => $this->actions->complete($task, $actor),
                'status' => $this->actions->setStatus($task, (string) ($values[$id] ?? $data['status'] ?? ''), $actor),
                'reassign' => $this->actions->reassign($task, $this->userFor($id, $values, $data), $actor),
                'postpone' => $this->actions->postpone($task, $data['by'], $actor),
                'due' => $this->actions->setDue($task, $this->dateFor($values[$id] ?? null), $actor),
                'priority' => $this->actions->setPriority($task, array_key_exists($id, $values) ? $values[$id] : ($data['priority'] ?? null), $actor),
                'delete' => $this->actions->delete($task, $actor),
                'restore' => $this->actions->restore($task, $actor),
            };
            if ($changed) {
                $updated++;
                if (! in_array($action, ['delete', 'restore'], true)) {
                    $previous[$id] = $before;
                }
            }
        }

        return response()->json([
            'ok' => true,
            'action' => $action,
            'updated' => $updated,
            'skipped' => count($ids) - $updated,
            'previous' => (object) $previous,
            'message' => $this->message($action, $updated, count($ids), $data),
        ]);
    }

    private function requireArgs(string $action, Request $request, array $values): void
    {
        $missing = match ($action) {
            'status' => ! $request->filled('status') && ! $values ? ['status' => 'Elige el estado.'] : null,
            'priority' => ! $request->filled('priority') && ! $values ? ['priority' => 'Elige la prioridad.'] : null,
            'postpone' => ! $request->filled('by') ? ['by' => 'Elige cuánto posponer: +1 día, +3 días o +1 semana.'] : null,
            'due' => ! $values ? ['values' => 'Faltan las fechas a restaurar.'] : null,
            'reassign' => ! $request->exists('user_id') && ! $values ? ['user_id' => 'Elige el nuevo responsable.'] : null,
            default => null,
        };
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }
        if ($action === 'status' && $values) {
            foreach ($values as $v) {
                if (! array_key_exists((string) $v, Task::STATUSES)) {
                    throw ValidationException::withMessages(['values' => 'Estado no válido.']);
                }
            }
        }
        if ($action === 'priority' && $values) {
            foreach ($values as $v) {
                if ($v !== null && ! array_key_exists((string) $v, Task::PRIORITIES)) {
                    throw ValidationException::withMessages(['values' => 'Prioridad no válida.']);
                }
            }
        }
        if ($action === 'reassign' && $values) {
            $uids = array_filter(array_map(fn ($v) => $v === null || $v === '' ? null : (int) $v, $values));
            if ($uids && User::whereIn('id', $uids)->count() !== count(array_unique($uids))) {
                throw ValidationException::withMessages(['values' => 'Algún responsable ya no existe.']);
            }
        }
    }

    private function userFor(int $id, array $values, array $data): ?int
    {
        $v = array_key_exists($id, $values) ? $values[$id] : ($data['user_id'] ?? null);

        return $v === null || $v === '' ? null : (int) $v;
    }

    private function dateFor($v): ?Carbon
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $v);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['values' => 'Fecha no válida.']);
        }
    }

    private function message(string $action, int $n, int $asked, array $data): string
    {
        $t = $n . ' ' . ($n === 1 ? 'tarea' : 'tareas');
        $msg = match ($action) {
            'complete' => 'Completar: ' . $t . ' en «Cerrada» · queda en el historial',
            'status' => 'Estado cambiado' . (isset($data['status']) && $data['status'] ? ' a «' . Task::statusLabel($data['status']) . '»' : '') . ': ' . $t,
            'reassign' => 'Reasignar: ' . $t . ' → ' . (($data['user_id'] ?? null) ? (User::find($data['user_id'])?->full_name ?? 'responsable') : 'Sin asignar'),
            'postpone' => 'Posponer ' . ['1d' => '+1 día', '3d' => '+3 días', '1w' => '+1 semana'][$data['by']] . ': ' . $t,
            'due' => 'Fecha límite restaurada: ' . $t,
            'priority' => 'Prioridad' . (isset($data['priority']) && $data['priority'] ? ' «' . Task::PRIORITIES[$data['priority']] . '»' : ' restaurada') . ': ' . $t,
            'delete' => 'Eliminar: ' . $t . ' · quedan en «Todas» como eliminadas',
            'restore' => 'Restauradas: ' . $t,
        };
        if ($asked > $n) {
            $s = $asked - $n;
            $msg .= ' (' . $s . ' sin cambio)';
        }

        return $msg;
    }
}

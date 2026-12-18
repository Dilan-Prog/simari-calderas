<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskActions;
use App\Support\TasksV2\TaskRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Acciones de una tarea en Tareas v2 (ficha, hoja y tablero): Completar, Reabrir, Reasignar, Posponer, Nota,
 * dependencias para el diálogo de Eliminar, Eliminar (borrado lógico) y Restaurar («Deshacer»).
 * Todo pasa por App\Services\Tasks\TaskActions (task_events con el texto del clásico).
 * JSON para fetch(); redirección a la ficha para formularios normales.
 */
class ActionsController extends Controller
{
    private const POSTPONE = ['1d' => '+1 día', '3d' => '+3 días', '1w' => '+1 semana'];

    public function __construct(private TaskActions $actions)
    {
    }

    public function complete(Request $request, Task $task)
    {
        $changed = $this->actions->complete($task, $this->actor($request));

        return $this->respond($request, $task, $changed
            ? $task->folio . ' completada · Estado «Cerrada» registrado en el historial'
            : $task->folio . ' ya estaba cerrada', $changed);
    }

    public function reopen(Request $request, Task $task)
    {
        $changed = $this->actions->reopen($task, $this->actor($request));

        return $this->respond($request, $task, $changed
            ? $task->folio . ' reabierta · Estado «Abierto» (la fecha de cierre se conserva como historial)'
            : $task->folio . ' no estaba cerrada', $changed);
    }

    public function reassign(Request $request, Task $task)
    {
        $data = $request->validate(
            ['user_id' => ['nullable', 'integer', Rule::exists('users', 'id')]],
            ['user_id.exists' => 'Elige un responsable de la lista (F4).', 'user_id.integer' => 'Elige un responsable de la lista (F4).']
        );
        $changed = $this->actions->reassign($task, isset($data['user_id']) ? (int) $data['user_id'] : null, $this->actor($request));
        $who = $task->assignee?->full_name ?? 'Sin asignar';

        return $this->respond($request, $task, $changed ? 'Responsable de ' . $task->folio . ': ' . $who . ' · queda en el historial' : $task->folio . ' ya tenía ese responsable', $changed);
    }

    public function postpone(Request $request, Task $task)
    {
        $data = $request->validate(['by' => ['required', Rule::in(array_keys(self::POSTPONE))]], [
            'by.required' => 'Elige cuánto posponer: +1 día, +3 días o +1 semana.',
            'by.in' => 'Elige cuánto posponer: +1 día, +3 días o +1 semana.',
        ]);
        if ($task->status === 'closed') {
            $msg = 'Las tareas cerradas no se posponen: reábrela primero.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'errors' => ['by' => [$msg]]], 422)
                : redirect()->route('admin.tasks-v2.show', $task)->with('error', $msg);
        }
        $changed = $this->actions->postpone($task, $data['by'], $this->actor($request));
        $task->refresh();

        return $this->respond($request, $task, $task->folio . ' pospuesta ' . self::POSTPONE[$data['by']] . ' · vence ' . FichaController::dateLabel($task->due_at), $changed);
    }

    public function note(Request $request, Task $task)
    {
        $request->merge(['body' => trim((string) $request->input('body', ''))]);
        $data = $request->validate(['body' => 'required|string|max:2000'], [
            'body.required' => 'Escribe la nota antes de guardarla.',
            'body.max' => 'La nota admite hasta 2000 caracteres.',
        ]);
        $actor = $this->actor($request);
        $this->actions->addNote($task, $data['body'], $actor);
        $note = $task->notes()->with('author')->first();
        $message = 'Nota agregada · queda en el historial de ' . $task->folio;

        if (! $request->expectsJson()) {
            return redirect(route('admin.tasks-v2.show', $task) . '?tab=notas')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'note' => [
                'id' => $note->id,
                'body' => $note->body,
                'who' => $note->author?->full_name ?? 'Sistema',
                'when' => FichaController::dateLabel($note->created_at),
            ],
            'event' => ['when' => FichaController::dateLabel(now()), 'who' => $actor?->full_name ?? 'Sistema', 'what' => 'Nota agregada'],
            'notes_count' => $task->notes()->count(),
        ], 201);
    }

    /**
     * Lo que se afecta al eliminar (solo avisos; nada bloquea): notas y movimientos que se conservan, el contador
     * «Tareas vencidas» del lead relacionado y cómo queda en la vista «Todas».
     */
    public function dependencies(Request $request, Task $task): JsonResponse
    {
        $task->loadMissing(['taskable', 'assignee']);
        $actor = $this->actor($request);
        $notes = $task->notes()->count();
        $events = $task->events()->count();
        $row = TaskRow::make($task);
        $warnings = [];

        if ($notes || $events) {
            $warnings[] = [
                'label' => self::plural($notes, 'nota', 'notas') . ' y ' . self::plural($events, 'movimiento', 'movimientos') . ' del historial: se conservan con la tarea',
                'effect' => 'No impide; quedan guardados y vuelven si la restauras.',
            ];
        }
        if ($task->taskable instanceof Lead && $task->status !== 'closed') {
            $lead = $task->taskable;
            $warnings[] = $row['due_state'] === 'overdue'
                ? ['label' => 'El lead ' . $lead->display_name . ' deja de contar esta tarea en «Tareas vencidas» del Embudo y la Bandeja',
                    'effect' => 'No impide; el contador baja en cuanto se elimina.']
                : ['label' => 'El lead ' . $lead->display_name . ' deja de mostrar esta tarea abierta en el Embudo y la Bandeja',
                    'effect' => 'No impide; vuelve a aparecer si la restauras.'];
        }
        $warnings[] = [
            'label' => 'Queda visible en la vista «Todas» como «Eliminada por ' . ($actor?->full_name ?? 'ti') . '» (borrado lógico)',
            'effect' => 'No se destruye: «Deshacer» o «Restaurar» la regresan tal como estaba.',
        ];

        return response()->json([
            'task' => [
                'id' => $task->id,
                'folio' => $task->folio,
                'title' => $task->title,
                'label' => $task->folio . ' · ' . $task->title,
                'status' => $task->status,
                'status_label' => $row['status_label'],
                'meta' => implode(' · ', array_filter([
                    $row['owner'] ?: 'Sin asignar',
                    $task->due_at ? 'vence ' . FichaController::dateLabel($task->due_at) : null,
                    $row['related']['label'] ? $row['related']['kind'] . ' · ' . $row['related']['label'] : null,
                ])),
            ],
            'warnings' => $warnings,
            'blocking' => [],
            'alternative' => [
                'label' => 'Completar en su lugar',
                'available' => $task->status !== 'closed',
                'why' => $task->status === 'closed' ? 'Ya está cerrada.' : null,
                'url' => route('admin.tasks-v2.complete', $task),
            ],
            'note' => 'Borrado lógico: la tarea no se destruye, queda en la vista «Todas» como «Eliminada por …» y su historial se conserva.',
        ]);
    }

    public function destroy(Request $request, Task $task)
    {
        $actor = $this->actor($request);
        abort_unless($actor, 403);
        $this->actions->delete($task, $actor);
        $message = $task->folio . ' eliminada · queda en «Todas» como «Eliminada por ' . $actor->full_name . '»';

        if (! $request->expectsJson()) {
            return redirect()->route('admin.tasks-v2.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'id' => $task->id,
            'folio' => $task->folio,
            'undo_url' => route('admin.tasks-v2.restore', $task->id),
        ]);
    }

    public function restore(Request $request, Task $task)
    {
        $actor = $this->actor($request);
        abort_unless($actor, 403);
        $changed = $this->actions->restore($task, $actor);

        return $this->respond($request, $task, $changed ? $task->folio . ' restaurada' : $task->folio . ' no estaba eliminada', $changed);
    }

    // ------------------------------------------------------------------

    private function actor(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }

    private static function plural(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }

    private function respond(Request $request, Task $task, string $message, bool $changed): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return redirect()->route('admin.tasks-v2.show', $task->id)->with('success', $message);
        }
        $fresh = TaskRow::query(true)->findOrFail($task->id);

        return response()->json([
            'message' => $message,
            'changed' => $changed,
            'task' => TaskRow::make($fresh, TaskRow::emailTaskIds(collect([$fresh]))),
            // Para el control optimista de la ficha en Editar (Completar / Reabrir sin salir del formulario).
            'updated_at' => $fresh->updated_at?->toIso8601String(),
        ]);
    }
}

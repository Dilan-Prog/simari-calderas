<?php

namespace App\Http\Controllers\Backend\DealsV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * «Agendar tarea» de Negocios v2 (decisión D1): crea una tarea del módulo Tareas (App\Models\Task) ligada al
 * negocio (taskable = Deal), con los mismos tipos, prioridades, estatus y bitácora (task_events) que
 * Backend\TaskController; y completa / reabre una tarea del negocio desde la pestaña «Tareas».
 */
class TaskController extends Controller
{
    public function store(Request $request, Deal $deal): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'due_date' => 'nullable|date_format:Y-m-d',
            'due_time' => 'nullable|date_format:H:i',
            'priority' => 'nullable|in:' . implode(',', array_keys(Task::PRIORITIES)),
            'type' => 'nullable|in:' . implode(',', array_keys(Task::TYPES)),
            'assigned_to' => 'nullable|exists:users,id',
        ], [
            'title.required' => 'Escribe el título de la tarea.',
            'due_date.date_format' => 'La fecha de vencimiento no es válida.',
            'due_time.date_format' => 'La hora no es válida (HH:MM).',
            'priority.in' => 'Elige una prioridad de la lista.',
            'assigned_to.exists' => 'El responsable no existe.',
        ]);

        $due = null;
        if (! empty($data['due_date'])) {
            $due = Carbon::parse($data['due_date'] . ' ' . ($data['due_time'] ?? '09:00'));
        }

        $task = Task::create([
            'taskable_type' => Deal::class,
            'taskable_id' => $deal->id,
            'title' => trim($data['title']),
            'description' => $data['description'] ?? null,
            'due_at' => $due,
            'priority' => $data['priority'] ?? 'media',
            'type' => $data['type'] ?? null,
            'status' => 'open',
            'assigned_to' => $data['assigned_to'] ?? $request->user()->id,
        ]);
        $task->logEvent('created', 'Tarea creada desde el negocio ' . $deal->folio, $request->user()?->id);

        return response()->json([
            'message' => 'Tarea agendada: «' . $task->title . '».',
            'task' => self::row($task->fresh('assignee')),
        ], 201);
    }

    public function toggle(Request $request, Task $task): JsonResponse
    {
        abort_unless($task->taskable_type === Deal::class && $task->taskable_id, 404);

        $closing = $task->status !== 'closed';
        $data = ['status' => $closing ? 'closed' : 'open'];
        if ($closing && ! $task->closed_at) {
            $data['closed_at'] = now();
        }
        $task->update($data);
        $task->logEvent('status', 'Estatus actualizado a «' . Task::statusLabel($task->status) . '»', $request->user()?->id);

        return response()->json([
            'message' => $closing ? 'Tarea completada: «' . $task->title . '».' : 'Tarea reabierta: «' . $task->title . '».',
            'task' => self::row($task->fresh('assignee')),
        ]);
    }

    /** Forma de una tarea en la pestaña «Tareas» de la ficha (título, «fecha · responsable» y chip). */
    public static function row(Task $t): array
    {
        $closed = $t->status === 'closed';
        $due = $t->due_at;
        if ($closed) {
            $chip = ['Completada', 'ok'];
        } elseif ($due && $due->isToday()) {
            $chip = ['Hoy', 'warn'];
        } elseif ($due && $due->isPast()) {
            $chip = ['Vencida', 'bad'];
        } elseif ($due) {
            $chip = ['Próxima', 'info'];
        } else {
            $chip = ['Sin fecha', 'neu'];
        }
        $owner = $t->assignee ? trim($t->assignee->first_name . ' ' . mb_substr((string) $t->assignee->last_name, 0, 1) . '.') : 'Sin asignar';
        $when = $due ? ($due->isToday() ? 'Hoy ' . $due->format('H:i') : FichaController::shortDate($due) . ($due->format('H:i') !== '00:00' ? ' ' . $due->format('H:i') : '')) : 'Sin fecha';

        return [
            'id' => $t->id,
            'title' => $t->title,
            'sub' => $when . ' · ' . $owner,
            'status' => $t->status,
            'closed' => $closed,
            'chip' => $chip,
            'priority' => $t->priority ? (Task::PRIORITIES[$t->priority] ?? $t->priority) : null,
            'url' => \Illuminate\Support\Facades\Route::has('admin.tasks.show') ? route('admin.tasks.show', $t->id) : null,
            'toggle_url' => route('admin.deals-v2.tasks.toggle', $t->id),
        ];
    }
}

<?php

namespace App\Mail;

use App\Models\Task;
use App\Support\SapTasksUi;
use App\Support\TasksV2\TaskRow;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Recordatorio de una tarea por correo para su responsable («Avisar por: Correo»). Lo envía
 * tasks:send-reminders de forma síncrona; el comando captura cualquier fallo de transporte para
 * que el aviso en el panel y reminded_at no dependan del correo.
 */
class TaskReminderMail extends Mailable
{
    public function __construct(public readonly Task $task) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Recordatorio: ' . $this->task->title . ' (' . $this->task->folio . ')');
    }

    public function content(): Content
    {
        $task = $this->task;

        return new Content(view: 'emails.task-reminder', with: [
            'subjectLine' => 'Recordatorio: ' . $task->title,
            'rows' => [
                'Folio' => $task->folio,
                'Tarea' => $task->title,
                'Vence' => $task->due_at ? $task->due_at->format('d/m/Y H:i') : 'Sin fecha límite',
                'Prioridad' => Task::PRIORITIES[$task->priority] ?? $task->priority,
                'Relacionado' => $this->relatedLabel(),
                'Recordatorio' => Task::REMINDERS[$task->remind_offset][0] ?? null,
            ],
            'url' => SapTasksUi::settingOn() ? route('admin.tasks-v2.show', $task) : route('admin.tasks.show', $task),
        ]);
    }

    /** «Lead: Gabriela Ortiz · Lácteos del Bajío», o la referencia libre si no hay registro ligado. */
    private function relatedLabel(): ?string
    {
        try {
            $r = TaskRow::related($this->task);
        } catch (\Throwable $e) {
            report($e);

            return $this->task->related_reference ?: null;
        }
        if (! $r['label']) {
            return null;
        }

        return ($r['kind'] && $r['id'] ? $r['kind'] . ': ' : '') . $r['label'] . ($r['sub'] ? ' · ' . $r['sub'] : '');
    }
}

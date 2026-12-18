<?php

namespace App\Console\Commands;

use App\Mail\TaskReminderMail;
use App\Models\Task;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Recordatorios de Tareas v2: avisa en la campana del panel cuando llega el momento elegido
 * (15 min, 1 h o 1 día antes de la fecha límite) de cada tarea abierta. Un aviso por fecha límite:
 * reminded_at se fija al enviar y se limpia si cambian due_at o remind_offset.
 *
 * Con «Avisar por: Correo» además se envía un correo (síncrono) al responsable; si el correo falla
 * se reporta y el aviso en el panel y reminded_at siguen igual. Cada envío deja un movimiento
 * 'reminder' en el historial sin generar otra notificación.
 */
class SendTaskReminders extends Command
{
    protected $signature = 'tasks:send-reminders';

    protected $description = 'Envía los recordatorios de tareas que ya llegaron a su hora';

    public function handle(NotificationService $notifications): int
    {
        $sent = 0;
        Task::query()
            ->with('assignee')
            ->whereNotNull('remind_offset')->whereNotNull('due_at')->whereNull('reminded_at')
            ->where('status', '!=', 'closed')
            ->where('due_at', '<=', now()->addDay()->addMinute())
            ->orderBy('id')
            ->each(function (Task $task) use ($notifications, &$sent) {
                $at = $task->remindAt();
                if (! $at || $at->isFuture()) {
                    return;
                }
                $notifications->notifyTask($task, 'Recordatorio: ' . $task->title,
                    'Vence ' . $task->due_at->format('d/m/Y H:i') . ' · ' . (Task::REMINDERS[$task->remind_offset][0] ?? ''),
                    null, 'reminder:' . $task->due_at->timestamp);
                $task->forceFill(['reminded_at' => now()])->saveQuietly();

                // Movimiento directo (no logEvent) para no disparar otra notificación.
                $task->events()->create(['type' => 'reminder', 'title' => $this->deliver($task), 'user_id' => null]);
                $sent++;
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }

    /** Envía el correo si corresponde y devuelve el texto del movimiento. */
    private function deliver(Task $task): string
    {
        if ($task->remind_via !== 'correo') {
            return 'Recordatorio enviado en el panel';
        }

        $user = $task->assignee;
        if (! $user) {
            return 'Recordatorio enviado en el panel (sin responsable: no se envió correo)';
        }
        $name = trim((string) $user->full_name) ?: $user->email;
        if (! $user->email) {
            return 'Recordatorio enviado en el panel (' . $name . ' no tiene correo)';
        }

        try {
            Mail::to($user->email)->send(new TaskReminderMail($task));
        } catch (\Throwable $e) {
            report($e);

            return 'Recordatorio enviado en el panel; el correo a ' . $name . ' no se pudo enviar';
        }

        return 'Recordatorio enviado por correo a ' . $name;
    }
}

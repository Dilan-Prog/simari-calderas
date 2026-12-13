<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Recordatorios de Tareas v2: avisa en la campana del panel cuando llega el momento elegido
 * (15 min, 1 h o 1 día antes de la fecha límite) de cada tarea abierta. Un aviso por fecha límite:
 * reminded_at se fija al enviar y se limpia si cambian due_at o remind_offset.
 */
class SendTaskReminders extends Command
{
    protected $signature = 'tasks:send-reminders';

    protected $description = 'Envía los recordatorios de tareas que ya llegaron a su hora';

    public function handle(NotificationService $notifications): int
    {
        $sent = 0;
        Task::query()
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
                $sent++;
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }
}

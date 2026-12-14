<?php

namespace App\Console\Commands;

use App\Services\Tasks\TaskAutoClose;
use Illuminate\Console\Command;

/**
 * «Se cierra sola» (Tareas v2): cierra las tareas de «falta dato de contacto» cuyo registro relacionado
 * ya tiene el correo o el WhatsApp que faltaba.
 */
class AutoCloseTasks extends Command
{
    protected $signature = 'tasks:auto-close';

    protected $description = 'Cierra las tareas de «falta dato de contacto» cuando el dato ya existe';

    public function handle(TaskAutoClose $autoClose): int
    {
        $this->info('Tareas cerradas automáticamente: ' . $autoClose->sweep());

        return self::SUCCESS;
    }
}

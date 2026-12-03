<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema\Records;

/**
 * Registro único del módulo `devops` en la app (id 1): la consola SQL. Su única
 * operación es la acción «execute_sql» (DevOpsController::execute).
 */
class DevopsConsole extends VirtualFormRecord
{
    public const CONSOLE = 1;

    protected $table = 'system_logs';

    public static function forms(): array
    {
        return [
            self::CONSOLE => [
                'form' => 'sql', 'title' => 'Consola SQL',
                'subtitle' => 'Una sentencia por ejecución; las escrituras piden confirmación y respaldo',
                'version_sql' => "(select max(l.performed_at) from system_logs l where l.entity_type = 'sql')",
            ],
        ];
    }
}

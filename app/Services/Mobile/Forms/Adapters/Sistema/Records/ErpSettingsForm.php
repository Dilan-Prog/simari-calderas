<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema\Records;

/**
 * Registro único del módulo `erp-settings` en la app (id 1): claves erp.*,
 * términos del cotizador y, como acciones, los catálogos de tipos de servicio,
 * tipos de reporte y términos de cotización (ErpSettingController).
 */
class ErpSettingsForm extends VirtualFormRecord
{
    public const ERP = 1;

    protected $table = 'settings';

    public static function forms(): array
    {
        return [
            self::ERP => [
                'form' => 'erp', 'title' => 'Configuración ERP',
                'subtitle' => 'Ajustes, términos del cotizador y catálogos de servicio',
                'version_sql' => "(select max(s.updated_at) from settings s where s.group_name = 'erp')",
            ],
        ];
    }
}

<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema\Records;

/**
 * Formularios del módulo `settings` en la app (registro fijo por formulario):
 *  1 = Sitio y tienda (SettingController: claves de negocio y catálogo)
 *  2 = Correo SMTP (IntegrationController::update)
 *  3 = Mercado Pago (IntegrationController::updateMercadoPago)
 */
class SettingsForm extends VirtualFormRecord
{
    public const SITIO = 1;

    public const SMTP = 2;

    public const MERCADOPAGO = 3;

    /** Alias de una tabla real (ModuleCatalogValidator revisa que exista). */
    protected $table = 'settings';

    public static function forms(): array
    {
        return [
            self::SITIO => [
                'form' => 'sitio', 'title' => 'Sitio y tienda',
                'subtitle' => 'IVA, tipo de cambio, calculadora, etiquetas del catálogo y demás claves',
                'version_sql' => "(select max(s.updated_at) from settings s where s.group_name is null or s.group_name not in ('integraciones', 'erp'))",
            ],
            self::SMTP => [
                'form' => 'smtp', 'title' => 'Correo (SMTP)',
                'subtitle' => 'Servidor de salida y buzón de la bandeja de leads',
                'version_sql' => "(select max(s.updated_at) from settings s where s.`key` like 'mail.%')",
            ],
            self::MERCADOPAGO => [
                'form' => 'mercadopago', 'title' => 'Mercado Pago',
                'subtitle' => 'Llaves de las aplicaciones de cobro',
                'version_sql' => "(select max(s.updated_at) from settings s where s.`key` like 'mercadopago.%')",
            ],
        ];
    }
}

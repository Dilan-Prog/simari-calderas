<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Http\Controllers\Backend\Finance\ReceivableController;
use App\Http\Controllers\Backend\GoalController;
use App\Services\FinanceService;
use ReflectionClassConstant;

/**
 * Lee las reglas de validación del panel para que la app use exactamente las
 * mismas (y no una copia que se desfase si el panel cambia).
 */
class PanelRules
{
    /** FinanceDocumentController::documentRules() (reglas comunes de CxC y CxP). */
    public static function documentRules(): array
    {
        $controller = new class(app(FinanceService::class)) extends ReceivableController {
            public function panelDocumentRules(): array
            {
                return $this->documentRules();
            }
        };

        return $controller->panelDocumentRules();
    }

    /** GoalController::METRIC_TYPES (única fuente de verdad de las métricas de una meta). */
    public static function goalMetricTypes(): array
    {
        return (new ReflectionClassConstant(GoalController::class, 'METRIC_TYPES'))->getValue();
    }
}

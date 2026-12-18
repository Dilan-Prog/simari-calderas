<?php

/*
 * Negocios (Deals) — catálogos fijos de la vista SAP (decisiones del 13 dic 2026, nota 69 de la bóveda).
 */
return [
    // Motivos de pérdida (lista fija, sin tabla). Se guardan como texto en deals.lost_reason.
    // Obligatorio al marcar Perdido desde la vista nueva; la app móvil y la API siguen con motivo opcional.
    'lost_reasons' => [
        'Precio',
        'Se fue con la competencia',
        'Sin presupuesto',
        'Tiempos de entrega',
        'Dejó de responder',
        'Otro',
    ],

    // Días sin movimiento de etapa para considerar «estancado» un negocio abierto. Se puede cambiar
    // con el setting `deals.stalled_days` (Setting::get). Un solo umbral para toda la vista nueva.
    'stalled_days' => 14,
];

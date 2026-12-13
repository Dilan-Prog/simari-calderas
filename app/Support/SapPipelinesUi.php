<?php

namespace App\Support;

use App\Models\User;

/** Interruptor de Pipelines v2 para el registro de navegación ('sap' => ['switch' => ...]). */
class SapPipelinesUi
{
    public static function enabled(?User $user = null): bool
    {
        return SapDealsUi::pipelinesEnabled($user);
    }
}

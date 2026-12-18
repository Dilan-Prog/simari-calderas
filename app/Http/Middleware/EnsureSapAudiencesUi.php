<?php

namespace App\Http\Middleware;

use App\Support\SapAudiencesUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Rutas de Audiencias v2: 404 si el interruptor no está encendido para este usuario.
 * `sap.audiences` = pantallas; `sap.audiences:inbox` = «Agregar a audiencia…» desde el Inbox.
 */
class EnsureSapAudiencesUi
{
    public function handle(Request $request, Closure $next, string $screen = 'screens')
    {
        abort_unless($screen === 'inbox' ? SapAudiencesUi::inboxAddEnabled() : SapAudiencesUi::enabled(), 404);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\SapUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Productos: 404 si el interruptor no está encendido para este usuario. */
class EnsureSapUi
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapUi::enabled(), 404);

        // Abrir la vista nueva deja de fijar la clásica para el resto de la sesión (fase 7).
        if ($request->isMethod('GET') && $request->hasSession()) {
            $request->session()->forget(PreferSapProducts::SESSION_KEY);
        }

        return $next($request);
    }
}

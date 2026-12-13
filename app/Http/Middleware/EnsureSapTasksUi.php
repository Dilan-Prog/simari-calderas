<?php

namespace App\Http\Middleware;

use App\Support\SapTasksUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Tareas (sap.tasks): 404 si el interruptor no está encendido para este usuario. */
class EnsureSapTasksUi
{
    public const SESSION_KEY = 'sap_tasks_classic';

    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapTasksUi::enabled(), 404);

        if ($request->isMethod('GET') && ! $request->expectsJson() && $request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}

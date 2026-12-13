<?php

namespace App\Http\Middleware;

use App\Support\SapTasksUi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Con `ui.sap_tasks_default` encendido, el listado y la ficha clásicos de Tareas llevan a la vista nueva.
 * Con ?clasica=1 se queda en la clásica el resto de la sesión. Las llamadas JSON no pasan por aquí.
 */
class PreferSapTasks
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapTasksUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapTasksUi::SESSION_KEY) || ! SapTasksUi::defaultOn() || ! SapTasksUi::enabled()) {
            return $next($request);
        }

        $task = $request->route('task');
        $taskId = is_object($task) ? $task->getKey() : $task;

        $target = match ($request->route()?->getName()) {
            'admin.tasks.index' => ['admin.tasks-v2.index', []],
            'admin.tasks.show'  => ['admin.tasks-v2.show', ['task' => $taskId]],
            default => null,
        };

        if (! $target || ! Route::has($target[0])) {
            return $next($request);
        }

        return redirect()->route($target[0], $target[1]);
    }
}

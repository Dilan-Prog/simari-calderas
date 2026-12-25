<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un usuario interno suspendido (users.status = 'suspended') pierde la sesión web
 * en su siguiente petición, también si entró con «Recordarme». Solo corta
 * `suspended`: `inactive` sí entra al panel, mismo criterio que la app móvil
 * (ver EnsureMobileUser y User::booted()).
 */
class EnsureUserNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('web')->user()?->isSuspended()) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = 'Tu cuenta está suspendida. Contacta al administrador.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}

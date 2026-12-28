<?php

namespace App\Http\Controllers\Frontend\Shop\Auth;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\User;
use App\Services\CartRecoveryService;
use App\Services\Portal\PortalMemberAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create(Request $request)
    {
        // Permite volver exactamente a donde estaba el visitante (ej. a
        // mitad del checkout) tras loguearse -- ver banner "¿Ya tienes
        // cuenta?" en checkout/index.blade.php. Solo se acepta una ruta
        // relativa propia del sitio, nunca una URL externa arbitraria.
        if ($request->filled('redirect') && Str::startsWith($request->query('redirect'), url('/'))) {
            $request->session()->put('url.intended', $request->query('redirect'));
        }

        return view('frontend.shop.account.auth', ['mode' => 'login']);
    }

    public function store(Request $request)
    {
        $request->validate([
            'email'        => ['required', 'email'],
            'password'     => ['required', 'string'],
            'visitor_uuid' => ['nullable', 'uuid'],
        ]);

        // El admin guarda emails en minúsculas (ClientManageController).
        $email = strtolower($request->input('email'));
        $throttleKey = Str::transliterate($email . '|shop|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ]);
        }

        $credentials = ['email' => $email, 'password' => $request->input('password')];

        if (! Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            // ¿Es un usuario del equipo de un cliente (roles del portal)? Entra directo al portal.
            if (app(PortalMemberAuth::class)->attempt($email, $request->input('password'))) {
                RateLimiter::clear($throttleKey);
                $request->session()->regenerate();

                return redirect()->route('customer.dashboard');
            }

            // ¿Es alguien del equipo Equiterm (usuario del panel, cualquier rol)? Entra por esta misma
            // pantalla y va directo al panel: ya no hay enlace aparte en el footer ni en la página.
            // Un usuario suspendido no entra; se avisa solo si la contraseña era correcta.
            $suspended = false;
            $notSuspended = function (User $user) use (&$suspended) {
                return ! ($suspended = $user->isSuspended());
            };

            if (Auth::guard('web')->attemptWhen($credentials, $notSuspended, $request->boolean('remember'))) {
                RateLimiter::clear($throttleKey);
                $request->session()->regenerate();

                return redirect()->route('admin.dashboard');
            }

            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => $suspended
                    ? 'Tu cuenta está suspendida. Contacta al administrador.'
                    : trans('auth.failed'),
            ]);
        }

        $customer = Auth::guard('customer')->user();
        PortalMemberAuth::forget(); // entró el titular: sin marca de usuario del equipo

        // Atribución publicitaria: nunca sobreescribe un visitor_uuid ya
        // guardado, y nunca debe romper el flujo real de inicio de sesión.
        if ($request->filled('visitor_uuid') && $customer->visitor_uuid === null) {
            try {
                $customer->update(['visitor_uuid' => $request->input('visitor_uuid')]);
            } catch (\Throwable $e) {
                // silencioso a propósito
            }
        }

        if ($customer->status !== 'active') {
            Auth::guard('customer')->logout();

            throw ValidationException::withMessages([
                'email' => 'Tu cuenta está desactivada. Contáctanos para reactivarla.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        // IMPORTANTE: regenerate() rota session()->getId() -- el merge de
        // carrito abandonado debe resolver "el carrito actual" DESPUÉS de
        // esto (con el id de sesión nuevo), nunca antes, o el carrito que
        // acabamos de fusionar quedaría ligado a un session_id que el
        // navegador ya no trae en su cookie.
        $request->session()->regenerate();

        $currentCart = Cart::firstOrCreate(
            ['session_id' => session()->getId()],
            ['customer_id' => $customer->id]
        );
        $recovered = app(CartRecoveryService::class)->recoverForCustomer($customer, $currentCart);

        if ($recovered) {
            session()->flash('success', '¡Recuperamos los productos que habías dejado en tu carrito!');
        }

        // Clientes con portal activado por el admin van directo al portal de
        // servicios; el resto, a su cuenta de la tienda.
        // Excepción: si inició sesión a mitad de una compra (venía del
        // checkout), se le regresa ahí en vez de mandarlo al portal.
        if ($customer->portal_access) {
            $intended = (string) session('url.intended', '');

            if (str_contains($intended, '/finalizar-pedido')) {
                return redirect()->intended(route('shop.account'));
            }

            return redirect()->route('customer.dashboard');
        }

        return redirect()->intended(route('shop.account'));
    }

    public function destroy(Request $request)
    {
        Auth::guard('customer')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}

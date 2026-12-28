<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\Portal\PortalMemberAuth;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');
        $remember = $this->boolean('remember');

        // Un usuario suspendido no entra; se avisa al final y solo si la contraseña era correcta.
        $suspended = false;
        $notSuspended = function (User $user) use (&$suspended) {
            return ! ($suspended = $user->isSuspended());
        };

        if (Auth::guard('web')->attemptWhen($credentials, $notSuspended, $remember)) {
            RateLimiter::clear($this->throttleKey());

            return;
        }

        if (Auth::guard('customer')->attempt($credentials, $remember)) {
            // Un cliente solo entra si su cuenta está activa (mismo criterio
            // que el login de la tienda).
            if (Auth::guard('customer')->user()->status !== 'active') {
                Auth::guard('customer')->logout();

                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    'email' => 'Tu cuenta está desactivada. Contáctanos.',
                ]);
            }

            PortalMemberAuth::forget(); // entró el titular: sin marca de usuario del equipo
            RateLimiter::clear($this->throttleKey());

            return;
        }

        // Usuario del equipo de un cliente (roles del portal): entra como su titular con la marca de sesión.
        if (app(PortalMemberAuth::class)->attempt((string) $this->input('email'), (string) $this->input('password'))) {
            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => $suspended
                ? 'Tu cuenta está suspendida. Contacta al administrador.'
                : trans('auth.failed'),
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}

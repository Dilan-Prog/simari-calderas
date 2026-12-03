<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Los módulos del grupo Sistema reutilizan TAL CUAL los métodos de los
 * controladores del panel (validación, reglas, bitácora, respaldos), en vez de
 * copiar su lógica: se arma una petición interna con los datos del formulario y
 * el usuario de la app, se llama al método y se lee la respuesta (JSON o el
 * mensaje flash de la redirección).
 *
 * Además guarda el resultado de las acciones para la respuesta del motor:
 * `warnings()` (textos; ModuleWriter los pone en `warnings`) y `result()`
 * (datos estructurados, p. ej. las filas de la consola SQL; el motor debe
 * ponerlo en `result`). Ver docs/api-movil-modulos/sistema.md.
 */
trait CallsPanelController
{
    /** @var string[] */
    protected array $warnings = [];

    protected ?array $result = null;

    /** Avisos para `warnings` de la respuesta de escritura. */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** Resultado estructurado de la última acción (o null). */
    public function result(): ?array
    {
        return $this->result;
    }

    /** Petición interna para un método del panel, autenticada como el usuario de la app. */
    protected function panelRequest(WriteContext $ctx, array $input, string $method = 'POST'): Request
    {
        $current = app()->bound('request') ? request() : null;

        $request = Request::create('/', $method, $input, [], [], [
            'REMOTE_ADDR'     => $current?->ip() ?? '127.0.0.1',
            'HTTP_USER_AGENT' => $current?->userAgent() ?? 'equiterm-app',
            'HTTP_ACCEPT'     => 'application/json',
        ]);
        $request->setUserResolver(fn () => $ctx->user);
        $request->setLaravelSession(app('session.store'));

        // Los controladores del panel también usan auth()->id()/auth()->user().
        if (auth()->id() !== $ctx->user->getKey()) {
            auth()->setUser($ctx->user);
        }

        return $request;
    }

    /** Cuerpo JSON de una respuesta del panel. */
    protected function json(Response $response): array
    {
        return $response instanceof JsonResponse ? (array) $response->getData(true) : [];
    }

    /** Lee (y consume) un mensaje flash de una redirección del panel. */
    protected function flash(Response $response, string $key): ?string
    {
        if (! $response instanceof RedirectResponse || ! $response->getSession()) {
            return null;
        }
        $session = $response->getSession();
        $value = $session->get($key);
        $session->forget($key);

        return $value === null ? null : (string) $value;
    }

    /** Agrega a warnings el mensaje `success` de la redirección del panel, si lo hay. */
    protected function collectSuccess(Response $response): void
    {
        if ($msg = $this->flash($response, 'success')) {
            $this->warnings[] = $msg;
        }
    }
}

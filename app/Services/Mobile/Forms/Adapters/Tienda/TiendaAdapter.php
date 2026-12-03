<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base de los adaptadores del grupo «Tienda y sitio web» (todo solo con internet).
 *
 * Regla del grupo: la app NO reimplementa la lógica del panel. Cada escritura arma
 * un Request con los mismos campos que manda el formulario del panel y llama al
 * método del controlador del panel (mismas validaciones, slugs, redirecciones 301,
 * caché del catálogo, bitácora). Como esos controladores sobrescriben TODO lo que
 * no llega en el request (p. ej. `faqs`, `og_image`, `cost`), cada adaptador arma
 * primero el request con los valores actuales del registro y encima pone lo que
 * mandó la app (`panelInput()`), para no borrar nada que la app no edita.
 */
abstract class TiendaAdapter extends BaseAdapter
{
    /** Avisos para el usuario (la respuesta del motor los devuelve en `warnings`). */
    protected array $warnings = [];

    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    /**
     * Llama a un método del controlador del panel con un Request sintético.
     * Devuelve el cuerpo JSON (si lo hay). Un 4xx del panel se traduce a
     * ValidationException (si trae `errors`) o DomainException (con su `message`).
     *
     * @param  array<string, mixed>  $args  parámetros con nombre del método (modelos enlazados, ids…)
     * @param  array<string, UploadedFile|UploadedFile[]>  $files
     */
    protected function callPanel(string $controller, string $method, array $input, WriteContext $ctx, array $args = [], array $files = []): array
    {
        $this->actAs($ctx);

        $request = Request::create('/movil/panel', 'POST', $input, [], $files, ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $ctx->user);

        $response = app()->call([app($controller), $method], ['request' => $request] + $args);

        return $this->readPanelResponse($response);
    }

    protected function readPanelResponse(mixed $response): array
    {
        if (! $response instanceof Response) {
            return is_array($response) ? $response : [];
        }

        $body = $response instanceof JsonResponse ? (array) $response->getData(true) : [];
        $status = $response->getStatusCode();

        if ($status >= 400) {
            if (! empty($body['errors']) && is_array($body['errors'])) {
                throw ValidationException::withMessages($body['errors']);
            }
            throw new DomainException((string) ($body['message'] ?? 'El panel rechazó la operación.'));
        }

        // Redirecciones del panel con flash de error (p. ej. back()->with('error')).
        if ($response->isRedirection() && session()->has('error')) {
            throw new DomainException((string) session()->pull('error'));
        }

        if (! empty($body['warning'])) {
            $this->warnings[] = (string) $body['warning'];
        }

        return $body;
    }

    /** Los controladores del panel usan auth()->id()/auth()->user(). */
    protected function actAs(WriteContext $ctx): void
    {
        if (auth()->id() !== $ctx->user->getKey()) {
            auth()->setUser($ctx->user);
        }
    }

    /**
     * Datos del panel = valores actuales del registro + lo que mandó la app.
     * Solo se toman de la app las claves presentes en `$data` (campos no enviados
     * conservan su valor).
     */
    protected function merge(array $current, array $data, array $keys): array
    {
        foreach ($keys as $appKey => $panelKey) {
            if (is_int($appKey)) {
                $appKey = $panelKey;
            }
            if (array_key_exists($appKey, $data)) {
                $current[$panelKey] = $data[$appKey];
            }
        }

        return $current;
    }

    /** Valor crudo de la columna (sin accessors que la convierten en URL). */
    protected function raw(Model $record, string $attribute): mixed
    {
        return $record->getRawOriginal($attribute);
    }

    /** `faqs` del modelo ([{question, answer}]) → `faq_items` del formulario del panel. */
    protected function faqItems(mixed $faqs): array
    {
        return collect(is_array($faqs) ? $faqs : [])
            ->map(fn ($f) => ['question' => (string) ($f['question'] ?? ''), 'answer' => (string) ($f['answer'] ?? '')])
            ->values()->all();
    }

    /** Booleans para el Request del panel (el panel usa $request->boolean()). */
    protected function bool(mixed $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
    }

    /**
     * Ejecuta un borrado y traduce el error de llave foránea de MySQL (1451) a un
     * mensaje claro en vez de un 500.
     */
    protected function guardForeignKeys(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1451) {
                throw new DomainException($message);
            }
            throw $e;
        }
    }

    /** Fotos del registro para precargar la edición: [{id, url, alt}]. */
    protected function photoList(iterable $images, string $altKey = 'alt_text'): array
    {
        $out = [];
        foreach ($images as $img) {
            $out[] = ['id' => $img->id, 'url' => $img->url, 'alt' => $img->{$altKey}];
        }

        return $out;
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\MobileIdempotencyKey;
use App\Support\Mobile\RetryOnDuplicate;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Idempotencia de las escrituras de la app móvil (`mobile.idempotent`,
 * docs/api-movil-escrituras.md § 4):
 *
 *  - Cabecera Idempotency-Key obligatoria (1–100 caracteres [A-Za-z0-9._:-]) → si no, 400.
 *  - La clave se reserva con un INSERT sobre la llave única: de dos peticiones
 *    simultáneas solo una procesa; la otra recibe 409 {message, retry_after: 2}.
 *  - Ya completada, mismo usuario, misma ruta y cuerpo → la respuesta guardada
 *    con `Idempotent-Replayed: true`.
 *  - Otro usuario, otra ruta u otro cuerpo → 422.
 *  - Se guardan las respuestas 2xx y las 4xx definitivas (400, 403, 404, 409, 422);
 *    cualquier otra (5xx, 408, 429…) libera la clave para reintentar.
 */
class MobileIdempotency
{
    public const HEADER = 'Idempotency-Key';

    public const STORED_ERRORS = [400, 403, 404, 409, 422];

    /** Una reserva sin terminar más vieja que esto se considera abandonada (proceso caído). */
    public const STALE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header(self::HEADER, '');
        if (! preg_match('/^[A-Za-z0-9._:\-]{1,100}$/', $key)) {
            return response()->json([
                'message' => $key === ''
                    ? 'Falta la cabecera Idempotency-Key.'
                    : 'La cabecera Idempotency-Key no es válida (1 a 100 caracteres: letras, números, . _ : -).',
            ], 400);
        }

        $userId = $request->user()?->getKey();
        $method = $request->method();
        $path = mb_substr($request->path(), 0, 255);
        $hash = $this->requestHash($request);

        $row = $this->reserve($key, $userId, $method, $path, $hash);
        if ($row instanceof Response) {
            return $row;
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $row->delete();
            throw $e;
        }

        $status = $response->getStatusCode();
        if (($status >= 200 && $status < 300) || in_array($status, self::STORED_ERRORS, true)) {
            $row->forceFill([
                'status_code'   => $status,
                'response_body' => (string) $response->getContent(),
                'completed_at'  => now(),
            ])->save();
        } else {
            $row->delete();
        }

        return $response;
    }

    /** Reserva la clave o devuelve la respuesta que corresponde a una clave ya usada. */
    private function reserve(string $key, mixed $userId, string $method, string $path, string $hash): MobileIdempotencyKey|Response
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $id = MobileIdempotencyKey::query()->insertGetId([
                    'key'          => $key,
                    'user_id'      => $userId,
                    'method'       => $method,
                    'path'         => $path,
                    'request_hash' => $hash,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);

                return MobileIdempotencyKey::query()->findOrFail($id);
            } catch (QueryException $e) {
                if (! RetryOnDuplicate::isDuplicate($e)) {
                    throw $e;
                }
            }

            $existing = MobileIdempotencyKey::query()->where('key', $key)->first();
            if (! $existing) {
                continue; // se liberó entre el INSERT y la lectura: reintentar
            }

            if ((string) $existing->user_id !== (string) $userId) {
                return response()->json(['message' => 'Idempotency-Key reutilizada: pertenece a otra sesión.'], 422);
            }
            if ($existing->method !== $method || $existing->path !== $path || $existing->request_hash !== $hash) {
                return response()->json(['message' => 'Idempotency-Key reutilizada con otra petición.'], 422);
            }
            if ($existing->completed_at !== null) {
                return response($existing->response_body ?? '', (int) $existing->status_code)
                    ->header('Content-Type', 'application/json')
                    ->header('Idempotent-Replayed', 'true');
            }

            // En proceso. Si la reserva quedó abandonada (proceso caído), se toma.
            if ($existing->updated_at && $existing->updated_at->lt(now()->subSeconds(self::STALE_SECONDS))) {
                $taken = MobileIdempotencyKey::query()
                    ->whereKey($existing->getKey())
                    ->whereNull('completed_at')
                    ->where('updated_at', $existing->getRawOriginal('updated_at'))
                    ->update(['updated_at' => now()]);
                if ($taken === 1) {
                    return $existing->fresh();
                }
            }

            return response()->json([
                'message'     => 'Esta operación todavía se está procesando. Intenta de nuevo en unos segundos.',
                'retry_after' => 2,
            ], 409)->header('Retry-After', '2');
        }

        return response()->json(['message' => 'Esta operación todavía se está procesando.', 'retry_after' => 2], 409);
    }

    /** Hash del cuerpo (JSON o multipart + contenido de los archivos) y la consulta. */
    private function requestHash(Request $request): string
    {
        $input = $request->input();
        $this->ksortRecursive($input);

        $files = [];
        $walk = function ($value, string $path) use (&$walk, &$files) {
            if ($value instanceof UploadedFile) {
                $files[$path] = $value->getSize() . ':' . (is_file($value->getRealPath() ?: '') ? hash_file('sha256', $value->getRealPath()) : '');
            } elseif (is_array($value)) {
                foreach ($value as $k => $v) {
                    $walk($v, $path === '' ? (string) $k : "$path.$k");
                }
            }
        };
        $walk($request->allFiles(), '');
        ksort($files);

        return hash('sha256', json_encode([$input, $files], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function ksortRecursive(array &$a): void
    {
        ksort($a);
        foreach ($a as &$v) {
            if (is_array($v)) {
                $this->ksortRecursive($v);
            }
        }
    }
}

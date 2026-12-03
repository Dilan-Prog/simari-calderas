<?php

namespace App\Services\Mobile\Forms;

use App\Models\SystemLog;
use App\Models\User;
use App\Services\Mobile\ModuleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ejecuta una escritura de la app sobre un módulo (docs/api-movil-escrituras.md):
 * arma el WriteContext, rechaza valores `local:`, revisa la versión, llama al
 * adaptador dentro de una transacción, deja la bitácora `mobile_write` y arma la
 * respuesta {id, title, version, row, detail}.
 */
class ModuleWriter
{
    /** Columnas que se prueban como título cuando el módulo no tiene vista de lectura. */
    private const TITLE_COLUMNS = ['folio', 'number', 'code', 'name', 'title', 'company_name', 'subject', 'description'];

    public function __construct(
        private readonly FormRegistry $registry,
        private readonly ModuleCatalog $catalog,
    ) {
    }

    // ── Contexto ────────────────────────────────────────────────────────────

    /**
     * Cuerpo de la petición: JSON `{data, occurred_at?, client_id?, base_version?}`
     * o multipart con `payload` (ese mismo JSON en texto) + `files[campo]` / `files[campo][]`.
     *
     * @return array{data: array, occurred_at: mixed, client_id: mixed, base_version: mixed, files: array}
     */
    public function parse(Request $request): array
    {
        $files = [];
        if ($request->has('payload') && is_string($request->input('payload'))) {
            $body = json_decode((string) $request->input('payload'), true);
            if (! is_array($body)) {
                throw ValidationException::withMessages(['payload' => 'El campo payload debe ser un JSON válido.']);
            }
            $files = (array) ($request->allFiles()['files'] ?? []);
        } else {
            $body = $request->input();
        }

        $data = $body['data'] ?? [];
        if (! is_array($data)) {
            throw ValidationException::withMessages(['data' => 'El campo data debe ser un objeto.']);
        }
        $baseVersion = $body['base_version'] ?? $request->query('base_version');
        if ($baseVersion !== null && $baseVersion !== '') {
            if (! is_string($baseVersion) || strtotime($baseVersion) === false) {
                throw ValidationException::withMessages(['base_version' => 'La versión base no es una fecha válida.']);
            }
        } else {
            $baseVersion = null;
        }
        $clientId = $body['client_id'] ?? null;
        if ($clientId !== null && (! is_string($clientId) || strlen($clientId) > 100)) {
            throw ValidationException::withMessages(['client_id' => 'El client_id no es válido.']);
        }

        $this->rejectLocalReferences($data);

        return [
            'data'         => $data,
            'occurred_at'  => $body['occurred_at'] ?? null,
            'client_id'    => $clientId,
            'base_version' => $baseVersion,
            'files'        => $files,
        ];
    }

    /** § 6: el servidor nunca debe recibir `local:<client_id>`. */
    public function rejectLocalReferences(array $data, string $prefix = ''): void
    {
        $paths = $this->localPaths($data, $prefix);
        if ($paths) {
            throw ValidationException::withMessages(array_fill_keys(
                $paths,
                'Hace referencia a un registro que todavía no se sincroniza (local:). Envía primero el registro del que depende.'
            ));
        }
    }

    private function localPaths(array $data, string $prefix): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $path = $prefix === '' ? (string) $k : "$prefix.$k";
            if (is_array($v)) {
                $out = array_merge($out, $this->localPaths($v, $path));
            } elseif (is_string($v) && str_starts_with($v, 'local:')) {
                $out[] = $path;
            }
        }

        return $out;
    }

    /** § 5: se acepta si no está a más de 5 min en el futuro ni más de 30 días en el pasado. */
    public static function occurredAt(mixed $raw): Carbon
    {
        $now = Carbon::now();
        if (! is_string($raw) || trim($raw) === '') {
            return $now;
        }
        try {
            $at = Carbon::parse($raw)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return $now;
        }
        if ($at->gt($now->copy()->addMinutes(5)) || $at->lt($now->copy()->subDays(30))) {
            return $now;
        }

        return $at;
    }

    public function context(Request $request, User $user, array $parsed): WriteContext
    {
        return new WriteContext(
            user: $user,
            occurredAt: self::occurredAt($parsed['occurred_at']),
            idempotencyKey: $request->header('Idempotency-Key'),
            clientId: $parsed['client_id'],
            baseVersion: $parsed['base_version'],
            files: $parsed['files'],
            isReplayFromQueue: in_array((string) $request->header('X-Queued'), ['1', 'true'], true),
        );
    }

    // ── Ejecución ───────────────────────────────────────────────────────────

    /**
     * Ejecuta la operación y devuelve [status, body]. Las excepciones del
     * adaptador se dejan subir: el controlador las convierte (422/409/404/403).
     *
     * @param  'create'|'update'|'delete'|'action'  $op
     */
    public function run(string $key, array $def, string $op, ?int $id, WriteContext $ctx, array $data, ?string $action = null): array
    {
        $adapter = $this->registry->adapter($key, $def);

        return DB::transaction(function () use ($key, $def, $op, $id, $ctx, $data, $action, $adapter) {
            $record = null;
            if ($op !== 'create') {
                // § 2: las operaciones `full` buscan sin los filtros de lectura (reenvío idempotente).
                $unfiltered = $this->registry->findsUnfiltered($def, $op, $action);
                $record = $this->registry->findRecord($key, $def, (int) $id, true, $unfiltered);
                $this->checkVersion($key, $def, $op, $action, $adapter, $record, $ctx);
            }

            // § 1: los valores de catálogos dependientes deben cumplir su filtro (422).
            if ($op !== 'delete') {
                $fields = $op === 'action'
                    ? (array) ($this->registry->action($def, (string) $action)['fields'] ?? [])
                    : (array) ($def['fields'] ?? []);
                FieldDependencies::validate($fields, $data, $record, $ctx->user, $key, $op === 'update');
            }

            try {
                switch ($op) {
                    case 'create':
                        $record = $adapter->create($data, $ctx);
                        break;
                    case 'update':
                        $record = $adapter->update($record, $data, $ctx);
                        break;
                    case 'delete':
                        $deletedId = $record->getKey();
                        $adapter->delete($record, $ctx);
                        $this->log($key, 'delete', null, $deletedId, $ctx);

                        return [200, ['data' => ['id' => $deletedId, 'deleted' => true], 'warnings' => $this->warnings($adapter)] + $this->result($adapter)];
                    case 'action':
                        $record = $adapter->action((string) $action, $record, $data, $ctx);
                        break;
                }
            } catch (ConflictException $e) {
                if ($record && $e->serverVersion === null && ! $e->serverValues) {
                    $fresh = $record->exists ? ($record->fresh() ?? $record) : $record;
                    $e->serverVersion = $this->registry->version($fresh);
                    $e->serverValues = $adapter->values($fresh);
                }
                throw $e;
            }

            $this->log($key, $op, $action, $record->getKey(), $ctx);

            return [$op === 'create' ? 201 : 200, ['data' => $this->present($key, $def, $record), 'warnings' => $this->warnings($adapter)] + $this->result($adapter)];
        });
    }

    /**
     * Control de versión (§ 2): si la operación es `validate` (o el adaptador pide
     * `alwaysCheckVersion`) y la app mandó `base_version` distinta de `updated_at`,
     * 409 con los valores del servidor. Sin `base_version` no se compara.
     * `check_version: false` en la operación/acción lo apaga (el adaptador revalida).
     */
    private function checkVersion(string $key, array $def, string $op, ?string $action, ModuleFormAdapter $adapter, Model $record, WriteContext $ctx): void
    {
        if (! $this->registry->checksVersion($def, $op, $action, $adapter)) {
            return;
        }
        if ($this->registry->versionMatches($ctx->baseVersion, $record)) {
            return;
        }

        throw new ConflictException(
            'El registro cambió en el servidor desde que lo abriste. Revisa los datos actuales antes de volver a intentarlo.',
            $this->registry->version($record),
            $adapter->values($record),
        );
    }

    private function warnings(ModuleFormAdapter $adapter): array
    {
        return method_exists($adapter, 'warnings') ? array_values((array) $adapter->warnings()) : [];
    }

    /**
     * Resultado de la operación para la app (p. ej. filas de la consola SQL de
     * DevOps): `result` en la respuesta cuando el adaptador tiene `result()` y
     * devuelve algo distinto de null.
     */
    private function result(ModuleFormAdapter $adapter): array
    {
        if (! method_exists($adapter, 'result')) {
            return [];
        }
        $result = $adapter->result();

        return $result === null ? [] : ['result' => $result];
    }

    // ── Respuesta ───────────────────────────────────────────────────────────

    /** {id, title, version, row, detail} con el formato de ModuleCatalog (o mínimo). */
    public function present(string $key, array $def, Model $record): array
    {
        $read = $this->registry->readDefinition($key, $def);
        if ($read) {
            $fresh = $this->catalog->query($read)->whereKey($record->getKey())->first()
                ?? ($record->exists ? ($record->fresh($read['with'] ?? []) ?? $record) : $record);
            $row = $this->catalog->summary($read, $fresh);
            $detail = $this->catalog->detail($read, $fresh);
        } else {
            $fresh = $record->exists ? ($record->fresh() ?? $record) : $record;
            $row = $this->minimalRow($def, $fresh);
            $detail = $row + ['fields' => [], 'children' => []];
        }

        return [
            'id'      => $fresh->getKey(),
            'title'   => $row['title'],
            'version' => $this->registry->version($fresh),
            'row'     => $row,
            'detail'  => $detail,
        ];
    }

    public function minimalRow(array $def, Model $record): array
    {
        $title = null;
        foreach ((array) ($def['title'] ?? self::TITLE_COLUMNS) as $path) {
            $v = data_get($record, $path);
            if (is_scalar($v) && trim((string) $v) !== '') {
                $title = trim((string) $v);
                break;
            }
        }

        return [
            'id'           => $record->getKey(),
            'title'        => $title ?? ('#' . $record->getKey()),
            'subtitle'     => null,
            'status'       => null,
            'status_label' => null,
            'amount'       => null,
            'date'         => null,
        ];
    }

    // ── Bitácora ────────────────────────────────────────────────────────────

    /** § 7: entrada `mobile_write` en system_logs (sin el cuerpo de la petición). */
    private function log(string $key, string $op, ?string $action, mixed $id, WriteContext $ctx): void
    {
        try {
            $inConsole = app()->runningInConsole() && ! app()->runningUnitTests();
            SystemLog::create([
                'entity_type'          => 'mobile_write',
                'entity_id'            => is_numeric($id) ? (int) $id : 0,
                'action'               => mb_substr($op === 'action' ? "action:$action" : $op, 0, 50),
                'description'          => "App móvil: {$key} ({$op}" . ($action ? " {$action}" : '') . ')',
                'new_value'            => [
                    'module'          => $key,
                    'operation'       => $op,
                    'action'          => $action,
                    'id'              => $id,
                    'occurred_at'     => $ctx->occurredAt->toIso8601String(),
                    'idempotency_key' => $ctx->idempotencyKey,
                    'client_id'       => $ctx->clientId,
                    'queued'          => $ctx->isReplayFromQueue,
                ],
                'performed_by_user_id' => $ctx->user->getKey(),
                'performed_at'         => now(),
                'ip_address'           => $inConsole ? null : request()?->ip(),
                'user_agent'           => $inConsole ? null : (string) request()?->userAgent(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

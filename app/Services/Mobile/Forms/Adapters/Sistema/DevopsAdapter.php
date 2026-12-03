<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\DevOpsController;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Consola SQL (solo administradores), registro único 1 (Records\DevopsConsole).
 *
 * La acción `execute_sql` llama EXACTAMENTE a DevOpsController::execute: guard
 * de administrador, una sola sentencia, clasificación lectura/escritura (todo lo
 * que no sea SELECT/SHOW/DESCRIBE/DESC/EXPLAIN es escritura), escritura solo con
 * `confirmed = true` y tras un respaldo completo (DatabaseBackupService), tope de
 * 500 filas y bitácora en system_logs de cada intento.
 *
 * El resultado va en `result` (ver result() y docs/api-movil-modulos/sistema.md):
 *  - lectura:   {ok:true, type:'read', columns:[…], rows:[[…]], row_count, truncated}
 *  - escritura: {ok:true, type:'write', message, affected, backup_file}
 *  - rechazo:   {ok:false, message, requires_confirmation} (varias sentencias,
 *               escritura sin confirmar, respaldo fallido o error de la base).
 * Los rechazos responden 200 con ok:false y NO lanzan excepción: el motor corre
 * la acción en una transacción y una excepción desharía la entrada de bitácora
 * que el panel escribe en system_logs por cada intento.
 */
class DevopsAdapter extends BaseAdapter
{
    use CallsPanelController;

    public function values(Model $record): array
    {
        return [];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('La consola SQL no tiene altas.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('La consola SQL no se edita: usa «Ejecutar SQL».');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('La consola SQL no se elimina.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'execute_sql') {
            return parent::action($action, $record, $data, $ctx);
        }

        $input = ['sql' => $data['sql'] ?? null];
        if (array_key_exists('confirmed', $data)) {
            $input['confirmed'] = $data['confirmed'];
        }

        // Sin transacción propia: la escritura confirmada debe quedar aplicada tal
        // cual la ejecuta el panel (y su bitácora también en los rechazos).
        $response = app(DevOpsController::class)->execute($this->panelRequest($ctx, $input));
        $body = $this->json($response);

        if (empty($body['ok'])) {
            $this->result = [
                'ok'                    => false,
                'message'               => (string) ($body['message'] ?? 'Error al ejecutar la sentencia SQL.'),
                'requires_confirmation' => ! empty($body['requires_confirmation']),
            ];
            $this->warnings[] = $this->result['message'];

            return $record;
        }

        if (($body['type'] ?? null) === 'read') {
            $rows = (array) ($body['rows'] ?? []);
            $this->result = [
                'ok'        => true,
                'type'      => 'read',
                'columns'   => (array) ($body['columns'] ?? []),
                'rows'      => $rows,
                'row_count' => count($rows),
                'truncated' => (bool) ($body['truncated'] ?? false),
            ];
            $this->warnings[] = count($rows) . ' fila(s)' . ($this->result['truncated'] ? ' (se muestran las primeras 500)' : '') . '.';
        } else {
            $this->result = [
                'ok'          => true,
                'type'        => 'write',
                'message'     => (string) ($body['message'] ?? 'Sentencia ejecutada correctamente.'),
                'affected'    => (int) ($body['affected'] ?? 0),
                'backup_file' => $body['backup_file'] ?? null,
            ];
            $this->warnings[] = $this->result['message'] . " Filas afectadas: {$this->result['affected']}. Respaldo: {$this->result['backup_file']}.";
        }

        return $record;
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'execute_sql';
    }
}

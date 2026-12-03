<?php

namespace App\Services\Mobile\Forms;

use Illuminate\Database\Eloquent\Model;

/**
 * Adaptador de escritura de un módulo para la app móvil.
 * Contrato: docs/api-movil-escrituras.md § 2.
 *
 * Las reglas de negocio son las del panel: el adaptador llama a los servicios
 * existentes, no duplica lógica. Errores:
 *  - ValidationException → 422 {message, errors}
 *  - \DomainException     → 422 {message}
 *  - ConflictException    → 409 {message, conflict:{server_version, server_values}}
 */
interface ModuleFormAdapter
{
    /** Definición del módulo en config/mobile_forms (la inyecta el motor). */
    public function setDefinition(string $key, array $definition): static;

    /** Valores actuales del registro para precargar la edición (sin datos sensibles). */
    public function values(Model $record): array;

    public function create(array $data, WriteContext $ctx): Model;

    public function update(Model $record, array $data, WriteContext $ctx): Model;

    public function delete(Model $record, WriteContext $ctx): void;

    /** Acción declarada en `actions` (p. ej. ship, receive, cancel). */
    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model;

    /**
     * Si la acción está habilitada para el registro (además de `visible_when`).
     * La app lo usa para pintar los botones en `GET /modulos/{m}/{id}/valores`.
     */
    public function actionEnabled(string $action, Model $record): bool;
}

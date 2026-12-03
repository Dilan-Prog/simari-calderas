<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Models\GoogleConversionUpload;
use App\Services\GoogleConversionService;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Conversiones a Google: solo la acción «Reintentar» de una subida, igual que
 * Crm\GoogleConversionUploadController::retry() (solo pendientes o fallidas;
 * reinicia intentos y vuelve a encolar el envío a Google Ads).
 */
class GoogleConversionAdapter extends TiendaAdapter
{
    public function values(Model $record): array
    {
        return ['status' => $record->getAttribute('status')];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las subidas de conversiones las genera el sistema.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las subidas de conversiones no se editan.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Las subidas de conversiones no se eliminan.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var GoogleConversionUpload $record */
        if ($action !== 'retry') {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }
        if (! $record->canRetry()) {
            throw new DomainException('Solo se pueden reintentar subidas pendientes o fallidas.');
        }

        return app(GoogleConversionService::class)->retry($record);
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var GoogleConversionUpload $record */
        return $action === 'retry' && $record->canRetry();
    }
}

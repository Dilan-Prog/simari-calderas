<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\GalleryController;
use App\Models\GalleryImage;
use App\Models\ServicePageImage;
use App\Services\ImageReferenceService;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\ImageReference;
use App\Support\UploadPath;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Galería de imágenes: subir fotos (GalleryController::store, mismas reglas:
 * jpg/png/gif/bmp/webp, 8 MB) y borrar.
 *
 * El borrado del panel no revisa si la imagen se usa en otro lado (riesgo
 * documentado en la bóveda, 10-Galeria-Duplicados). Desde la app solo se borra
 * si ImageReferenceService dice que ningún producto, marca, categoría,
 * colección, portada, slide o banner apunta al mismo archivo; además se revisa
 * la galería de las páginas de servicio, que ese servicio no rastrea.
 */
class GalleryAdapter extends TiendaAdapter
{
    public function values(Model $record): array
    {
        /** @var GalleryImage $record */
        return [
            'original_name' => $record->original_name,
            'url'           => $record->url,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $photos = $ctx->filesFor('files');
        if (! $photos) {
            throw new DomainException('Toma o elige al menos una foto.');
        }

        return DB::transaction(function () use ($photos, $ctx) {
            $before = (int) GalleryImage::max('id');
            $body = $this->callPanel(GalleryController::class, 'store', [], $ctx, [], ['files' => $photos]);
            if (! empty($body['failed'])) {
                $this->warnings[] = (string) ($body['message'] ?? 'Algunas imágenes no se pudieron procesar.');
            }

            return GalleryImage::where('id', '>', $before)->where('uploaded_by', $ctx->user->getKey())->latest('id')->firstOrFail();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las imágenes de la galería no se editan; sube una nueva.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var GalleryImage $record */
        $path = (string) $record->getRawOriginal('path');

        if ($this->isInUse($record, $path)) {
            throw new DomainException('No se puede eliminar: la imagen se usa en el catálogo o en el sitio. Quítala de ahí primero o bórrala desde el panel web.');
        }

        $this->callPanel(GalleryController::class, 'destroy', [], $ctx, ['id' => (string) $record->getKey()]);
    }

    private function isInUse(GalleryImage $image, string $path): bool
    {
        if ($path === '' || str_starts_with($path, 'http')) {
            return false; // URL externa: el panel no borra archivos remotos
        }

        $self = new ImageReference('gallery_image', (int) $image->id, 'path', $path, '', '');
        if (app(ImageReferenceService::class)->isReferencedElsewhere($path, $self)) {
            return true;
        }

        // Galería de páginas de servicio: guarda la ruta relativa o la URL pública.
        $url = UploadPath::url($path);

        return ServicePageImage::where('image_url', $path)
            ->when($url, fn ($q) => $q->orWhere('image_url', $url))
            ->exists();
    }
}

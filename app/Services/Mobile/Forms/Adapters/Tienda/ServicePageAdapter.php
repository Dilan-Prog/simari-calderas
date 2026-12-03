<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\MediaController;
use App\Http\Controllers\Backend\ServicePageController;
use App\Models\GalleryImage;
use App\Models\ServicePage;
use App\Models\ServicePageImage;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Páginas de servicio: «Información general» y galería (sin editor de bloques
 * ni reseñas). Usa ServicePageController::updateGeneral() (slug único por padre,
 * un solo hub, solo una categoría puede ser padre, sin ciclos), destroy(),
 * storeImage()/destroyImage() (la portada = primera foto). Las fotos de la
 * cámara se suben como en el selector de medios del panel
 * (MediaController::upload, que las registra en la Galería).
 *
 * El alta replica quickCreate() (borrador mínimo) y enseguida guarda la
 * información general, todo en una transacción.
 */
class ServicePageAdapter extends TiendaAdapter
{
    private const GENERAL = [
        'name', 'slug', 'page_type', 'parent_id', 'sort_order', 'short_description', 'price', 'currency',
        'seo_title', 'seo_description',
    ];

    private const RATINGS = [
        'rating_average_displayed', 'rating_total_rated', 'rating_recommend_percent',
        'rating_punctuality_average', 'rating_recurring_clients', 'rating_since_year',
    ];

    public function values(Model $record): array
    {
        /** @var ServicePage $record */
        $out = [];
        foreach (self::GENERAL as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        $out['price'] = $record->price !== null ? (float) $record->price : null;
        $out['show_price'] = (bool) $record->show_price;
        $out['is_active'] = (bool) $record->is_active;
        $out['faqs'] = $this->faqItems($record->faqs);
        $out['images'] = $this->photoList($record->images()->orderBy('sort_order')->get());

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->validateShape($data);

        return DB::transaction(function () use ($data, $ctx) {
            // Igual que ServicePageController::quickCreate(): borrador inactivo con slug libre.
            $slug = Str::slug((string) ($data['slug'] ?? '')) ?: Str::slug((string) ($data['name'] ?? '')) ?: 'nuevo-servicio';
            $draftSlug = $slug . '-' . Str::lower(Str::random(6));
            $page = ServicePage::create([
                'name'       => (string) ($data['name'] ?? 'Nuevo servicio'),
                'slug'       => $draftSlug,
                'currency'   => 'MXN',
                'sort_order' => 0,
                'is_active'  => false,
            ]);

            $input = $this->generalInput($data, ['slug' => $slug, 'page_type' => ServicePage::TYPE_SERVICE, 'show_price' => '1', 'is_active' => '0', 'currency' => 'MXN', 'is_canonical' => '1']);
            $this->callPanel(ServicePageController::class, 'updateGeneral', $input, $ctx, ['servicePage' => $page]);

            return $page->fresh();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var ServicePage $record */
        $this->validateShape($data);
        $input = $this->generalInput($data, $this->currentInput($record));

        return DB::transaction(function () use ($record, $input, $ctx) {
            $this->callPanel(ServicePageController::class, 'updateGeneral', $input, $ctx, ['servicePage' => $record]);

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var ServicePage $record */
        $children = $record->children()->count();
        $this->callPanel(ServicePageController::class, 'destroy', [], $ctx, ['servicePage' => $record]);
        if ($children > 0) {
            $this->warnings[] = "Sus {$children} subpágina(s) quedaron sin página padre; revísalas en el panel.";
        }
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var ServicePage $record */
        return match ($action) {
            'add_image' => $this->addImage($record, $data, $ctx),
            'remove_image' => $this->removeImage($record, $data, $ctx),
            default => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    private function addImage(ServicePage $page, array $data, WriteContext $ctx): Model
    {
        $photo = $ctx->file('photo');
        if (! $photo) {
            throw new DomainException('Toma o elige una foto.');
        }
        Validator::make($data, ['alt_text' => 'nullable|string|max:255'])->validate();

        return DB::transaction(function () use ($page, $photo, $data, $ctx) {
            $before = (int) GalleryImage::max('id');
            $this->callPanel(MediaController::class, 'upload', [], $ctx, [], ['file' => $photo]);
            $uploaded = GalleryImage::where('id', '>', $before)->where('uploaded_by', $ctx->user->getKey())->latest('id')->first();
            if (! $uploaded) {
                throw new DomainException('No se pudo procesar la imagen.');
            }

            $this->callPanel(ServicePageController::class, 'storeImage', [
                'image_url' => $uploaded->getRawOriginal('path'),
                'alt_text'  => $data['alt_text'] ?? null,
            ], $ctx, ['servicePage' => $page]);

            return $page->fresh();
        });
    }

    private function removeImage(ServicePage $page, array $data, WriteContext $ctx): Model
    {
        $image = ServicePageImage::where('id', (int) ($data['image_id'] ?? 0))->where('service_page_id', $page->id)->first();
        if (! $image) {
            throw new DomainException('Esa foto ya no existe en esta página.');
        }

        return DB::transaction(function () use ($page, $image, $ctx) {
            $this->callPanel(ServicePageController::class, 'destroyImage', [], $ctx, ['servicePage' => $page, 'image' => $image]);

            return $page->fresh();
        });
    }

    private function validateShape(array $data): void
    {
        Validator::make($data, [
            'faqs'       => 'nullable|array',
            'show_price' => 'nullable|boolean',
            'is_active'  => 'nullable|boolean',
        ])->validate();
    }

    private function currentInput(ServicePage $p): array
    {
        $input = [];
        foreach (self::GENERAL as $key) {
            $input[$key] = $p->getAttribute($key);
        }
        foreach (self::RATINGS as $key) {
            $input[$key] = $p->getAttribute($key);
        }
        $input['rating_distribution'] = $p->rating_distribution ?: null;
        $input['show_price'] = $this->bool($p->show_price);
        $input['is_active'] = $this->bool($p->is_active);
        $input['background_color'] = $p->background_color;
        $input['cover_image_alt'] = $p->cover_image_alt;
        $input['og_image_url'] = $p->og_image_url;
        $input['og_image_alt'] = $p->og_image_alt;
        $input['faq_items'] = $this->faqItems($p->faqs);
        if (filled($p->canonical_url)) {
            $input['is_canonical'] = '0';
            $input['canonical_url'] = $p->canonical_url;
        } else {
            $input['is_canonical'] = '1';
        }

        return array_filter($input, fn ($v) => $v !== null);
    }

    private function generalInput(array $data, array $input): array
    {
        $input = $this->merge($input, $data, self::GENERAL);
        foreach (['show_price', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $input[$flag] = $this->bool($data[$flag]);
            }
        }
        if (array_key_exists('faqs', $data)) {
            $input['faq_items'] = $this->faqItems((array) $data['faqs']);
        }
        // updateGeneral() lee price/short_description/currency sin `?? null`.
        foreach (['sort_order', 'short_description', 'price', 'currency', 'seo_title', 'seo_description', 'background_color'] as $key) {
            $input[$key] ??= null;
        }

        return $input;
    }
}

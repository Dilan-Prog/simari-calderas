<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\HomeSectionController;
use App\Models\HomeSection;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inicio — secciones: solo activar/desactivar y cambiar el orden. El contenido
 * de cada sección (config, banners, carruseles) se edita en el panel web.
 *
 * Activar/desactivar cambia únicamente `is_active` (el update() del panel
 * reconstruye `config` desde el formulario completo, así que no se usa aquí).
 * Subir/bajar arma el orden de las secciones de la misma página y zona y lo
 * guarda con HomeSectionController::reorder() (misma validación del panel).
 */
class HomeSectionAdapter extends TiendaAdapter
{
    public function values(Model $record): array
    {
        /** @var HomeSection $record */
        return [
            'is_active'  => (bool) $record->is_active,
            'sort_order' => (int) $record->sort_order,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las secciones se crean en el panel web.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('El contenido de las secciones se edita en el panel web.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Las secciones se eliminan en el panel web.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var HomeSection $record */
        return match ($action) {
            'activate' => $this->setActive($record, true),
            'deactivate' => $this->setActive($record, false),
            'move_up' => $this->move($record, -1, $ctx),
            'move_down' => $this->move($record, 1, $ctx),
            default => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var HomeSection $record */
        return match ($action) {
            'activate' => ! $record->is_active,
            'deactivate' => (bool) $record->is_active,
            'move_up' => $this->neighbor($record, -1) !== null,
            'move_down' => $this->neighbor($record, 1) !== null,
            default => false,
        };
    }

    private function setActive(HomeSection $section, bool $active): Model
    {
        if ((bool) $section->is_active !== $active) {
            $section->is_active = $active;
            $section->save(); // LogsActivity registra el cambio
        }

        return $section->fresh();
    }

    /** Secciones de la misma página y zona, en el orden que muestra el panel. */
    private function siblings(HomeSection $section)
    {
        return HomeSection::where('page', $section->page)
            ->where('zone', $section->zone)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    private function neighbor(HomeSection $section, int $step): ?int
    {
        $ids = $this->siblings($section);
        $pos = array_search((int) $section->id, $ids, true);

        return $pos === false ? null : ($ids[$pos + $step] ?? null);
    }

    private function move(HomeSection $section, int $step, WriteContext $ctx): Model
    {
        $ids = $this->siblings($section);
        $pos = array_search((int) $section->id, $ids, true);
        $target = $pos === false ? null : $pos + $step;
        if ($target === null || ! isset($ids[$target])) {
            throw new DomainException($step < 0 ? 'La sección ya es la primera.' : 'La sección ya es la última.');
        }
        [$ids[$pos], $ids[$target]] = [$ids[$target], $ids[$pos]];

        return DB::transaction(function () use ($section, $ids, $ctx) {
            $this->callPanel(HomeSectionController::class, 'reorder', ['order' => $ids], $ctx);

            return $section->fresh();
        });
    }
}

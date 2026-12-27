<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use App\Models\HomeSectionSlide;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Slides del slider v2 — Ficha (Crear / Ver / Editar / Copiar) y Eliminar. Guarda y borra con el controlador clásico. */
class SlideFichaController extends Controller
{
    private const LABELS = [
        'image_url' => 'la imagen', 'badge_text' => 'el badge', 'title' => 'el título', 'title_highlight' => 'el título resaltado', 'description' => 'la descripción',
        'link_url' => 'el enlace', 'sort_order' => 'el orden', 'is_active' => 'el estado',
    ];

    public function create(Request $request, HomeSection $section)
    {
        SlideListController::heroOnly($section);
        $slide = new HomeSectionSlide(['image_url' => '', 'title' => '', 'is_active' => true]);
        if ($request->filled('copy') && ($src = HomeSectionSlide::where('home_section_id', $section->id)->find($request->query('copy')))) {
            $slide = $src->replicate();
            $slide->title = mb_substr($src->title, 0, 247) . ' (copia)';
            $slide->is_active = false;
        }

        return $this->render($section, $slide, 'crear');
    }

    public function store(Request $request, HomeSection $section): JsonResponse
    {
        SlideListController::heroOnly($section);
        $this->check($request, null);
        $request->merge(['sort_order' => 1 + (int) (HomeSectionSlide::where('home_section_id', $section->id)->max('sort_order') ?? -1)]);
        $id = app(ClassicSections::class)->storeSlide($request, (string) $section->id)->getData(true)['slide']['id'];

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Slide creado.', 'redirect' => route('admin.home-sections-v2.slides.show', [$section->id, $id])]);
    }

    public function show(HomeSection $section, int $slide)
    {
        return $this->render($section, $this->slide($section, $slide), 'ver');
    }

    public function edit(HomeSection $section, int $slide)
    {
        return $this->render($section, $this->slide($section, $slide), 'editar');
    }

    public function update(Request $request, HomeSection $section, int $slide): JsonResponse
    {
        $model = $this->slide($section, $slide);
        $this->check($request, $model);
        // Lo que no se tocó se guarda como estaba: la ficha muestra la imagen con su dirección completa y el navegador cambia los saltos de línea.
        if ($request->input('image_url') === $model->image_url) {
            $request->merge(['image_url' => $model->getRawOriginal('image_url')]);
        }
        foreach (['badge_text', 'title', 'title_highlight', 'description', 'link_url'] as $k) {
            if (ClassicSections::same($request->input($k), $model->{$k})) {
                $request->merge([$k => $model->{$k}]);
            }
        }
        $request->merge(['sort_order' => $model->sort_order]);
        app(ClassicSections::class)->updateSlide($request, (string) $section->id, (string) $model->id);

        return response()->json(['ok' => true, 'message' => 'Slide actualizado.', 'redirect' => route('admin.home-sections-v2.slides.show', [$section->id, $model->id])]);
    }

    public function dependencies(Request $request, HomeSection $section): JsonResponse
    {
        SlideListController::heroOnly($section);
        $order = SlideListController::order($section);
        $all = HomeSectionSlide::where('home_section_id', $section->id)->whereIn('id', $this->ids($request))->orderBy('sort_order')->orderBy('id')->get();
        $one = $all->count() === 1 ? $all->first() : null;

        return response()->json([
            'items' => $all->map(fn (HomeSectionSlide $s) => [
                'id' => $s->id, 'label' => $s->title, 'meta' => $s->is_active ? 'Activo' : 'Inactivo', 'blockers' => [],
                'warnings' => [
                    ! $s->is_active ? 'Está inactivo: hoy no se ve en la portada'
                        : ($section->is_active ? 'Está en rotación en la portada' : 'Está activo, pero su sección está inactiva') . ' (posición ' . (array_search((int) $s->id, $order, true) + 1) . ' de ' . count($order) . ')',
                    'La imagen ' . basename((string) parse_url($s->image_url, PHP_URL_PATH)) . ' no se borra: sigue en Galería',
                ],
            ])->values(),
            'note' => 'Los demás slides conservan su orden. Queda registrado en Auditoría.',
            'confirm' => null,
            'alternative' => $one && $one->is_active && Grid::can('home-sections', 'edit') ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.home-sections-v2.slides.bulk', $section->id), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Slide desactivado: sale de la rotación y conserva textos e imagen.',
            ] : null,
        ]);
    }

    public function destroy(Request $request, HomeSection $section): JsonResponse
    {
        SlideListController::heroOnly($section);
        $ids = HomeSectionSlide::where('home_section_id', $section->id)->whereIn('id', $this->ids($request))->pluck('id');
        if ($ids->isEmpty()) {
            return response()->json(['message' => 'Los slides ya no existen.', 'deleted' => [], 'skipped' => []], 422);
        }
        DB::transaction(fn () => $ids->each(fn ($id) => app(ClassicSections::class)->destroySlide((string) $section->id, (string) $id)));

        return response()->json(['ok' => true, 'deleted' => $ids->all(), 'skipped' => [], 'message' => $ids->count() === 1 ? 'Slide eliminado.' : $ids->count() . ' slides eliminados.']);
    }

    private function slide(HomeSection $section, int $id): HomeSectionSlide
    {
        SlideListController::heroOnly($section);

        return HomeSectionSlide::where('home_section_id', $section->id)->findOrFail($id);
    }

    private function check(Request $request, ?HomeSectionSlide $was): void
    {
        $request->validate([
            'image_url' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'title_highlight' => ['nullable', 'string', 'max:120'],
            'badge_text' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
            'link_url' => ['nullable', 'string', 'max:255'],
        ], [
            'image_url.required' => 'La imagen es obligatoria.', 'image_url.max' => 'La dirección de la imagen admite hasta 255 caracteres.',
            'title.required' => 'El título es obligatorio.', 'title.max' => 'El título admite hasta 255 caracteres.',
            'title_highlight.max' => 'El título resaltado admite hasta 120 caracteres.', 'badge_text.max' => 'El badge admite hasta 120 caracteres.',
            'link_url.max' => 'El enlace admite hasta 255 caracteres.',
        ]);
        $link = (string) $request->input('link_url');
        if ($link !== '' && ! preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $link) && ! ($was && ClassicSections::same($link, $was->link_url))) {
            throw ValidationException::withMessages(['link_url' => 'El enlace debe empezar con / o https://']);
        }
    }

    private function render(HomeSection $section, HomeSectionSlide $s, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $index = route('admin.home-sections-v2.slides.index', $section->id);
        $base = $create ? null : route('admin.home-sections-v2.slides.show', [$section->id, $s->id]);
        $order = SlideListController::order($section);
        $pos = $create ? count($order) + 1 : array_search((int) $s->id, $order, true) + 1;
        $total = count($order) + ($create ? 1 : 0);
        $live = $s->is_active && $section->is_active;
        $actions = ! $ro ? [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
        ] : [
            ['id' => 'create', 'label' => 'Nuevo slide', 'icon' => 'create', 'group' => 0, 'href' => route('admin.home-sections-v2.slides.create', $section->id), 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nuevo slide'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['home-sections', 'edit'], 'tooltip' => 'Editar el slide'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.home-sections-v2.slides.create', [$section->id, 'copy' => $s->id]), 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nuevo slide a partir de este (queda inactivo)'],
            ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => $live, 'tooltip' => $live ? 'Abrir la portada' : 'No está en rotación'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['home-sections', 'delete'], 'tooltip' => 'Eliminar (la imagen sigue en Galería)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ];
        $history = $create ? [] : History::timeline('home_section_slide', $s->id, self::LABELS, 'el slide');
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $label = $s->title ?: 'Nuevo slide';

        return view('admin.logistics-v2.ficha', ['f' => [
            'mode' => $mode,
            'section' => 'Ecommerce › Inicio - Secciones',
            'title' => $create ? 'Nuevo slide' : 'Slide ' . $label,
            'crumb' => 'Slides del slider',
            'indexUrl' => $index,
            'classic' => route('admin.home-sections.slides.view', $section->id),
            'actions' => $actions,
            'pageKey' => $create ? null : 'home-section-slides-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c', 'svg' => 'M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM8 21h.01M12 21h.01M16 21h.01',
                'eyebrow' => 'SLIDE · ' . mb_strtoupper(Sections::label($section)),
                'name' => $label,
                'status' => $s->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
                'idLabel' => 'Posición', 'id' => $pos . ' de ' . $total,
                'keys' => [['Enlace', $s->link_url ?: 'Sin enlace'], ['Badge', $s->badge_text ?: '—']],
                'chips' => [['POSICIÓN', (string) $pos], ['DE', (string) $total]],
            ],
            'panels' => 'admin.home-sections-v2.slide-panels',
            'data' => ['s' => $s, 'section' => $section, 'ro' => $ro, 'create' => $create, 'history' => $history],
            'config' => [
                'mode' => $mode, 'id' => $s->id, 'label' => $label, 'noun' => ['one' => 'slide', 'many' => 'slides'],
                'saveUrl' => $create ? route('admin.home-sections-v2.slides.store', $section->id) : route('admin.home-sections-v2.slides.update', [$section->id, $s->id]),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.home-sections-v2.slides.dependencies', $section->id), 'destroy' => route('admin.home-sections-v2.slides.destroy', $section->id),
                'testTrackUrl' => route('home'), 'tabLabels' => ['general' => 'General'],
            ],
        ]]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}

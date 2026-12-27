<?php

namespace App\Http\Controllers\Backend\ServiceReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Services\ServiceReviewLinker;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reseñas de servicio v2 — Ficha (Crear / Ver / Editar / Copiar): General e Historial. Si la reseña viene de una encuesta
 * solo se guardan servicio, orden y visibilidad: lo demás es palabra del cliente y se ignora aunque llegue en la petición.
 */
class FichaController extends Controller
{
    private const MAX_COMMENT = 240;

    private const MAX_ORDER = 999999;

    public function __construct(private ServiceReviewLinker $linker)
    {
    }

    public function create(Request $request)
    {
        $r = new ServicePageReview(['rating' => 5, 'is_visible' => true, 'is_verified' => false, 'source' => 'manual']);
        if ($request->filled('servicio') && ServicePage::whereKey($request->integer('servicio'))->exists()) {
            $r->service_page_id = $request->integer('servicio');
        }
        $src = $request->filled('copy') ? ServicePageReview::find($request->integer('copy')) : null;
        if ($src && Reviews::fromSurvey($src)) {
            return redirect()->route('admin.service-reviews-v2.show', $src->id)->with('error', 'Es la opinión de un cliente: no se copia como reseña manual.');
        }
        if ($src) {
            $r->fill($src->only(['service_page_id', 'customer_role', 'customer_company', 'customer_city', 'customer_state', 'review_date', 'rating', 'comment', 'business_response']));
            $r->fill(['customer_name' => mb_substr($src->customer_name, 0, 247) . ' (copia)', 'is_visible' => false]);
        }

        return $this->render($r, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        [$pageId, $order, $visible] = $this->placement($request);
        $data = $this->content($request);
        $review = DB::transaction(function () use ($data, $pageId, $order, $visible) {
            // Nace sin servicio y el enlazador la asocia: así queda igual que una asociada desde la página.
            $review = ServicePageReview::create($data + ['service_page_id' => null, 'source' => 'manual', 'is_visible' => false, 'sort_order' => $order ?? 0]);
            $this->place($review, $pageId, $order, $visible);

            return $review;
        });

        return $this->saved($review, 'Reseña creada');
    }

    public function show(ServicePageReview $review)
    {
        return $this->render($review, 'ver');
    }

    public function edit(ServicePageReview $review)
    {
        return $this->render($review, 'editar');
    }

    public function update(Request $request, ServicePageReview $review): JsonResponse
    {
        [$pageId, $order, $visible] = $this->placement($request);
        $data = Reviews::fromSurvey($review) ? [] : $this->content($request, $review);
        DB::transaction(function () use ($review, $data, $pageId, $order, $visible) {
            if ($data) {
                $review->update($data);
            }
            $this->place($review, $pageId, $order, $visible);
        });

        return $this->saved($review, 'Reseña actualizada');
    }

    /** Servicio, orden y visibilidad. Al cambiar de servicio se va al final, salvo que se haya escrito otro orden. */
    private function place(ServicePageReview $review, ?int $pageId, ?int $order, bool $visible): void
    {
        $before = (int) $review->sort_order;
        $new = $review->wasRecentlyCreated;
        $moved = (int) $review->service_page_id !== (int) $pageId;
        if ($moved && $pageId) {
            $this->linker->attach(ServicePage::findOrFail($pageId), [$review->id]);
        } elseif ($moved) {
            $this->linker->detach($review);
        }
        $review->refresh();
        if ($order !== null && $order !== (int) $review->sort_order && (! $moved || $new || $order !== $before)) {
            $review->update(['sort_order' => $order]);
        }
        $this->linker->setVisible($review, $visible && $pageId !== null);
    }

    private function saved(ServicePageReview $review, string $what): JsonResponse
    {
        $review->unsetRelation('servicePage');
        $why = Reviews::hiddenReason($review);

        return response()->json([
            'ok' => true, 'id' => $review->id,
            'message' => $what . ($why ? '. No se ve en el sitio: ' . mb_strtolower(mb_substr($why, 0, 1)) . mb_substr($why, 1) : ': ya se ve en el sitio.'),
            'redirect' => route('admin.service-reviews-v2.show', $review->id),
        ]);
    }

    /** @return array{0: ?int, 1: ?int, 2: bool} */
    private function placement(Request $request): array
    {
        $request->validate([
            'service_page_id' => ['nullable', 'integer', 'exists:service_pages,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:' . self::MAX_ORDER],
            'is_visible' => ['nullable', 'boolean'],
        ], [
            'service_page_id.*' => 'Ese servicio ya no existe.',
            'sort_order.*' => 'El orden debe ser un número entero de 0 a ' . self::MAX_ORDER . '.',
        ]);

        return [
            $request->filled('service_page_id') ? $request->integer('service_page_id') : null,
            $request->filled('sort_order') ? $request->integer('sort_order') : null,
            $request->boolean('is_visible'),
        ];
    }

    private function content(Request $request, ?ServicePageReview $review = null): array
    {
        $keys = ['customer_name', 'customer_role', 'customer_company', 'customer_city', 'customer_state', 'comment', 'business_response'];
        foreach ($keys as $k) {
            $v = $request->input($k);
            // El navegador manda los saltos como \r\n: cuentan como un carácter, igual que en el contador.
            $request->merge([$k => is_scalar($v) && trim((string) $v) !== '' ? trim(str_replace("\r\n", "\n", (string) $v)) : null]);
        }
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_role' => ['nullable', 'string', 'max:255'],
            'customer_company' => ['nullable', 'string', 'max:255'],
            'customer_city' => ['nullable', 'string', 'max:255'],
            'customer_state' => ['nullable', 'string', 'max:255'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'review_date' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'comment' => ['required', 'string'],
            'business_response' => ['nullable', 'string', 'max:2000'],
            'is_verified' => ['nullable', 'boolean'],
        ], [
            'customer_name.required' => 'El nombre del cliente es obligatorio.',
            'comment.required' => 'El comentario es obligatorio.',
            'rating.*' => 'Elige una calificación de 1 a 5.',
            'review_date.*' => 'La fecha de la reseña no es válida.',
            'business_response.max' => 'La respuesta admite hasta 2,000 caracteres.',
            '*.max' => 'Admite hasta 255 caracteres.',
        ]);
        $len = mb_strlen($data['comment']);
        if ($len > self::MAX_COMMENT) {
            throw ValidationException::withMessages(['comment' => 'El comentario tiene ' . $len . ' caracteres; el máximo es ' . self::MAX_COMMENT . '.']);
        }
        $data['rating'] = (int) $data['rating'];
        $data['is_verified'] = $request->boolean('is_verified');
        $data['review_date'] = $data['review_date'] ?? null;
        if ($data['business_response'] !== $review?->business_response) {
            $data['business_response_date'] = $data['business_response'] === null ? null : now()->toDateString();
        }

        return $data;
    }

    private function render(ServicePageReview $r, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $index = route('admin.service-reviews-v2.index');
        $base = $create ? null : route('admin.service-reviews-v2.show', $r->id);
        $survey = Reviews::fromSurvey($r);
        $rating = $survey ? Reviews::rating($r) : null;
        $services = Reviews::services();
        $service = $services[$r->service_page_id] ?? null;
        $visible = $create ? (bool) $r->is_visible : Reviews::visible($r);
        $site = $create ? null : Reviews::siteUrl($r);
        $why = $create ? null : Reviews::hiddenReason($r);

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = array_values(array_filter([
                ['id' => 'create', 'label' => 'Nueva reseña', 'icon' => 'create', 'group' => 0, 'href' => route('admin.service-reviews-v2.create'), 'permission' => ['service-pages', 'create'], 'tooltip' => 'Agregar reseña'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['service-pages', 'edit'], 'tooltip' => $survey ? 'Editar servicio, orden y visibilidad' : 'Editar la reseña'],
                $survey ? null : ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.service-reviews-v2.create', ['copy' => $r->id]), 'permission' => ['service-pages', 'create'], 'tooltip' => 'Nueva reseña a partir de esta (queda oculta)'],
                ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $site, 'tooltip' => $site ? 'Abrir la página del servicio' : (string) $why],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['service-pages', 'delete'], 'tooltip' => 'Eliminar la reseña (pide confirmación)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ]));
        }

        $history = $create ? [] : Reviews::history($r);
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva reseña' : 'Reseña de ' . $r->customer_name,
            'crumb' => 'Reseñas',
            'indexUrl' => $index,
            'classic' => $r->service_page_id && Grid::can('service-pages', 'edit') ? route('admin.service-pages.live-editor', $r->service_page_id) : route('admin.service-pages.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'service-reviews-v2-ficha',
            'tabs' => $tabs,
            'band' => $why ? ['No se ve en el sitio.', $why] : null,
            'head' => [
                'tint' => '#fef3c7', 'tileColor' => '#a16207',
                'svg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
                'eyebrow' => 'RESEÑA · ' . mb_strtoupper($service ?? Reviews::NO_SERVICE),
                'name' => $r->customer_name ?: 'Nueva reseña',
                'status' => $visible ? ['Visible', 'ok'] : ['Oculta', 'neu'],
                'idLabel' => 'Empresa', 'id' => $r->customer_company ?: '—',
                'keys' => [['Ciudad', Reviews::place($r) ?: '—'], ['Fecha', SapDate::d($r->review_date, '—')]],
                'chips' => [['CALIFICACIÓN', $r->rating . ' ★', '#a16207'], ['ORIGEN', $survey ? 'Encuesta' : 'Manual']],
            ],
            'panels' => 'admin.service-reviews-v2.panels',
            'data' => [
                'r' => $r, 'ro' => $ro, 'create' => $create, 'survey' => $survey, 'services' => ['' => Reviews::NO_SERVICE] + $services, 'visible' => $visible, 'history' => $history,
                'ratingUrl' => $rating && Grid::can('service-reports', 'view') ? route('admin.service-ratings.show', $rating->id) : null, 'max' => self::MAX_COMMENT,
            ],
            'config' => [
                'mode' => $mode, 'id' => $r->id, 'label' => $create ? 'Nueva reseña' : 'Reseña de ' . $r->customer_name,
                'noun' => ['one' => 'reseña', 'many' => 'reseñas'],
                'saveUrl' => $create ? route('admin.service-reviews-v2.store') : route('admin.service-reviews-v2.update', $r->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.service-reviews-v2.dependencies'), 'destroy' => route('admin.service-reviews-v2.destroy'),
                'testTrackUrl' => $site,
                'tabLabels' => ['general' => 'General'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}

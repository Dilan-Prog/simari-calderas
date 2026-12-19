<?php

namespace App\Http\Controllers\Backend\CarriersV2;

use App\Http\Controllers\Backend\PickupsV2\PickupCatalog;
use App\Http\Controllers\Backend\ShipmentsV2\ShipmentCatalog;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Pickup;
use App\Models\Shipment;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\PickupStatus;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paqueterías v2 — Ficha (Crear / Ver / Editar / Copiar) de Logistica-carriers.dc.html: pestañas General (+ Estado),
 * Insignia (con vista previa), Rastreo (prueba con guía de ejemplo), Envíos, Recolecciones e Historial (Auditoría,
 * system_logs con entity_type 'carrier'). Mismas columnas que DeliveryController; validación del diseño.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'name' => 'Nombre', 'code' => 'Código', 'initials' => 'Iniciales', 'bg_color' => 'Color de fondo', 'text_color' => 'Color de texto',
        'meta_line' => 'Línea descriptiva', 'tracking_url_template' => 'URL de rastreo', 'phone' => 'Teléfono', 'website' => 'Sitio web', 'is_active' => 'Estado',
    ];

    public function create(Request $request)
    {
        $c = new Delivery(['bg_color' => '#f0f1f3', 'text_color' => '#374151', 'is_active' => true]);
        if ($request->filled('copy') && ($src = Delivery::find($request->copy))) {
            $c->fill($src->only(['initials', 'bg_color', 'text_color', 'meta_line', 'tracking_url_template', 'phone', 'website']));
            $c->name = $src->name . ' (copia)';
            $c->code = $src->code . '-COPIA';
            $c->is_active = false;
        }

        return $this->render($c, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $c = Delivery::create($this->validated($request, null));

        return response()->json(['ok' => true, 'id' => $c->id, 'message' => 'Paquetería «' . $c->name . '» creada.', 'redirect' => route('admin.carriers-v2.show', $c->id)]);
    }

    public function show(Delivery $carrier)
    {
        return $this->render($carrier, 'ver');
    }

    public function edit(Delivery $carrier)
    {
        return $this->render($carrier, 'editar');
    }

    public function update(Request $request, Delivery $carrier): JsonResponse
    {
        $carrier->update($this->validated($request, $carrier));

        return response()->json(['ok' => true, 'message' => 'Paquetería actualizada.', 'redirect' => route('admin.carriers-v2.show', $carrier->id)]);
    }

    private function validated(Request $request, ?Delivery $c): array
    {
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'initials' => mb_strtoupper(trim((string) $request->input('initials'))),
            'bg_color' => trim((string) $request->input('bg_color')) ?: null,
            'text_color' => trim((string) $request->input('text_color')) ?: null,
        ]);
        $id = $c?->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('carriers', 'name')->ignore($id)],
            'code' => ['required', 'string', 'max:50', Rule::unique('carriers', 'code')->ignore($id)],
            'initials' => ['nullable', 'string', 'max:3'],
            'bg_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'text_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'meta_line' => ['nullable', 'string', 'max:120'],
            'tracking_url_template' => ['nullable', 'string', 'max:255', 'regex:/^https?:\/\//i'],
            'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string', 'max:255', 'regex:/^https?:\/\//i'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.unique' => 'Ya existe una paquetería con ese nombre.',
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'El código «' . $request->input('code') . '» ya lo usa otra paquetería.',
            'initials.max' => 'Las iniciales admiten máximo 3 letras.',
            'bg_color.regex' => 'Los colores van en formato hexadecimal, por ejemplo #E8EFFD.',
            'text_color.regex' => 'Los colores van en formato hexadecimal, por ejemplo #E8EFFD.',
            'tracking_url_template.regex' => 'La URL de rastreo debe empezar con https://',
            'website.regex' => 'El sitio web debe empezar con https://',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function render(Delivery $c, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.carriers-v2.show', $c->id);
        $index = route('admin.carriers-v2.index');
        $sample = ListController::trackSample($c->tracking_url_template);

        $shipCount = $create ? 0 : Shipment::where('carrier_id', $c->id)->count();
        $pickCount = $create ? 0 : Pickup::where('carrier_id', $c->id)->count();
        $ships = $create ? collect() : Shipment::with(['storeOrder', 'carrier'])->where('carrier_id', $c->id)->latest('id')->limit(20)->get()
            ->map(fn ($s) => ShipmentCatalog::row($s));
        $picks = $create ? collect() : Pickup::with(['customer', 'supplier', 'items'])->where('carrier_id', $c->id)->latest('id')->limit(20)->get();

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva paquetería', 'icon' => 'create', 'group' => 0, 'href' => route('admin.carriers-v2.create'), 'permission' => ['carriers', 'create'], 'tooltip' => 'Nueva paquetería'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['carriers', 'edit'], 'tooltip' => 'Editar la paquetería'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.carriers-v2.create', ['copy' => $c->id]), 'permission' => ['carriers', 'create'], 'tooltip' => 'Nueva paquetería a partir de esta'],
                ['id' => 'test-track', 'label' => 'Probar rastreo', 'icon' => 'preview', 'group' => 2, 'enabled' => (bool) $sample, 'tooltip' => $sample ? 'Abrir la URL de rastreo con la guía de ejemplo' : 'Sin URL de rastreo'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['carriers', 'delete'], 'tooltip' => 'Eliminar (no si tiene envíos)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $tabs = [
            ['key' => 'general', 'label' => 'General'],
            ['key' => 'insignia', 'label' => 'Insignia'],
            ['key' => 'rastreo', 'label' => 'Rastreo'],
        ];
        $history = [];
        if (! $create) {
            $history = $this->history($c);
            $tabs[] = ['key' => 'envios', 'label' => 'Envíos', 'count' => $shipCount];
            $tabs[] = ['key' => 'recolecciones', 'label' => 'Recolecciones', 'count' => $pickCount];
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $f = [
            'mode' => $mode,
            'title' => $create ? 'Nueva paquetería' : 'Paquetería ' . $c->name,
            'crumb' => 'Paqueterías',
            'indexUrl' => $index,
            'classic' => route('admin.deliveries.index'),
            'actions' => $actions,
            'pageKey' => 'carriers-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => $c->bg_color ?: '#f0f1f3', 'tileColor' => $c->text_color ?: '#374151', 'initials' => $c->initials ?: ($c->name ? mb_strtoupper(mb_substr($c->name, 0, 2)) : '—'),
                'eyebrow' => 'PAQUETERÍA',
                'name' => $c->name ?: 'Nueva paquetería',
                'status' => $c->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Código', 'id' => $c->code ?: '—',
                'keys' => [['Teléfono', $c->phone ?: '—'], ['Línea', $c->meta_line ?: '—']],
                'chips' => [['ENVÍOS', (string) $shipCount], ['RASTREO', $c->tracking_url_template ? 'Listo' : 'Falta', $c->tracking_url_template ? '#15803d' : '#a16207']],
            ],
            'panels' => 'admin.logistics-v2.carriers.panels',
            'data' => [
                'c' => $c, 'ro' => $ro, 'create' => $create, 'sample' => $sample, 'sampleGuia' => ListController::SAMPLE_GUIA,
                'ships' => $ships, 'shipCount' => $shipCount, 'picks' => $picks, 'pickCount' => $pickCount, 'history' => $history,
            ],
            'config' => [
                'mode' => $mode, 'id' => $c->id, 'label' => $c->name ?: 'Nueva paquetería',
                'noun' => ['one' => 'paquetería', 'many' => 'paqueterías'],
                'saveUrl' => $create ? route('admin.carriers-v2.store') : route('admin.carriers-v2.update', $c->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.carriers-v2.dependencies'), 'destroy' => route('admin.carriers-v2.destroy'),
                'testTrackUrl' => $sample,
                'tabLabels' => ['general' => 'General', 'insignia' => 'Insignia', 'rastreo' => 'Rastreo'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Historial «Desde Auditoría»: una línea por movimiento de system_logs (entity_type carrier). */
    private function history(Delivery $c): array
    {
        $logs = SystemLog::where('entity_type', 'carrier')->where('entity_id', $c->id)->orderByDesc('performed_at')->orderByDesc('id')->limit(100)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $logs->map(function ($l) use ($users) {
            $u = $users[$l->performed_by_user_id] ?? null;
            $what = match ($l->action) {
                'created' => 'Creó la paquetería',
                'deleted' => 'Eliminó la paquetería',
                default => $this->describe((array) ($l->old_value ?? []), (array) ($l->new_value ?? [])),
            };

            return [SapDate::dt($l->performed_at), $u ? Grid::userName($u) : 'Sistema', $what, $l->action === 'created' ? '#15803d' : '#2563eb'];
        })->all();
    }

    private function describe(array $old, array $new): string
    {
        $keys = array_values(array_intersect(array_keys(self::LABELS), array_keys($new)));
        if (in_array('is_active', $keys, true) && count($keys) === 1) {
            return ! empty($new['is_active']) ? 'Activó la paquetería' : 'Desactivó la paquetería';
        }
        if (! $keys) {
            return 'Actualizó la paquetería';
        }
        $names = array_map(fn ($k) => mb_strtolower(self::LABELS[$k]), $keys);

        return 'Cambió ' . (count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : $names[0]);
    }
}

<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Models\MaterialDeliveryReport;
use App\Models\SalesOrderItem;
use App\Services\MaterialDeliveryReportService;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\Mobile\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Entrega de Material: alta completa en un solo envío (los 6 pasos del asistente del
 * panel), con MaterialDeliveryReportService:
 *   1. store (folio REM-AAAA-NNNN, cliente derivado del pedido, Flujo del documento)
 *   2. líneas (cantidad ≤ pendiente; las líneas en 0 se descartan)
 *   3. observaciones
 *   4. fotos (después del commit; las que no se procesan van a `warnings`)
 *   6. firma → `signed` (sin firma queda `draft` en el paso 5, para firmar en el panel)
 *
 * No mueve inventario ni quantity_delivered (eso es de Pedidos). Edición, firma posterior
 * y borrado siguen en el panel.
 */
class MaterialDeliveryReportAdapter extends ServicioAdapter
{
    private const ELIGIBLE = ['en_preparacion', 'parcialmente_entregado', 'entregado'];

    public function __construct(private MaterialDeliveryReportService $service)
    {
    }

    public function modelClass(): string
    {
        return MaterialDeliveryReport::class;
    }

    public function rules(?Model $record = null): array
    {
        return [
            'sales_order_id'                       => ['required', 'integer', Rule::exists('sales_orders', 'id')->whereIn('status', self::ELIGIBLE)],
            'delivery_date'                        => ['required', 'date_format:Y-m-d'],
            'delivery_location'                    => ['nullable', 'string', 'max:200'],
            'items'                                => ['required', 'array', 'min:1', 'max:200'],
            'items.*.sales_order_item_id'          => ['required', 'integer', 'exists:sales_order_items,id'],
            'items.*.quantity_delivered_in_event'  => ['required', 'integer', 'min:0'],
            'observations'                         => ['nullable', 'string', 'max:20000'],
            'signature_data'                       => ['nullable', 'string', 'max:1500000', 'regex:/^data:image\/(png|jpeg);base64,[A-Za-z0-9+\/=\s]+$/'],
            'received_by_name'                     => ['nullable', 'required_with:signature_data', 'string', 'max:150'],
            'received_by_position'                 => ['nullable', 'string', 'max:100'],
            'received_by_phone'                    => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'sales_order_id.exists'            => 'El pedido no existe o ya no está en preparación / entrega.',
            'signature_data.regex'             => 'La firma debe ser una imagen PNG o JPEG en data URI.',
            'received_by_name.required_with'   => 'Indica el nombre de quien recibe para firmar.',
            'photos.*.image'                   => 'Uno de los archivos no es una imagen válida.',
            'photos.*.mimes'                   => 'Formato de imagen no compatible. Usa JPG, PNG o WEBP.',
            'photos.*.max'                     => 'Cada imagen debe pesar máximo 5 MB.',
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->warnings = [];
        $photos = $ctx->filesFor('photos');

        $validator = Validator::make(array_merge($data, ['photos' => $photos]),$this->rules() + [
            'photos'   => ['nullable', 'array', 'max:20'],
            'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ], $this->messages(), [
            'sales_order_id' => 'pedido', 'delivery_date' => 'fecha de entrega', 'delivery_location' => 'lugar de entrega',
            'items' => 'materiales entregados', 'observations' => 'observaciones', 'signature_data' => 'firma',
            'received_by_name' => 'nombre de quien recibe',
        ]);

        // Guardarraíles del paso 2 (el servicio vuelve a validar el pendiente al guardar).
        $validator->after(function ($v) use ($data) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $any = false;
            foreach ((array) ($data['items'] ?? []) as $i => $row) {
                $qty = (int) ($row['quantity_delivered_in_event'] ?? 0);
                $line = SalesOrderItem::find((int) ($row['sales_order_item_id'] ?? 0));
                if (! $line || (int) $line->sales_order_id !== (int) $data['sales_order_id']) {
                    $v->errors()->add("items.$i.sales_order_item_id", 'La partida no pertenece al pedido elegido.');
                    continue;
                }
                if ($qty > $line->pending) {
                    $v->errors()->add("items.$i.quantity_delivered_in_event",
                        "La cantidad capturada para \"{$line->product_name}\" ({$qty}) excede el pendiente por entregar ({$line->pending}).");
                }
                $any = $any || $qty > 0;
            }
            if (! $any) {
                $v->errors()->add('items', 'Captura al menos una cantidad entregada.');
            }
        });
        $v = $validator->validate();

        $userId = $ctx->user->id;

        // El folio REM se calcula con max()+1: si choca, se repite todo el alta.
        $report = RetryOnDuplicate::run(fn () => DB::transaction(function () use ($v, $userId, $ctx) {
            $report = $this->service->store([
                'sales_order_id'    => $v['sales_order_id'],
                'delivery_date'     => $v['delivery_date'],
                'delivery_location' => $v['delivery_location'] ?? null,
            ], $userId);

            try {
                $report = $this->service->updateStep($report, ['items' => $v['items']], 2);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['items' => $e->getMessage()]);
            }
            $report = $this->service->updateStep($report, ['observations' => $v['observations'] ?? null], 3);

            if (filled($v['signature_data'] ?? null)) {
                $this->service->saveSignature($report, [
                    'signature_data'       => $v['signature_data'],
                    'received_by_name'     => $v['received_by_name'],
                    'received_by_position' => $v['received_by_position'] ?? null,
                    'received_by_phone'    => $v['received_by_phone'] ?? null,
                ]);
                // Hora real de la firma (capturada en el teléfono).
                $report->forceFill(['signed_at' => $ctx->occurredAt])->save();
            } else {
                $report->forceFill([
                    'received_by_name'     => $v['received_by_name'] ?? null,
                    'received_by_position' => $v['received_by_position'] ?? null,
                    'received_by_phone'    => $v['received_by_phone'] ?? null,
                    'current_step'         => 5,
                ])->save();
            }

            return $report;
        }), 3);

        // Fotos fuera de la transacción: un reintento del folio no deja archivos huérfanos.
        if ($photos) {
            $failed = $this->service->saveImages($report, $photos);
            if ($failed > 0) {
                $this->warn("No se pudieron procesar {$failed} foto(s); el reporte se guardó sin ellas.");
            }
        }

        return $report->fresh();
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw $this->notAvailable('edición');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw $this->notAvailable('borrado');
    }

    public function values(Model $record): array
    {
        /** @var MaterialDeliveryReport $record */
        return [
            'sales_order_id'       => $record->sales_order_id,
            'delivery_date'        => $record->delivery_date?->format('Y-m-d'),
            'delivery_location'    => $record->delivery_location,
            'items'                => $record->items()->get()->map(fn ($i) => [
                'sales_order_item_id'         => $i->sales_order_item_id,
                'quantity_delivered_in_event' => (int) $i->quantity_delivered_in_event,
            ])->values()->all(),
            'observations'         => $record->observations,
            'received_by_name'     => $record->received_by_name,
            'received_by_position' => $record->received_by_position,
            'received_by_phone'    => $record->received_by_phone,
            'status'               => $record->status,
        ];
    }
}

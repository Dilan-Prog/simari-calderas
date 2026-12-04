<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Pickup;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\Erp\DocumentFlow;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FormRegistry;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\PickupService;
use App\Support\Mobile\RetryOnDuplicate;
use App\Support\PickupStatus;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Recolecciones (PickupService). Alta y edición sin internet. La edición
 * reemplaza las partidas: si trae `items`, se exige la versión base (409 si
 * cambió). Acciones de campo que se encolan en este orden: foto (`evidence`),
 * firma (`sign`) y estatus (`status`); el servidor revalida la transición con
 * PickupStatus::TRANSITIONS.
 *
 * «Modo gallo» (repartidores, lista en GET /modo-gallo/entregas): `start_route`
 * (→ en_ruta) y `deliver` (fotos + firma + entregada + Entrega de Material por pedido).
 * Solo el chofer asignado o un administrador.
 */
class PickupAdapter extends OperacionAdapter
{
    /** «Modo gallo»: estatus desde los que se puede iniciar ruta / entregar. */
    private const START_ROUTE_FROM = ['programada', 'recolectada'];

    private const DELIVER_FROM = ['programada', 'en_ruta', 'recolectada'];

    /** `result` de la respuesta (deliver: reportes de material generados). */
    private ?array $result = null;

    public function result(): ?array
    {
        return $this->result;
    }
    private function service(): PickupService
    {
        return app(PickupService::class);
    }

    public function rules(?Model $record = null): array
    {
        return [
            'type'                   => ['required', Rule::in(array_keys(PickupStatus::TYPES))],
            'customer_id'            => ['nullable', 'integer', 'exists:customers,id'],
            'supplier_id'            => ['nullable', 'integer', 'exists:suppliers,id'],
            'contact_name'           => ['nullable', 'string', 'max:160'],
            'contact_phone'          => ['nullable', 'string', 'max:40'],
            'address'                => ['required', 'string', 'max:1000'],
            'scheduled_date'         => ['required', 'date'],
            'time_window'            => ['nullable', 'string', 'max:60'],
            'driver_user_id'         => ['nullable', 'integer', 'exists:users,id'],
            'carrier_id'             => ['nullable', 'integer', 'exists:carriers,id'],
            'notes'                  => ['nullable', 'string', 'max:3000'],
            'items'                  => ['nullable', 'array'],
            'items.*.description'    => ['nullable', 'string', 'max:255'],
            'items.*.quantity'       => ['nullable', 'numeric', 'min:0'],
            'items.*.unit'           => ['nullable', 'string', 'max:30'],
            'items.*.sales_order_id' => ['nullable', 'integer', 'exists:sales_orders,id'],
            'items.*.product_id'     => ['nullable', 'integer'],
        ];
    }

    public function values(Model $record): array
    {
        $out = parent::values($record);
        $out['status'] = $record->status;
        $out['items'] = $record->items()->get()->map(fn ($i) => [
            'id'             => $i->id,
            'description'    => $i->description,
            'product_id'     => $i->product_id,
            'quantity'       => (float) $i->quantity,
            'unit'           => $i->unit,
            'sales_order_id' => $i->sales_order_id,
        ])->values()->all();

        return $out;
    }

    private function split(array $v): array
    {
        $items = $v['items'] ?? [];
        unset($v['items']);

        return [$v, $items];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        [$attrs, $items] = $this->split($this->validate($data));

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => $this->service()->create($attrs, $items, $ctx->user->id), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Pickup $record */
        if (! PickupStatus::isOpen($record->status)) {
            throw $this->conflict($record, 'Esta recolección ya está cerrada.');
        }
        $v = $this->validate($data, $record);
        $replacesItems = array_key_exists('items', $data);
        if ($replacesItems) {
            $this->assertVersion($record, $ctx, 'La recolección cambió en el servidor; revisa las partidas antes de guardar.');
        }
        [$attrs, $items] = $this->split($v);
        // Sin `items` se conservan las partidas actuales.
        if (! $replacesItems) {
            $items = $this->values($record)['items'];
        }

        return $this->asUser($ctx, function () use ($record, $attrs, $items) {
            $pickup = $this->service()->update($record, $attrs, $items);
            $pickup->touch();

            return $pickup;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if (! in_array($record->status, ['programada', 'cancelada'], true)) {
            throw new DomainException('Solo se pueden eliminar recolecciones programadas o canceladas.');
        }
        $this->asUser($ctx, function () use ($record) {
            DocumentFlow::unlinkAll($record);
            $record->delete();
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'status'           => PickupStatus::allowedTransitions($record->status) !== [],
            'evidence', 'sign' => $record->status !== 'cancelada',
            'start_route'      => in_array($record->status, self::START_ROUTE_FROM, true),
            'deliver'          => in_array($record->status, self::DELIVER_FROM, true),
            default            => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Pickup $record */
        return match ($action) {
            'status'   => $this->changeStatus($record, $data, $ctx),
            'evidence' => $this->evidence($record, $data, $ctx),
            'sign'        => $this->sign($record, $data, $ctx),
            'start_route' => $this->startRoute($record, $ctx),
            'deliver'     => $this->deliver($record, $data, $ctx),
            default       => throw $this->unknownAction($action),
        };
    }

    /**
     * `from_status` (opcional) = el estatus que la app veía. Si la transición ya
     * no es válida porque otro usuario cambió el estatus, responde 409.
     */
    private function changeStatus(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'status'      => ['required', Rule::in(array_keys(PickupStatus::META))],
            'note'        => ['nullable', 'string', 'max:2000'],
            'from_status' => ['nullable', 'string'],
        ], [], ['status' => 'estatus', 'note' => 'nota']);

        $pickup = $record->fresh();
        if ($pickup->status === $v['status']) {
            return $pickup; // reintento de la Bandeja: ya está aplicado
        }
        if (! in_array($v['status'], PickupStatus::allowedTransitions($pickup->status), true)) {
            if (! empty($v['from_status']) && $v['from_status'] !== $pickup->status) {
                throw $this->conflict($pickup, 'El estatus cambió a «'.PickupStatus::label($pickup->status).'» mientras tanto.');
            }
            throw new DomainException('Transición no permitida: '.PickupStatus::label($pickup->status).' → '.PickupStatus::label($v['status']).'.');
        }
        if ($v['status'] === 'incidencia' && blank($v['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Describe la incidencia en la nota.']);
        }

        return $this->asUser($ctx, fn () => $this->service()->changeStatus($pickup, $v['status'], $v['note'] ?? null, $ctx->user->id));
    }

    /** Foto de evidencia: archivo en `files[photo]` (imagen ≤ 10 MB) + `caption`. */
    private function evidence(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $photo = $ctx->file('photo');
        Validator::make(['photo' => $photo, 'caption' => $data['caption'] ?? null], [
            'photo'   => ['required', 'image', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ], [], ['photo' => 'foto', 'caption' => 'descripción'])->validate();

        return $this->asUser($ctx, function () use ($record, $photo, $data, $ctx) {
            $ev = $this->service()->addEvidence($record, $photo, $data['caption'] ?? null, $ctx->user->id);
            if (! $ev) {
                throw new DomainException('No se pudo procesar la imagen.');
            }
            $record->touch();

            return $record->fresh();
        });
    }

    private function sign(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'signature_data' => ['required', 'string', 'max:1500000'],
            'signed_by_name' => ['nullable', 'string', 'max:160'],
        ], [], ['signature_data' => 'firma', 'signed_by_name' => 'nombre de quien firma']);

        return $this->asUser($ctx, function () use ($record, $v) {
            $this->service()->saveSignature($record, $v['signature_data'], $v['signed_by_name'] ?? null);

            return $record->fresh();
        });
    }

    // ── «Modo gallo» (repartidores) ─────────────────────────────────────────

    /** Solo el chofer asignado o un administrador registra ruta y entrega. */
    private function assertDriver(Pickup $pickup, WriteContext $ctx): void
    {
        if ((int) $pickup->driver_user_id === (int) $ctx->user->getKey() || $ctx->user->isAdmin()) {
            return;
        }
        throw new DomainException('Solo el chofer asignado o un administrador puede registrar esta entrega.');
    }

    /** `start_route`: programada|recolectada → en_ruta (con bitácora). Reintento ya aplicado = sin cambios. */
    private function startRoute(Pickup $record, WriteContext $ctx): Model
    {
        $pickup = $record->fresh();
        $this->assertDriver($pickup, $ctx);
        if ($pickup->status === 'en_ruta') {
            return $pickup;
        }
        if (! in_array($pickup->status, self::START_ROUTE_FROM, true)) {
            throw new DomainException('No se puede iniciar ruta: la entrega está «'.PickupStatus::label($pickup->status).'».');
        }

        return $this->asUser($ctx, function () use ($pickup, $ctx) {
            $pickup = $this->service()->changeStatus($pickup, 'en_ruta', 'Ruta iniciada desde la app', $ctx->user->id);
            $pickup->touch();

            return $pickup;
        });
    }

    /**
     * `deliver`: fotos (PickupEvidence) + firma + entregada, y una Entrega de Material
     * por pedido ligado en las partidas. Todo dentro de la transacción del motor; cada
     * reporte de material va en su propio savepoint: si falla, se deshace solo ese
     * reporte y queda como aviso (`warnings`), sin tumbar la entrega.
     */
    private function deliver(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $this->warnings = [];
        $this->result = null;

        $pickup = $record->fresh();
        $this->assertDriver($pickup, $ctx);
        if ($pickup->status === 'entregada') {
            throw new DomainException('Esta entrega ya se registró.');
        }
        if (! in_array($pickup->status, self::DELIVER_FROM, true)) {
            throw new DomainException('No se puede entregar: la entrega está «'.PickupStatus::label($pickup->status).'».');
        }

        $photos = $ctx->filesFor('photos');
        $v = Validator::make(array_merge($data, ['photos' => $photos]), [
            'photos'         => ['required', 'array', 'min:1', 'max:10'],
            'photos.*'       => ['image', 'max:10240'],
            'signature_data' => ['required', 'string', 'max:1500000', 'regex:#^data:image/png;base64,[A-Za-z0-9+/=]+$#'],
            'signed_by_name' => ['required', 'string', 'max:160'],
        ], [
            'photos.required'      => 'Toma al menos una foto de lo entregado.',
            'photos.min'           => 'Toma al menos una foto de lo entregado.',
            'signature_data.regex' => 'La firma debe ser una imagen PNG en data URI.',
        ], [
            'photos' => 'fotos', 'photos.*' => 'foto', 'signature_data' => 'firma', 'signed_by_name' => 'nombre de quien recibe',
        ])->validate();

        $pickup = $this->asUser($ctx, function () use ($pickup, $photos, $v, $ctx) {
            $userId = $ctx->user->id;
            $failed = 0;
            foreach ($photos as $photo) {
                if (! $this->service()->addEvidence($pickup, $photo, 'Entrega', $userId)) {
                    $failed++;
                }
            }
            if ($failed === count($photos)) {
                throw new DomainException('No se pudo procesar ninguna foto. Vuelve a tomarlas.');
            }
            if ($failed > 0) {
                $this->warn("No se pudieron procesar {$failed} foto(s); la entrega se guardó con las demás.");
            }

            $this->service()->saveSignature($pickup, $v['signature_data'], $v['signed_by_name']);
            // Hora real de la firma (capturada en el teléfono).
            $pickup->forceFill(['signed_at' => $ctx->occurredAt])->save();

            $pickup = $this->service()->changeStatus($pickup, 'entregada', 'Entregada desde la app', $userId);
            $pickup->touch();

            return $pickup;
        });

        $this->result = ['material_delivery_reports' => [], 'sales_order_deliveries' => []];
        $this->materialReports($pickup, $photos, $v, $ctx);

        return $pickup->fresh();
    }

    /**
     * Por cada pedido de las partidas:
     *   1. Entrega de Material (MaterialDeliveryReportAdapter::create, mismas reglas que
     *      el módulo `material-delivery-reports`; valida contra el pendiente, por eso va
     *      antes que el paso 2).
     *   2. Entrega en el pedido, renglón por renglón, con la acción `register_delivery`
     *      del adaptador de `sales-orders` (SalesOrderService::registerDelivery: suma
     *      quantity_delivered, saca inventario del almacén predeterminado con StockGuard y
     *      recalcula el estatus del pedido).
     * Cada paso va en su propio savepoint: lo que falla se deshace solo y queda en
     * `warnings`; la entrega de la recolección se conserva. Llena `result`.
     */
    private function materialReports(Pickup $pickup, array $photos, array $v, WriteContext $ctx): void
    {
        $items = $pickup->items()->orderBy('id')->get();
        if ($items->whereNotNull('sales_order_id')->isEmpty()) {
            return;
        }

        // La Entrega de Material acepta JPG/PNG/WEBP de hasta 5 MB: las demás fotos se
        // quedan solo en la evidencia de la recolección.
        $reportPhotos = array_values(array_filter($photos, fn ($f) => $f->getSize() <= 5120 * 1024
            && in_array(strtolower((string) $f->guessExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)));
        if (count($reportPhotos) < count($photos)) {
            $this->warn((count($photos) - count($reportPhotos)).' foto(s) pesan más de 5 MB o no son JPG/PNG/WEBP: no se copiaron a la Entrega de Material.');
        }

        foreach ($items->whereNotNull('sales_order_id')->groupBy('sales_order_id') as $orderId => $orderItems) {
            $order = SalesOrder::find($orderId);
            if (! $order) {
                continue;
            }
            $label = $order->order_number ?: "#{$order->id}";
            $rows = $this->materialRows($order, $orderItems);
            if (! $rows) {
                $this->warn("Pedido {$label}: no hay partidas pendientes que coincidan con lo entregado; no se generó la Entrega de Material.");
                continue;
            }

            try {
                $adapter = app(FormRegistry::class)->adapter('material-delivery-reports');
                $report = DB::transaction(fn () => $adapter->create([
                    'sales_order_id'    => $order->id,
                    'delivery_date'     => $ctx->occurredAt->format('Y-m-d'),
                    'delivery_location' => mb_substr((string) $pickup->address, 0, 200),
                    'items'             => $rows,
                    'observations'      => "Entregado con la recolección {$pickup->number} (app, Modo gallo).",
                    'signature_data'    => $v['signature_data'],
                    'received_by_name'  => mb_substr($v['signed_by_name'], 0, 150),
                ], new WriteContext(
                    user: $ctx->user,
                    occurredAt: $ctx->occurredAt,
                    files: ['photos' => $reportPhotos],
                )));
                foreach ($adapter->warnings() as $w) {
                    $this->warn("Pedido {$label}: {$w}");
                }
                $this->result['material_delivery_reports'][] = ['id' => $report->id, 'report_number' => $report->report_number, 'sales_order_id' => $order->id];
            } catch (ValidationException $e) {
                $this->warn("Pedido {$label}: no se generó la Entrega de Material ({$this->firstError($e)}).");
            } catch (Throwable $e) {
                report($e);
                $this->warn("Pedido {$label}: no se pudo generar la Entrega de Material; regístrala en el panel.");
            }

            $this->registerOrderDeliveries($order, $label, $rows, $ctx);
        }
    }

    /** Registra cada renglón en el pedido con la acción `register_delivery` de `sales-orders`. */
    private function registerOrderDeliveries(SalesOrder $order, string $label, array $rows, WriteContext $ctx): void
    {
        $orders = app(FormRegistry::class)->adapter('sales-orders');
        foreach ($rows as $row) {
            $line = SalesOrderItem::find($row['sales_order_item_id']);
            $name = $line?->product_name ?? "#{$row['sales_order_item_id']}";
            try {
                $this->asUser($ctx, fn () => DB::transaction(fn () => $orders->action('register_delivery', $order->fresh(), [
                    'item_id'  => $row['sales_order_item_id'],
                    'quantity' => $row['quantity_delivered_in_event'],
                ], $ctx)));
                $this->result['sales_order_deliveries'][] = [
                    'sales_order_id'      => $order->id,
                    'sales_order_item_id' => $row['sales_order_item_id'],
                    'quantity'            => $row['quantity_delivered_in_event'],
                ];
            } catch (ValidationException $e) {
                $this->warn("Pedido {$label}: no se registró la entrega de «{$name}» en el pedido ({$this->firstError($e)}).");
            } catch (ConflictException|DomainException $e) {
                $this->warn("Pedido {$label}: no se registró la entrega de «{$name}» en el pedido ({$e->getMessage()}). Regístrala en Pedidos.");
            } catch (Throwable $e) {
                report($e);
                $this->warn("Pedido {$label}: no se pudo registrar la entrega de «{$name}» en el pedido; regístrala en Pedidos.");
            }
        }
    }

    private function firstError(ValidationException $e): string
    {
        return (string) (collect($e->errors())->flatten()->first() ?? $e->getMessage());
    }

    /**
     * Renglones del reporte: cada partida con producto se liga a las partidas del pedido
     * con el mismo producto y entrega min(cantidad, pendiente) (entero, como el reporte).
     * Sin coincidencia o sin pendiente, el renglón se omite.
     *
     * @return array<int, array{sales_order_item_id:int, quantity_delivered_in_event:int}>
     */
    private function materialRows(SalesOrder $order, $pickupItems): array
    {
        $lines = SalesOrderItem::where('sales_order_id', $order->id)->orderBy('sort_order')->orderBy('id')->get();
        $remaining = $lines->mapWithKeys(fn ($l) => [$l->id => $l->pending])->all();
        $qty = [];

        foreach ($pickupItems as $item) {
            if (! $item->product_id) {
                continue;
            }
            $want = (int) floor((float) $item->quantity);
            foreach ($lines->where('product_id', $item->product_id) as $line) {
                if ($want <= 0) {
                    break;
                }
                $take = min($want, $remaining[$line->id]);
                if ($take <= 0) {
                    continue;
                }
                $qty[$line->id] = ($qty[$line->id] ?? 0) + $take;
                $remaining[$line->id] -= $take;
                $want -= $take;
            }
        }

        return collect($qty)->map(fn ($q, $id) => ['sales_order_item_id' => (int) $id, 'quantity_delivered_in_event' => $q])->values()->all();
    }
}

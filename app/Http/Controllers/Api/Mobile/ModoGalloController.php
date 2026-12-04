<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Pickup;
use App\Models\PickupItem;
use App\Services\Mobile\Forms\FormRegistry;
use App\Support\PickupStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * «Modo gallo» (repartidores): entregas asignadas al usuario de la app. Son las
 * recolecciones (`pickups`) donde es el chofer y que siguen pendientes de entregar.
 * Las escrituras van por el motor genérico: acciones `pickups.start_route` y
 * `pickups.deliver` (docs/api-movil-modulos/operacion.md).
 */
class ModoGalloController extends Controller
{
    /** Estatus que el repartidor todavía tiene que entregar. */
    public const PENDING = ['programada', 'en_ruta', 'recolectada'];

    public function __construct(private readonly FormRegistry $registry)
    {
    }

    /** GET /api/mobile/v1/modo-gallo/entregas */
    public function entregas(Request $request): JsonResponse
    {
        $user = $request->user();
        // Mismo criterio que el motor de escrituras: `pickups,view` (+ admin_only).
        $this->registry->authorize($user, 'pickups');

        $pickups = Pickup::query()
            ->with(['customer', 'supplier', 'items.product:id,name', 'items.salesOrder:id,order_number'])
            ->where('driver_user_id', $user->getKey())
            ->whereIn('status', self::PENDING)
            ->orderBy('scheduled_date')
            ->orderBy('time_window')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $pickups->map(fn (Pickup $p) => [
                'id'             => $p->id,
                'number'         => $p->number,
                'type'           => $p->type,
                'type_label'     => PickupStatus::TYPES[$p->type] ?? $p->type,
                'status'         => $p->status,
                'status_label'   => PickupStatus::label($p->status),
                'scheduled_date' => $p->scheduled_date?->format('Y-m-d'),
                'time_window'    => $p->time_window,
                'counterpart'    => $p->counterpartLabel(),
                'contact_name'   => $p->contact_name,
                'contact_phone'  => $p->contact_phone,
                'address'        => $p->address,
                'notes'          => $p->notes,
                'updated_at'     => $p->updated_at ? Carbon::parse($p->updated_at)->toIso8601String() : null,
                'items'          => $p->items->sortBy('id')->map(fn (PickupItem $i) => [
                    'id'                 => $i->id,
                    'description'        => $i->description,
                    'quantity'           => (float) $i->quantity,
                    'unit'               => $i->unit,
                    'product_id'         => $i->product_id,
                    'product_name'       => $i->product?->name,
                    'sales_order_id'     => $i->sales_order_id,
                    'sales_order_number' => $i->salesOrder?->order_number,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }
}

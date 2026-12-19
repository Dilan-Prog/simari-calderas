<?php

namespace Tests\Feature\ShipmentsV2;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Permission;
use App\Models\Pickup;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas de Logística v2 (Envíos, Recolecciones y Paqueterías). */
trait LogisticsV2Helpers
{
    protected function admin(string $first = 'Admin'): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->userFor($role, $first);
    }

    /** Usuario con rol no administrador y los permisos dados: ['shipments' => ['view', 'edit'], …]. */
    protected function userWith(array $perms, string $roleName = 'Almacenista'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($perms as $module => $actions) {
            foreach ($actions as $action) {
                $p = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
                $role->permissions()->syncWithoutDetaching([$p->id]);
            }
        }
        Cache::flush();

        return $this->userFor($role, 'Usuario');
    }

    private function userFor(Role $role, string $first): User
    {
        return User::create([
            'first_name' => $first, 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    protected function carrier(string $name = 'Estafeta', array $attrs = []): Delivery
    {
        return Delivery::create(array_merge([
            'name' => $name, 'code' => strtoupper(preg_replace('/\W/', '', $name)), 'initials' => mb_strtoupper(mb_substr($name, 0, 2)),
            'bg_color' => '#fde8e8', 'text_color' => '#b91c1c', 'tracking_url_template' => 'https://rastreo.test/?guia=',
            'phone' => '800 000 0000', 'is_active' => true,
        ], $attrs));
    }

    protected function customer(): Customer
    {
        return Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana-' . uniqid() . '@example.com', 'phone' => '5511112222', 'company' => 'ACME', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'admin']);
    }

    protected function salesOrder(User $u, string $number = 'PED-TEST-1'): SalesOrder
    {
        return SalesOrder::create(['order_number' => $number, 'customer_id' => $this->customer()->id, 'status' => 'pendiente', 'created_by_user_id' => $u->id]);
    }

    protected function b2bShipment(User $u, array $attrs = []): Shipment
    {
        $order = $this->salesOrder($u, 'REQ-' . uniqid());
        $s = Shipment::create(array_merge([
            'shippable_type' => 'sales_order', 'shippable_id' => $order->id, 'order_number_ref' => $order->order_number,
            'customer_id' => $order->customer_id, 'recipient_name' => 'Ing. Ramón Aguilar', 'recipient_company' => 'Hotel Costa Azul',
            'recipient_email' => 'mantenimiento@costaazul.mx', 'delivery_address' => 'Blvd. Kukulcán km 9.5, Cancún',
            'guia' => 'CAS-771204', 'status' => 'preparando', 'fecha_envio' => '2026-12-08', 'eta' => '2026-12-11',
            'bultos' => 6, 'peso' => 140, 'costo' => 2380, 'created_by_user_id' => $u->id,
        ], $attrs));
        ShipmentStatusLog::create(['shipment_id' => $s->id, 'from_status' => null, 'to_status' => $s->status, 'note' => 'Envío registrado', 'changed_by_user_id' => $u->id]);

        return $s;
    }

    protected function storeShipment(User $u, array $attrs = []): Shipment
    {
        $order = StoreOrder::unguarded(fn () => StoreOrder::create([
            'order_number' => 'ORD-' . random_int(10000, 99999), 'contact_name' => 'Fernando Ortiz', 'contact_email' => 'f.ortiz@correo.mx', 'contact_phone' => '555',
            'shipping_address_line1' => 'Calle 60', 'shipping_city' => 'Mérida', 'shipping_state' => 'Yuc.', 'shipping_postal_code' => '97000',
            'subtotal' => 100, 'tax_total' => 16, 'total' => 116, 'status' => 'pagado',
        ]));

        return Shipment::create(array_merge([
            'store_order_id' => $order->id, 'guia' => '7712 4490 2201', 'status' => 'enviado', 'fecha_envio' => '2026-12-02',
            'bultos' => 1, 'created_by_user_id' => $u->id,
        ], $attrs));
    }

    protected function pickup(User $u, array $attrs = []): Pickup
    {
        return app(\App\Services\PickupService::class)->create(array_merge([
            'type' => 'material', 'contact_name' => 'Martha Olvera', 'contact_phone' => '4422158890',
            'address' => 'Calle Hierro 118, Parque Ind. Querétaro', 'scheduled_date' => today()->toDateString(), 'time_window' => '09:00 - 13:00',
        ], $attrs), [['description' => 'Resina catiónica 10 sacos', 'quantity' => 10, 'unit' => 'saco']], $u->id);
    }
}

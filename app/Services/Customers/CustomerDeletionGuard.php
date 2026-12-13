<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Qué impide borrar un cliente y qué pasa con lo que cuelga de él.
 *
 * Lo usan el borrado clásico del panel (ClientManageController::destroy), la app móvil
 * (ClientAdapter::delete) y el diálogo «Dónde se usa» de Clientes v2. Antes solo se revisaban
 * servicios y reportes de servicio: un cliente con cuentas por cobrar, pagos o pedidos viejos
 * (FK RESTRICT) reventaba con un error 500.
 */
class CustomerDeletionGuard
{
    /**
     * Dependencias que bloquean el borrado definitivo.
     *
     * @return list<array{key:string,count:int,label:string}>
     */
    public function blockers(Customer $customer): array
    {
        $out = [];
        $add = function (string $key, int $count, string $label) use (&$out) {
            if ($count > 0) {
                $out[] = ['key' => $key, 'count' => $count, 'label' => $count . ' ' . $label];
            }
        };

        $add('services', $this->count('services', $customer->id), 'orden(es) de servicio');
        $add('service_reports', $this->count('service_reports', $customer->id), 'reporte(s) de servicio');
        $add('receivables', $this->count('receivables', $customer->id), 'cuenta(s) por cobrar');
        $add('payments', $this->count('payments', $customer->id), 'pago(s)');
        $add('orders', $this->count('orders', $customer->id), 'pedido(s) del sistema anterior');

        return $out;
    }

    /**
     * Lo que no impide borrar pero conviene avisar.
     *
     * @return list<array{key:string,count:int,label:string,effect:string}>
     */
    public function warnings(Customer $customer): array
    {
        $out = [];
        $add = function (string $key, int $count, string $label, string $effect) use (&$out) {
            if ($count > 0) {
                $out[] = ['key' => $key, 'count' => $count, 'label' => $label, 'effect' => $effect];
            }
        };

        $id = $customer->id;
        $quotes = $this->count('quotes', $id);
        $orders = $this->count('sales_orders', $id);
        if ($quotes + $orders > 0) {
            $add('quotes', $quotes + $orders, "{$quotes} cotización(es) y {$orders} pedido(s): se conservan, pero quedan sin cliente ligado", 'orphan');
        }
        $add('deals', $this->count('deals', $id), $this->count('deals', $id) . ' negocio(s): se conservan sin cliente ligado', 'orphan');
        $add('store_orders', $this->count('store_orders', $id), $this->count('store_orders', $id) . ' orden(es) de tienda: se conservan sin cliente ligado', 'orphan');
        $portal = $this->count('customer_portal_users', $id);
        $pos = $this->count('customer_purchase_orders', $id);
        if ($portal + $pos > 0) {
            $add('portal', $portal + $pos, "{$portal} usuario(s) del portal, sus roles y {$pos} orden(es) de compra subidas: se borran en cascada (los PDF quedan en el disco)", 'cascade');
        }
        $water = $this->count('water_analysis_reports', $id) + $this->count('monitoring_programs', $id);
        $add('water', $water, 'Análisis químico del agua y monitoreo: se borran en cascada', 'cascade');
        $add('contacts', $this->count('customer_contacts', $id), 'Personas de contacto: se borran', 'cascade');
        $add('addresses', $this->count('customer_addresses', $id), 'Direcciones fiscal y de envío: se borran', 'cascade');

        return $out;
    }

    /** Mensaje de bloqueo con el mismo texto que usaba el panel clásico (ahora con todas las causas). */
    public function blockingMessage(Customer $customer, array $blockers): string
    {
        $name = trim($customer->first_name . ' ' . $customer->last_name);

        return "El cliente {$name} no puede ser eliminado porque tiene "
            . implode(', ', array_column($blockers, 'label')) . ' asignados.';
    }

    /** Borra el cliente y sus direcciones (lo demás cae por las FK de la BD). Revisa bloqueos antes. */
    public function delete(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $customer->customer_addresses()->delete();
            $customer->delete();
        });
    }

    private function count(string $table, int $customerId): int
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'customer_id')) {
            return 0;
        }

        return (int) DB::table($table)->where('customer_id', $customerId)->count();
    }
}

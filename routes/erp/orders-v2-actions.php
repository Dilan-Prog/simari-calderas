<?php

use App\Http\Controllers\Backend\OrdersV2\ActionsController;
use Illuminate\Support\Facades\Route;

// Pedidos v2 · acciones hacia Logística, MRP y Finanzas desde Ver (Crear envío, Crear recolección, MRP, Generar CxC).
// Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php). Cada alta exige además
// el permiso de creación del módulo destino.
Route::prefix('pedidos-v2')->name('orders-v2.')->middleware(['permission:sales-orders', 'sap.orders'])->group(function () {
    Route::get('/{order}/acciones', [ActionsController::class, 'state'])->name('actions')->whereNumber('order');
    Route::post('/{order}/acciones/envio', [ActionsController::class, 'shipment'])->name('actions.shipment')
        ->middleware(['permission:sales-orders,edit', 'permission:shipments,create'])->whereNumber('order');
    Route::post('/{order}/acciones/recoleccion', [ActionsController::class, 'pickup'])->name('actions.pickup')
        ->middleware(['permission:sales-orders,edit', 'permission:pickups,create'])->whereNumber('order');
    Route::post('/{order}/acciones/mrp', [ActionsController::class, 'mrp'])->name('actions.mrp')
        ->middleware(['permission:sales-orders,edit', 'permission:mrp,create'])->whereNumber('order');
    Route::post('/{order}/acciones/cxc', [ActionsController::class, 'receivable'])->name('actions.receivable')
        ->middleware(['permission:sales-orders,edit', 'permission:receivables,create'])->whereNumber('order');
});

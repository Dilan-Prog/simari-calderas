<?php

use App\Http\Controllers\Backend\OrdersV2\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

// Requisiciones v2 — «Crear orden de compra» desde la requisición Aprobada (OrdenCompra-crear.dc.html).
// Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php); mismo grupo que routes/erp/orders-v2.php.
Route::prefix('pedidos-v2')->name('orders-v2.')->middleware(['permission:sales-orders', 'sap.orders'])->group(function () {
    Route::get('/{order}/orden-compra/crear', [PurchaseOrderController::class, 'create'])->name('po.create')
        ->middleware('permission:purchase-orders,create')->whereNumber('order');
    Route::post('/{order}/orden-compra', [PurchaseOrderController::class, 'store'])->name('po.store')
        ->middleware('permission:purchase-orders,create')->whereNumber('order');
});

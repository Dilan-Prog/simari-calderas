<?php

use App\Http\Controllers\Backend\OrdersV2\DeliveryController;
use App\Http\Controllers\Backend\OrdersV2\DocumentController;
use App\Http\Controllers\Backend\OrdersV2\ListController;
use App\Http\Controllers\Backend\OrdersV2\ServiceController;
use App\Http\Controllers\Backend\OrdersV2\StatusController;
use App\Http\Controllers\Backend\OrdersV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Requisiciones (antes Pedidos) — vista SAP (v2). Crear / Editar redirigen: solo nacen de una cotización aceptada.
// Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php).
// Interruptor ui.sap_orders + módulo orders-v2 (middleware sap.orders); permisos de datos = sales-orders.
Route::prefix('pedidos-v2')->name('orders-v2.')->middleware(['permission:sales-orders', 'sap.orders'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z-]+');
    Route::post('/aprobar', [ListController::class, 'approveMany'])->name('approve-many')->middleware('permission:sales-orders,edit');

    Route::get('/crear', [DocumentController::class, 'create'])->name('create')->middleware('permission:sales-orders,create');
    Route::get('/desde-cotizacion/{quote}', [DocumentController::class, 'fromQuote'])->name('from-quote')->middleware('permission:sales-orders,create')->whereNumber('quote');
    Route::post('/', [DocumentController::class, 'store'])->name('store')->middleware('permission:sales-orders,create');
    Route::get('/{order}/editar', [DocumentController::class, 'edit'])->name('edit')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::put('/{order}', [DocumentController::class, 'update'])->name('update')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::get('/{order}', [DocumentController::class, 'show'])->name('show')->whereNumber('order');
    Route::post('/{order}/partidas/{item}/entrega', [DeliveryController::class, 'store'])->name('delivery')->middleware('permission:sales-orders,edit')->whereNumber('order')->whereNumber('item');
    Route::post('/{order}/entregas', [DeliveryController::class, 'storeMany'])->name('deliveries')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::post('/{order}/estado', [StatusController::class, 'update'])->name('status')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::post('/{order}/aprobar', [StatusController::class, 'approve'])->name('approve')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::post('/{order}/rechazar', [StatusController::class, 'reject'])->name('reject')->middleware('permission:sales-orders,edit')->whereNumber('order');
    Route::post('/{order}/servicio', [ServiceController::class, 'store'])->name('service')->middleware('permission:sales-orders,edit')->whereNumber('order');
});

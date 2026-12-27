<?php

use App\Http\Controllers\Backend\OrderEmailsV2\FichaController as EmailFichaController;
use App\Http\Controllers\Backend\OrderEmailsV2\ListController as EmailListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\StoreOrdersV2\ExportController;
use App\Http\Controllers\Backend\StoreOrdersV2\FichaController;
use App\Http\Controllers\Backend\StoreOrdersV2\ListController;
use Illuminate\Support\Facades\Route;

// Órdenes de la tienda (Ecommerce › Órdenes, aprobado el 26 dic 2026). No confundir con orders-v2 (Requisiciones B2B).
// Hereda /admin y el middleware admin. La constancia fiscal se descarga por su ruta de siempre (admin.orders.tax-certificate).
Route::prefix('ordenes-v2')->name('store-orders-v2.')->middleware(['permission:orders'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ExportController::class, 'export'])->name('export');
    Route::post('/estatus', [ListController::class, 'status'])->name('status')->middleware('permission:orders,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::get('/{order}', [FichaController::class, 'show'])->name('show')->whereNumber('order');
    Route::get('/{order}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('order')->middleware('permission:orders,edit');
    Route::put('/{order}', [FichaController::class, 'update'])->name('update')->whereNumber('order')->middleware('permission:orders,edit');
});

// Correos de pedidos (hija de Órdenes, mismo permiso). {event} = posición fija del evento (OrderEmailsV2\EventCatalog::IDS).
Route::prefix('correos-de-pedidos-v2')->name('order-emails-v2.')->middleware(['permission:orders'])->group(function () {
    Route::get('/', [EmailListController::class, 'index'])->name('index');
    Route::get('/datos', [EmailListController::class, 'data'])->name('data');
    Route::post('/lote', [EmailListController::class, 'bulk'])->name('bulk')->middleware('permission:orders,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/envios/{email}/reenviar', [EmailFichaController::class, 'resend'])->name('resend')->whereNumber('email')->middleware(['permission:orders,edit', 'throttle:10,1']);
    Route::get('/{event}', [EmailFichaController::class, 'show'])->name('show')->whereNumber('event');
    Route::get('/{event}/editar', [EmailFichaController::class, 'edit'])->name('edit')->whereNumber('event')->middleware('permission:orders,edit');
    Route::put('/{event}', [EmailFichaController::class, 'update'])->name('update')->whereNumber('event')->middleware('permission:orders,edit');
    Route::match(['get', 'post'], '/{event}/vista-previa', [EmailFichaController::class, 'preview'])->name('preview')->whereNumber('event');
    Route::post('/{event}/prueba', [EmailFichaController::class, 'test'])->name('test')->whereNumber('event')->middleware(['permission:orders,edit', 'throttle:10,1']);
});

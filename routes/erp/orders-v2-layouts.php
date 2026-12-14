<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Pedidos v2 — layouts (variantes guardadas) de la hoja. Mismo controlador que Productos/Cotizaciones v2.
// La clave de hoja queda fija por la ruta (defaults grid=orders-v2; GridLayoutController::gridKey la prefiere al input).
// Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php).
Route::prefix('pedidos-v2/layouts')->name('orders-v2.layouts.')->middleware(['permission:sales-orders', 'sap.orders'])->group(function () {
    Route::get('/', [GridLayoutController::class, 'index'])->name('index')->defaults('grid', 'orders-v2');
    Route::post('/', [GridLayoutController::class, 'store'])->name('store')->defaults('grid', 'orders-v2');
    Route::put('/{layout}', [GridLayoutController::class, 'update'])->name('update')->whereNumber('layout')->defaults('grid', 'orders-v2');
    Route::delete('/{layout}', [GridLayoutController::class, 'destroy'])->name('destroy')->whereNumber('layout')->defaults('grid', 'orders-v2');
});

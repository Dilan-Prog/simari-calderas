<?php

use App\Http\Controllers\Backend\AbandonedCartsV2\DismissController;
use App\Http\Controllers\Backend\AbandonedCartsV2\FichaController;
use App\Http\Controllers\Backend\AbandonedCartsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Carritos abandonados (Ecommerce › Carritos Abandonados). Hereda /admin y el middleware admin. Los carritos nacen en la
// tienda: aquí solo se ven y se descartan, con el mismo permiso que la pantalla clásica (abandoned-carts, editar).
Route::prefix('carritos-abandonados-v2')->name('abandoned-carts-v2.')->middleware(['permission:abandoned-carts'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/descartar', [DismissController::class, 'dismiss'])->name('dismiss')->middleware('permission:abandoned-carts,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::get('/{cart}', [FichaController::class, 'show'])->name('show')->whereNumber('cart');
});

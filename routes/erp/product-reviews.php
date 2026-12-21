<?php

use App\Http\Controllers\Backend\ProductReviewsV2\FichaController;
use App\Http\Controllers\Backend\ProductReviewsV2\ListController;
use App\Http\Controllers\Backend\ProductReviewsV2\RequestController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Reseñas de productos (Ecommerce › Reseñas de productos, 21 dic 2026): opiniones con compra verificada que llegan por el
// enlace del pedido (/r/{token}) o desde «Mis compras» de la cuenta. Nada se publica sin aprobación. Hereda /admin y admin.
// Mismo permiso que Productos: ver con products; aprobar, rechazar, ocultar y responder con products,edit.
Route::prefix('resenas-productos')->name('product-reviews.')->middleware(['permission:products'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:products,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::get('/{review}', [FichaController::class, 'show'])->name('show')->whereNumber('review');
    Route::post('/{review}/moderar', [FichaController::class, 'moderate'])->name('moderate')->whereNumber('review')->middleware('permission:products,edit');
});

// «Pedir reseña» desde el pedido: Ecommerce › Órdenes (store, permiso orders,edit) o Ventas › Requisiciones (sales,
// permiso sales-orders,edit). El permiso se revisa en el controlador según el tipo de pedido.
Route::prefix('resenas-productos/pedir')->name('product-reviews.request.')->group(function () {
    Route::get('/{type}/{order}', [RequestController::class, 'prepare'])->name('prepare')->whereIn('type', ['store', 'sales'])->whereNumber('order');
    Route::post('/{type}/{order}', [RequestController::class, 'store'])->name('store')->whereIn('type', ['store', 'sales'])->whereNumber('order');
});

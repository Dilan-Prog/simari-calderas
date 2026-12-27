<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ServiceReviewsV2\DeleteController;
use App\Http\Controllers\Backend\ServiceReviewsV2\FichaController;
use App\Http\Controllers\Backend\ServiceReviewsV2\ListController;
use Illuminate\Support\Facades\Route;

// Reseñas de las páginas de servicio (Ecommerce › Páginas de Servicio › Reseñas). Hereda /admin y el middleware admin.
Route::prefix('servicios-web-resenas-v2')->name('service-reviews-v2.')->middleware(['permission:service-pages'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:service-pages,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:service-pages,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:service-pages,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:service-pages,create');
    Route::get('/{review}', [FichaController::class, 'show'])->name('show')->whereNumber('review');
    Route::get('/{review}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('review')->middleware('permission:service-pages,edit');
    Route::put('/{review}', [FichaController::class, 'update'])->name('update')->whereNumber('review')->middleware('permission:service-pages,edit');
});

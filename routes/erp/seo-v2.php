<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\SeoV2\FichaController;
use App\Http\Controllers\Backend\SeoV2\ListController;
use Illuminate\Support\Facades\Route;

// SEO Global (Ecommerce › SEO Global): ajustes SEO de todo el sitio, guardados en settings «seo.*» y aplicados por
// App\Support\Seo. Hereda /admin y admin. Mismo permiso que Integraciones: ver con settings, cambiar con settings,edit.
Route::prefix('seo-v2')->name('seo-v2.')->middleware(['permission:settings'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ListController::class, 'export'])->name('export');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:settings,edit');

    Route::get('/{item}', [FichaController::class, 'show'])->name('show')->whereNumber('item');
    Route::get('/{item}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('item')->middleware('permission:settings,edit');
    Route::put('/{item}', [FichaController::class, 'update'])->name('update')->whereNumber('item')->middleware('permission:settings,edit');
});

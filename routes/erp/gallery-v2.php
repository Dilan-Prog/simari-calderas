<?php

use App\Http\Controllers\Backend\GalleryV2\DeleteController;
use App\Http\Controllers\Backend\GalleryV2\FichaController;
use App\Http\Controllers\Backend\GalleryV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Galería de imágenes (Ecommerce › Galería, aprobado el 26 dic 2026). Hereda /admin y el middleware admin. Los duplicados
// siguen en su pantalla de siempre (admin.gallery.index?tab=duplicados y admin.gallery.duplicates.*).
Route::prefix('galeria-v2')->name('gallery-v2.')->middleware(['permission:gallery'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/detalle', [ListController::class, 'detail'])->name('detail');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:gallery,delete');

    Route::get('/subir', [FichaController::class, 'create'])->name('create')->middleware('permission:gallery,create');
    Route::post('/subir', [FichaController::class, 'store'])->name('store')->middleware('permission:gallery,create');
    Route::get('/{image}', [FichaController::class, 'show'])->name('show')->whereNumber('image');
});

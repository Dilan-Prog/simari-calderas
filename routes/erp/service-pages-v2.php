<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ServicePagesV2\DeleteController;
use App\Http\Controllers\Backend\ServicePagesV2\FichaController;
use App\Http\Controllers\Backend\ServicePagesV2\ListController;
use App\Http\Controllers\Backend\ServicePagesV2\ReviewsController;
use Illuminate\Support\Facades\Route;

// Páginas de servicio del sitio (Ecommerce › Páginas de Servicio). Hereda /admin y el middleware admin. El editor en vivo
// sigue en su ruta de siempre (admin.service-pages.live-editor).
Route::prefix('servicios-web-v2')->name('service-pages-v2.')->middleware(['permission:service-pages'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:service-pages,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies')->middleware('permission:service-pages,delete');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:service-pages,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:service-pages,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:service-pages,create');
    Route::get('/{servicePage}', [FichaController::class, 'show'])->name('show')->whereNumber('servicePage');
    Route::get('/{servicePage}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('servicePage')->middleware('permission:service-pages,edit');
    Route::put('/{servicePage}', [FichaController::class, 'update'])->name('update')->whereNumber('servicePage')->middleware('permission:service-pages,edit');

    // Pestaña «Rating y reseñas»: se guarda al momento, en Ver y en Editar.
    Route::prefix('{servicePage}/resenas')->name('reviews.')->whereNumber('servicePage')->group(function () {
        Route::get('/', [ReviewsController::class, 'index'])->name('index');
        Route::middleware('permission:service-pages,edit')->group(function () {
            Route::get('/disponibles', [ReviewsController::class, 'available'])->name('available');
            Route::post('/asociar', [ReviewsController::class, 'attach'])->name('attach');
            Route::post('/quitar', [ReviewsController::class, 'detach'])->name('detach');
            Route::post('/visibilidad', [ReviewsController::class, 'visibility'])->name('visibility');
            Route::post('/orden', [ReviewsController::class, 'reorder'])->name('reorder');
        });
    });
});

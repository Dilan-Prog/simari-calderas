<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\RedirectsV2\DeleteController;
use App\Http\Controllers\Backend\RedirectsV2\FichaController;
use App\Http\Controllers\Backend\RedirectsV2\ListController;
use Illuminate\Support\Facades\Route;

// Redirecciones 301 (Ecommerce › Redirecciones, 20 dic 2026): URLs viejas que mandan a la nueva (tabla redirects; las
// crea solo el cambio de slug de productos y categorías, y aquí se ven, crean, editan y eliminan). Hereda /admin y admin.
// Mismo permiso que Productos: ver con products; crear, editar y eliminar con su acción.
Route::prefix('redirecciones-v2')->name('redirects-v2.')->middleware(['permission:products'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:products,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:products,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:products,create');
    Route::get('/{redirect}', [FichaController::class, 'show'])->name('show')->whereNumber('redirect');
    Route::get('/{redirect}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('redirect')->middleware('permission:products,edit');
    Route::put('/{redirect}', [FichaController::class, 'update'])->name('update')->whereNumber('redirect')->middleware('permission:products,edit');
});

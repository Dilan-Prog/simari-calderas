<?php

use App\Http\Controllers\Backend\CarriersV2\DeleteController;
use App\Http\Controllers\Backend\CarriersV2\FichaController;
use App\Http\Controllers\Backend\CarriersV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Paqueterías — vista SAP (v2), Logistica-carriers.dc.html. Hereda prefijo /admin y nombre admin.
// Mismo permiso que el catálogo clásico (admin.deliveries.*, permiso carriers). {carrier} = modelo Delivery (tabla carriers).
Route::prefix('paqueterias-v2')->name('carriers-v2.')->middleware(['permission:carriers'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:carriers,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:carriers,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:carriers,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:carriers,create');
    Route::get('/{carrier}', [FichaController::class, 'show'])->name('show')->whereNumber('carrier');
    Route::get('/{carrier}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('carrier')->middleware('permission:carriers,edit');
    Route::put('/{carrier}', [FichaController::class, 'update'])->name('update')->whereNumber('carrier')->middleware('permission:carriers,edit');
});

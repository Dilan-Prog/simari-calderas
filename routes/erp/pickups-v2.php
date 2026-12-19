<?php

use App\Http\Controllers\Backend\PickupsV2\DeleteController;
use App\Http\Controllers\Backend\PickupsV2\FichaController;
use App\Http\Controllers\Backend\PickupsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Recolecciones — vista SAP (v2), Logistica-pickups.dc.html. Hereda prefijo /admin y nombre admin.
// Mismo permiso que el listado clásico (pickups). Ruta del día, captura móvil y «Cargar partidas» reutilizan las clásicas.
Route::prefix('recolecciones-v2')->name('pickups-v2.')->middleware(['permission:pickups'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/estatus', [ListController::class, 'status'])->name('status')->middleware('permission:pickups,edit');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:pickups,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:pickups,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:pickups,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:pickups,create');
    Route::get('/{pickup}', [FichaController::class, 'show'])->name('show')->whereNumber('pickup');
    Route::get('/{pickup}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('pickup')->middleware('permission:pickups,edit');
    Route::put('/{pickup}', [FichaController::class, 'update'])->name('update')->whereNumber('pickup')->middleware('permission:pickups,edit');
    Route::post('/{pickup}/evidencias', [FichaController::class, 'storeEvidence'])->name('evidences.store')->whereNumber('pickup')->middleware('permission:pickups,edit');
    Route::delete('/{pickup}/evidencias/{evidence}', [FichaController::class, 'destroyEvidence'])->name('evidences.destroy')->whereNumber('pickup')->whereNumber('evidence')->middleware('permission:pickups,delete');
});

<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\TasksV2\BulkController;
use App\Http\Controllers\Backend\TasksV2\ExportController;
use App\Http\Controllers\Backend\TasksV2\ListController;
use Illuminate\Support\Facades\Route;

// Tareas — vista SAP (v2): Vista general (hoja ALV y Tablero por estado), chips rápidos, acciones en lote y Exportar.
// Hereda prefijo /admin, nombre admin. y web+auth. Tareas clásico no tiene permiso propio: basta sap.tasks.
Route::prefix('tareas-v2')->name('tasks-v2.')->middleware(['sap.tasks'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [BulkController::class, 'run'])->name('bulk');
    Route::post('/exportar', [ExportController::class, 'export'])->name('export');
    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');

    // Disposiciones de la hoja: tabla compartida sap_grid_layouts con grid=tasks-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');
});

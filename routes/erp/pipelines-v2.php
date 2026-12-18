<?php

use App\Http\Controllers\Backend\PipelinesV2\DeleteController;
use App\Http\Controllers\Backend\PipelinesV2\FichaController;
use App\Http\Controllers\Backend\PipelinesV2\ListController;
use App\Http\Controllers\Backend\PipelinesV2\ValueHelpController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Pipelines — vista SAP (v2), VentasCRM-pipeline.dc.html. Hereda prefijo /admin y nombre admin.
// Contrato: side-session-notes/contratos-negocios-pipelines-sap.md (agente PIPE). {pipeline} siempre numérico.
Route::prefix('pipelines-v2')->name('pipelines-v2.')->middleware(['permission:pipeline', 'sap.deals:pipelines'])->group(function () {
    // Vista general (hoja ALV)
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:pipeline,edit');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:pipeline,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=pipelines-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ayudas de valores F4: channels, kinds, fields, pipelines, stages, templates.
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z]+');

    // Ficha
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:pipeline,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:pipeline,create');
    Route::get('/{pipeline}', [FichaController::class, 'show'])->name('show')->whereNumber('pipeline');
    Route::get('/{pipeline}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('pipeline')->middleware('permission:pipeline,edit');
    Route::put('/{pipeline}', [FichaController::class, 'update'])->name('update')->whereNumber('pipeline')->middleware('permission:pipeline,edit');
    Route::get('/{pipeline}/historial', [FichaController::class, 'history'])->name('history')->whereNumber('pipeline');

    // Menú de la fila
    Route::post('/{pipeline}/duplicar', [ListController::class, 'duplicate'])->name('duplicate')->whereNumber('pipeline')->middleware('permission:pipeline,create');
    Route::post('/{pipeline}/predeterminado', [ListController::class, 'setDefault'])->name('default')->whereNumber('pipeline')->middleware('permission:pipeline,edit');

    // Eliminar (diálogo con dependencias y «Mover negocios a»)
    Route::get('/{pipeline}/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies')->whereNumber('pipeline');
    Route::delete('/{pipeline}', [DeleteController::class, 'destroy'])->name('destroy')->whereNumber('pipeline')->middleware('permission:pipeline,delete');
});

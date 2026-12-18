<?php

use App\Http\Controllers\Backend\DealsV2\ActionsController;
use App\Http\Controllers\Backend\DealsV2\ListController;
use Illuminate\Support\Facades\Route;

// Negocios — vista SAP (v2): Vista general (Kanban / Lista / Pronóstico) y sus acciones.
// Hereda prefijo /admin y nombre admin. Contrato: side-session-notes/contratos-negocios-pipelines-sap.md.
// {deal} siempre numérico (la ficha declara /{deal} bajo el mismo prefijo).
Route::prefix('negocios-v2')->name('deals-v2.')->middleware(['permission:deals', 'sap.deals'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/{deal}/resumen', [ListController::class, 'summary'])->whereNumber('deal')->name('summary');

    Route::middleware('permission:deals,edit')->group(function () {
        Route::post('/{deal}/mover-etapa', [ActionsController::class, 'move'])->whereNumber('deal')->name('move');
        Route::post('/cerrar', [ActionsController::class, 'close'])->name('close');
        Route::post('/lote', [ActionsController::class, 'bulk'])->name('bulk');
    });
});

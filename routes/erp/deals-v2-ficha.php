<?php

use App\Http\Controllers\Backend\DealsV2\FichaController;
use App\Http\Controllers\Backend\DealsV2\TaskController;
use App\Http\Controllers\Backend\DealsV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Negocios — vista SAP (v2): Ficha Ver / Crear / Editar, ayuda F4 y «Agendar tarea». Hereda prefijo /admin y
// nombre admin. Guardar pasa por DealService con los mismos campos que el DealController clásico.
Route::prefix('negocios-v2')->name('deals-v2.')->middleware(['permission:deals', 'sap.deals'])->group(function () {
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:deals,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:deals,create');
    Route::get('/{deal}', [FichaController::class, 'show'])->name('show')->whereNumber('deal');
    Route::get('/{deal}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('deal')->middleware('permission:deals,edit');
    Route::put('/{deal}', [FichaController::class, 'update'])->name('update')->whereNumber('deal')->middleware('permission:deals,edit');

    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z\-]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z\-]+');

    Route::post('/{deal}/tareas', [TaskController::class, 'store'])->name('tasks.store')->whereNumber('deal')->middleware('permission:deals,edit');
    Route::post('/tareas/{task}/completar', [TaskController::class, 'toggle'])->name('tasks.toggle')->whereNumber('task');
});

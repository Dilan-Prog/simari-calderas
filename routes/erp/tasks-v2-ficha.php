<?php

use App\Http\Controllers\Backend\TasksV2\ActionsController;
use App\Http\Controllers\Backend\TasksV2\FichaController;
use App\Http\Controllers\Backend\TasksV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Tareas — vista SAP (v2): Ficha Ver / Crear / Editar (pestañas Resumen, Notas, Relacionado, Registro),
// acciones de una tarea (Completar, Reabrir, Reasignar, Posponer, Nota, Eliminar con Deshacer) y ayudas F4.
Route::prefix('tareas-v2')->name('tasks-v2.')->middleware(['sap.tasks'])->group(function () {
    Route::get('/crear', [FichaController::class, 'create'])->name('create');
    Route::post('/', [FichaController::class, 'store'])->name('store');
    Route::get('/{task}', [FichaController::class, 'show'])->name('show')->whereNumber('task')->withTrashed();
    Route::get('/{task}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('task');
    Route::put('/{task}', [FichaController::class, 'update'])->name('update')->whereNumber('task');

    Route::post('/{task}/completar', [ActionsController::class, 'complete'])->name('complete')->whereNumber('task');
    Route::post('/{task}/reabrir', [ActionsController::class, 'reopen'])->name('reopen')->whereNumber('task');
    Route::post('/{task}/reasignar', [ActionsController::class, 'reassign'])->name('reassign')->whereNumber('task');
    Route::post('/{task}/posponer', [ActionsController::class, 'postpone'])->name('postpone')->whereNumber('task');
    Route::post('/{task}/notas', [ActionsController::class, 'note'])->name('notes.store')->whereNumber('task');
    Route::get('/{task}/dependencias', [ActionsController::class, 'dependencies'])->name('dependencies')->whereNumber('task');
    Route::delete('/{task}', [ActionsController::class, 'destroy'])->name('destroy')->whereNumber('task');
    Route::post('/{task}/restaurar', [ActionsController::class, 'restore'])->name('restore')->whereNumber('task')->withTrashed();

    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z\-]+');
});

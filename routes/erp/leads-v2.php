<?php

use App\Http\Controllers\Backend\LeadsV2\DeleteController;
use App\Http\Controllers\Backend\LeadsV2\FichaController;
use App\Http\Controllers\Backend\LeadsV2\ListController;
use App\Http\Controllers\Backend\LeadsV2\ValueHelpController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Bandeja de leads — vista SAP (v2), VentasCRM-leads-inbox.dc.html (agente LIST). Hereda prefijo /admin y nombre admin.
// Contrato: side-session-notes/contratos-leads-embudo-sap.md. {lead} siempre numérico. Permisos de datos iguales a la
// pantalla clásica admin.leads-inbox.* (leads-inbox view / create / edit). Aquí NO van /bandeja/{box} (INBOX) ni
// /respuestas-rapidas* (RR).
Route::prefix('leads-v2')->name('leads-v2.')->middleware(['permission:leads-inbox', 'sap.leads'])->group(function () {
    // Vista general (hoja ALV)
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:leads-inbox,edit');

    // Acciones en lote reales: Tomar lead, Asignar responsable, Cerrar conversación, Agregar etiqueta.
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:leads-inbox,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=leads-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ayudas de valores F4: owners, tags, sources, statuses.
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z]+');

    // Eliminar = cerrar la conversación (M.eliminar.modo 'desactivar'): revisar, aplicar y deshacer (reabrir). En lote.
    Route::get('/eliminar/revisar', [DeleteController::class, 'check'])->name('delete.check');
    Route::post('/eliminar', [DeleteController::class, 'apply'])->name('delete.apply')->middleware('permission:leads-inbox,edit');
    Route::post('/eliminar/deshacer', [DeleteController::class, 'undo'])->name('delete.undo')->middleware('permission:leads-inbox,edit');

    // Ficha (Crear acepta ?inbox=correo|entrada; Ver y Editar lo conservan en sus URLs)
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:leads-inbox,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:leads-inbox,create');
    Route::get('/{lead}', [FichaController::class, 'show'])->name('show')->whereNumber('lead');
    Route::get('/{lead}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('lead')->middleware('permission:leads-inbox,edit');
    Route::put('/{lead}', [FichaController::class, 'update'])->name('update')->whereNumber('lead')->middleware('permission:leads-inbox,edit');

    // Menú de la fila / ficha: Tomar lead, Convertir a negocio y nota interna (mismos servicios que la bandeja clásica)
    Route::post('/{lead}/tomar', [ListController::class, 'take'])->name('take')->whereNumber('lead')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/negocio', [FichaController::class, 'convert'])->name('convert')->whereNumber('lead')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/nota', [FichaController::class, 'note'])->name('note')->whereNumber('lead')->middleware('permission:leads-inbox,create');
});

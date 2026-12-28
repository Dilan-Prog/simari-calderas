<?php

use App\Http\Controllers\Backend\AudiencesV2\ContactController;
use App\Http\Controllers\Backend\AudiencesV2\DeleteController;
use App\Http\Controllers\Backend\AudiencesV2\FichaController;
use App\Http\Controllers\Backend\AudiencesV2\ListController;
use App\Http\Controllers\Backend\AudiencesV2\MembersController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Audiencias — vista SAP (v2), Comunicacion-audiences.dc.html (agente AUD). Hereda prefijo /admin y nombre admin.
// Lectura con audiences (ver); crear / editar / eliminar con audiences,create|edit|delete como la pantalla clásica
// (admin.audiences.*). Exportar CSV / Customer Match va a las rutas clásicas. {audience} siempre numérico.
Route::prefix('audiencias-v2')->name('audiences-v2.')
    ->middleware(['permission:audiences', 'sap.audiences'])->group(function () {
        // Vista general (hoja ALV)
        Route::get('/', [ListController::class, 'index'])->name('index');
        Route::get('/datos', [ListController::class, 'data'])->name('data');
        Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:audiences,edit');
        Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:audiences,edit');

        // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=audiences-v2 (el JS la manda).
        Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
        Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
        Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
        Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

        // Vista previa de las reglas (conteo, desglose por bandeja y primeros miembros)
        Route::post('/vista-previa', [FichaController::class, 'preview'])->name('preview');

        // Ayuda de búsqueda F4 «Agregar desde Inbox…»: leads del Inbox de entrada y del Inbox de correo
        Route::get('/leads-f4', [MembersController::class, 'valueHelp'])->name('leads-f4')->middleware('permission:audiences,edit');

        // Tarjeta «Audiencias» de la ficha del cliente y del lead
        Route::post('/contacto/nueva', [ContactController::class, 'create'])->name('contact.create')->middleware('permission:audiences,create');
        Route::prefix('/contacto/{type}/{id}')->whereIn('type', ['cliente', 'lead'])->whereNumber('id')->name('contact.')->group(function () {
            Route::get('/', [ContactController::class, 'index'])->name('index');
            Route::get('/opciones', [ContactController::class, 'options'])->name('options')->middleware('permission:audiences,edit');
            Route::post('/', [ContactController::class, 'add'])->name('add')->middleware('permission:audiences,edit');
            Route::delete('/{audience}', [ContactController::class, 'remove'])->name('remove')->whereNumber('audience')->middleware('permission:audiences,edit');
        });

        // Eliminar (definitivo, sin papelera) con «Dónde se usa» y confirmar escribiendo el nombre
        Route::get('/eliminar/revisar', [DeleteController::class, 'check'])->name('delete.check');
        Route::post('/eliminar', [DeleteController::class, 'apply'])->name('delete.apply')->middleware('permission:audiences,delete');

        // Ficha
        Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:audiences,create');
        Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:audiences,create');
        Route::get('/{audience}', [FichaController::class, 'show'])->name('show')->whereNumber('audience');
        Route::get('/{audience}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('audience')->middleware('permission:audiences,edit');
        Route::put('/{audience}', [FichaController::class, 'update'])->name('update')->whereNumber('audience')->middleware('permission:audiences,edit');

        // Miembros: la tabla de la ficha y, en las personalizadas, agregar / quitar a mano
        Route::get('/{audience}/miembros', [MembersController::class, 'index'])->name('members')->whereNumber('audience');
        Route::post('/{audience}/miembros', [MembersController::class, 'add'])->name('members.add')->whereNumber('audience')->middleware('permission:audiences,edit');
        Route::post('/{audience}/miembros/quitar', [MembersController::class, 'remove'])->name('members.remove')->whereNumber('audience')->middleware('permission:audiences,edit');

        // Sincronizar con la lista de correo (reusa AudienceController::syncEmailList y responde JSON)
        Route::post('/{audience}/sincronizar', [ListController::class, 'sync'])->name('sync')->whereNumber('audience')->middleware('permission:audiences,edit');
    });

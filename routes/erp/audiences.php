<?php

use App\Http\Controllers\Backend\AudienceController;
use Illuminate\Support\Facades\Route;

// Audiencias (segmentos dinámicos de leads y clientes por reglas). Se carga dentro del grupo admin
// (prefijo admin/, nombres admin.*). Permiso 'audiences': ver / create / edit / delete.
Route::prefix('audiencias')->name('audiences.')->middleware('permission:audiences')->controller(AudienceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/vista-previa', 'preview')->name('preview');

    Route::get('/nueva', 'create')->name('create')->middleware('permission:audiences,create');
    Route::post('/', 'store')->name('store')->middleware('permission:audiences,create');

    Route::get('/{audience}', 'show')->whereNumber('audience')->name('show');
    Route::get('/{audience}/exportar', 'exportFull')->whereNumber('audience')->name('export');
    Route::get('/{audience}/exportar/customer-match', 'exportCustomerMatch')->whereNumber('audience')->name('export-match');

    Route::get('/{audience}/editar', 'edit')->whereNumber('audience')->name('edit')->middleware('permission:audiences,edit');
    Route::put('/{audience}', 'update')->whereNumber('audience')->name('update')->middleware('permission:audiences,edit');
    Route::post('/{audience}/sincronizar-lista', 'syncEmailList')->whereNumber('audience')->name('sync-list')->middleware('permission:audiences,edit');

    Route::delete('/{audience}', 'destroy')->whereNumber('audience')->name('destroy')->middleware('permission:audiences,delete');
});

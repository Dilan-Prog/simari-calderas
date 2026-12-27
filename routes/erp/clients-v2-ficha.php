<?php

use App\Http\Controllers\Backend\ClientsV2\ContactController;
use App\Http\Controllers\Backend\ClientsV2\FichaController;
use App\Http\Controllers\Backend\ClientsV2\LogoController;
use App\Http\Controllers\Backend\ClientsV2\PortalUserController;
use Illuminate\Support\Facades\Route;

// Clientes — vista SAP (v2): Ficha Ver / Editar / Crear. Hereda prefijo /admin y nombre admin.
// {customer} y {contact} siempre numéricos (el listado declara rutas bajo el mismo prefijo).
Route::prefix('clientes-v2')->name('clients-v2.')->middleware(['permission:clients', 'sap.clients'])->group(function () {
    Route::get('/nuevo', [FichaController::class, 'create'])->name('create')->middleware('permission:clients,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:clients,create');
    Route::get('/{customer}', [FichaController::class, 'show'])->name('show')->whereNumber('customer');
    Route::put('/{customer}', [FichaController::class, 'update'])->name('update')->whereNumber('customer')->middleware('permission:clients,edit');

    // Contactos (pestaña Contactos, modo Editar).
    Route::middleware('permission:clients,edit')->group(function () {
        Route::post('/{customer}/contactos', [ContactController::class, 'store'])->name('contacts.store')->whereNumber('customer');
        Route::put('/{customer}/contactos/{contact}', [ContactController::class, 'update'])->name('contacts.update')->whereNumber(['customer', 'contact']);
        Route::delete('/{customer}/contactos/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy')->whereNumber(['customer', 'contact']);
        Route::post('/{customer}/contactos/{contact}/principal', [ContactController::class, 'setPrimary'])->name('contacts.primary')->whereNumber(['customer', 'contact']);

        // Logo del cliente (cuadro del encabezado, modo Editar).
        Route::post('/{customer}/logo', [LogoController::class, 'store'])->name('logo.store')->whereNumber('customer');
        Route::delete('/{customer}/logo', [LogoController::class, 'destroy'])->name('logo.destroy')->whereNumber('customer');

        // Portal: «+ Nuevo usuario» (activar, contraseña y eliminar usan las rutas existentes admin.clients.portal-users.*).
        Route::post('/{customer}/usuarios-portal', [PortalUserController::class, 'store'])->name('portal-users.store')->whereNumber('customer');
    });
});

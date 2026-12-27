<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\QuotesV2\DeleteController;
use App\Http\Controllers\Backend\QuotesV2\DocumentController;
use App\Http\Controllers\Backend\QuotesV2\EmailController;
use App\Http\Controllers\Backend\QuotesV2\ListController;
use App\Http\Controllers\Backend\QuotesV2\PaymentTermController;
use App\Http\Controllers\Backend\QuotesV2\QuoteOriginController;
use App\Http\Controllers\Backend\QuotesV2\QuoteAddressController;
use App\Http\Controllers\Backend\QuotesV2\ServiceTypeController;
use App\Http\Controllers\Backend\QuotesV2\ValueHelpController;
use App\Http\Controllers\Backend\QuotesV2\WarrantyController;
use Illuminate\Support\Facades\Route;

// Cotizaciones — vista SAP (v2). Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php).
// Interruptor ui.sap_quotes + módulo quotes-v2 (middleware sap.quotes); permisos de datos = quotes.
// Guardar, enviar, PDF y cambiar estatus usan las rutas clásicas admin.quotes.* (JSON con Accept: application/json).
// Ver la nota de la bóveda 69-Cotizaciones-SAP-Integracion.
Route::prefix('cotizaciones-v2')->name('quotes-v2.')->middleware(['permission:quotes', 'sap.quotes'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/celdas', [ListController::class, 'cells'])->name('cells')->middleware('permission:quotes,edit');
    Route::post('/lote/estado', [ListController::class, 'batchStatus'])->name('batch-status')->middleware('permission:quotes,edit');
    Route::post('/lote/pdf', [ListController::class, 'batchPdf'])->name('batch-pdf');
    Route::get('/exportar', [ListController::class, 'export'])->name('export');
    // Panel lateral «Flujo de documentos» de la fila activa (Cotización → Requisición → OC → Entrega → Factura/CxC).
    Route::get('/{quote}/flujo', [ListController::class, 'flow'])->name('flow')->whereNumber('quote');

    // Layouts (variantes) de la hoja: mismo controlador que Productos v2, clave de hoja quotes-v2.
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index')->defaults('grid', 'quotes-v2');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store')->defaults('grid', 'quotes-v2');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout')->defaults('grid', 'quotes-v2');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout')->defaults('grid', 'quotes-v2');

    // Eliminar = Marcar como vencida / Cancelar (Rechazada) con Deshacer.
    Route::post('/eliminar/revisar', [DeleteController::class, 'check'])->name('delete.check')->middleware('permission:quotes,delete');
    Route::post('/eliminar', [DeleteController::class, 'apply'])->name('delete.apply')->middleware('permission:quotes,delete');
    Route::post('/eliminar/deshacer', [DeleteController::class, 'undo'])->name('delete.undo')->middleware('permission:quotes,delete');

    // Ayudas F4 y tipo de servicio.
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z-]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z-]+');
    Route::post('/tipos-servicio', [ServiceTypeController::class, 'store'])->name('service-types.store');
    Route::put('/tipos-servicio/{serviceType}', [ServiceTypeController::class, 'update'])->name('service-types.update')->whereNumber('serviceType');
    Route::post('/tipos-servicio/{serviceType}/activar', [ServiceTypeController::class, 'toggle'])->name('service-types.toggle')->whereNumber('serviceType');
    Route::delete('/tipos-servicio/{serviceType}', [ServiceTypeController::class, 'destroy'])->name('service-types.destroy')->whereNumber('serviceType');
    // Garantías (F4 «Garantía»): {warranty} = texto de la garantía (id de la fila en la ayuda) o su id numérico.
    Route::post('/garantias', [WarrantyController::class, 'store'])->name('warranties.store');
    Route::put('/garantias/{warranty}', [WarrantyController::class, 'update'])->name('warranties.update');
    Route::post('/garantias/{warranty}/activar', [WarrantyController::class, 'toggle'])->name('warranties.toggle');
    Route::delete('/garantias/{warranty}', [WarrantyController::class, 'destroy'])->name('warranties.destroy');
    // Formas de pago (F4 «Forma de pago»): {term} = texto de la forma de pago (id de la fila en la ayuda) o su id numérico.
    Route::post('/formas-pago', [PaymentTermController::class, 'store'])->name('payment-terms.store');
    Route::put('/formas-pago/{term}', [PaymentTermController::class, 'update'])->name('payment-terms.update');
    Route::post('/formas-pago/{term}/activar', [PaymentTermController::class, 'toggle'])->name('payment-terms.toggle');
    Route::delete('/formas-pago/{term}', [PaymentTermController::class, 'destroy'])->name('payment-terms.destroy');

    // Origen de la cotización (F4 en Seguimiento): {origin} = id del origen.
    Route::post('/origenes', [QuoteOriginController::class, 'store'])->name('origins.store');
    Route::put('/origenes/{origin}', [QuoteOriginController::class, 'update'])->name('origins.update')->whereNumber('origin');
    Route::post('/origenes/{origin}/activar', [QuoteOriginController::class, 'toggle'])->name('origins.toggle')->whereNumber('origin');
    Route::delete('/origenes/{origin}', [QuoteOriginController::class, 'destroy'])->name('origins.destroy')->whereNumber('origin');

    // Direcciones del cliente (F4 «Dirección de entrega / del servicio»): {customer} y {address} = ids.
    Route::post('/clientes/{customer}/direcciones', [QuoteAddressController::class, 'store'])->name('addresses.store')->whereNumber('customer');
    Route::put('/direcciones/{address}', [QuoteAddressController::class, 'update'])->name('addresses.update')->whereNumber('address');
    Route::delete('/direcciones/{address}', [QuoteAddressController::class, 'destroy'])->name('addresses.destroy')->whereNumber('address');

    Route::get('/cliente/{customer}/contexto', [DocumentController::class, 'customerContext'])->name('customer-context')->whereNumber('customer');
    Route::get('/disponibilidad', [DocumentController::class, 'availability'])->name('availability');

    Route::get('/crear', [DocumentController::class, 'create'])->name('create')->middleware('permission:quotes,create');
    Route::post('/{quote}/copiar', [DocumentController::class, 'copy'])->name('copy')->middleware('permission:quotes,create')->whereNumber('quote');
    Route::get('/{quote}/editar', [DocumentController::class, 'edit'])->name('edit')->middleware('permission:quotes,edit')->whereNumber('quote');
    // Enviar por correo: plantilla, variables de ese envío y vista previa (27 dic 2026).
    Route::middleware('permission:quotes,edit')->prefix('{quote}/correo')->name('email.')->whereNumber('quote')->group(function () {
        Route::get('/', [EmailController::class, 'show'])->name('show');
        Route::post('/vista-previa', [EmailController::class, 'preview'])->name('preview');
        Route::post('/', [EmailController::class, 'send'])->name('send')->middleware('throttle:20,1');
        Route::post('/prueba', [EmailController::class, 'test'])->name('test')->middleware('throttle:10,1');
    });
    Route::get('/{quote}', [DocumentController::class, 'show'])->name('show')->whereNumber('quote');
});

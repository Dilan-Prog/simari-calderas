<?php

use App\Http\Controllers\Backend\Crm\GoogleConversionUploadController;
use App\Http\Controllers\Backend\Crm\LeadInboxController;
use App\Http\Controllers\Backend\Crm\LeadQuickReplyController;
use Illuminate\Support\Facades\Route;

// Fase 7 — CRM propio. Se cargan dentro del grupo admin (prefijo admin/, nombres admin.*).

// Bandeja unificada de leads
Route::prefix('leads')->name('leads-inbox.')->middleware('permission:leads-inbox')->group(function () {
    Route::get('/', [LeadInboxController::class, 'index'])->name('index');
    Route::post('/', [LeadInboxController::class, 'store'])->name('store')->middleware('permission:leads-inbox,create');
    // Ficha del lead: buscar empresa / teléfono / correo entre clientes, leads y proveedores existentes.
    Route::get('/contacto/buscar', [\App\Http\Controllers\Backend\Crm\LeadContactLookupController::class, 'lookup'])->name('contact.lookup');
    // Respuestas rápidas configurables (botones del compositor) y en qué canales aparece cada una.
    Route::get('/respuestas-rapidas', [LeadQuickReplyController::class, 'index'])->name('quick-replies.index');
    Route::post('/respuestas-rapidas', [LeadQuickReplyController::class, 'store'])->name('quick-replies.store')->middleware('permission:leads-inbox,edit');
    Route::put('/respuestas-rapidas/{reply}', [LeadQuickReplyController::class, 'update'])->whereNumber('reply')->name('quick-replies.update')->middleware('permission:leads-inbox,edit');
    Route::delete('/respuestas-rapidas/{reply}', [LeadQuickReplyController::class, 'destroy'])->whereNumber('reply')->name('quick-replies.destroy')->middleware('permission:leads-inbox,edit');
    Route::get('/{lead}', [LeadInboxController::class, 'show'])->whereNumber('lead')->name('show');
    Route::put('/{lead}', [LeadInboxController::class, 'update'])->whereNumber('lead')->name('update')->middleware('permission:leads-inbox,edit');
    Route::put('/{lead}/contacto', [LeadInboxController::class, 'updateContact'])->whereNumber('lead')->name('contact.update')->middleware('permission:leads-inbox,edit');
    Route::get('/{lead}/whatsapp/plantillas', [LeadInboxController::class, 'whatsappTemplates'])->whereNumber('lead')->name('whatsapp.templates')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/whatsapp', [LeadInboxController::class, 'sendWhatsapp'])->whereNumber('lead')->name('whatsapp.send')->middleware('permission:leads-inbox,edit');
    // Correo desde la bandeja: responder (SMTP de Integraciones), plantilla renderizada para el lead,
    // y acciones a partir de un correo (negocio / cotización).
    Route::post('/{lead}/correo', [LeadInboxController::class, 'sendEmail'])->whereNumber('lead')->name('email.send')->middleware(['permission:leads-inbox,edit', 'throttle:10,1']);
    Route::get('/{lead}/correo/plantilla/{template}', [LeadInboxController::class, 'emailTemplate'])->whereNumber(['lead', 'template'])->name('email.template')->middleware('permission:leads-inbox,edit');
    // Adjuntos de los correos del lead (los descarga la Gestión de correos por IMAP; N8N solo manda texto).
    Route::get('/{lead}/correo/adjuntos/{attachment}', [\App\Http\Controllers\Backend\Crm\LeadEmailAttachmentController::class, 'show'])->whereNumber(['lead', 'attachment'])->name('email.attachment');
    Route::post('/{lead}/correo/negocio', [\App\Http\Controllers\Backend\Crm\LeadEmailActionsController::class, 'createDeal'])->whereNumber('lead')->name('email.deal')->middleware('permission:leads-inbox,edit');
    Route::get('/{lead}/correo/cotizacion', [\App\Http\Controllers\Backend\Crm\LeadEmailActionsController::class, 'createQuote'])->whereNumber('lead')->name('email.quote')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/asignar', [LeadInboxController::class, 'assign'])->whereNumber('lead')->name('assign')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/convertir', [LeadInboxController::class, 'convert'])->whereNumber('lead')->name('convert')->middleware('permission:leads-inbox,edit');
    // Cerrar conversación: sale de la bandeja hasta que el cliente vuelva a escribir (o se reabra a mano).
    Route::post('/{lead}/cerrar', [LeadInboxController::class, 'closeConversation'])->whereNumber('lead')->name('close')->middleware('permission:leads-inbox,edit');
    // Eliminar el lead para siempre (spam, pruebas). Solo con permiso de eliminar.
    Route::delete('/{lead}', [LeadInboxController::class, 'destroy'])->whereNumber('lead')->name('destroy')->middleware('permission:leads-inbox,delete');
    Route::post('/{lead}/reabrir', [LeadInboxController::class, 'reopenConversation'])->whereNumber('lead')->name('reopen')->middleware('permission:leads-inbox,edit');
    Route::post('/{lead}/notas', [LeadInboxController::class, 'storeNote'])->whereNumber('lead')->name('notes.store')->middleware('permission:leads-inbox,create');
    Route::post('/{lead}/llamadas', [LeadInboxController::class, 'storeCall'])->whereNumber('lead')->name('calls.store')->middleware('permission:leads-inbox,create');
    // Etiquetas de la ficha del lead (selector x-erp.tag-picker).
    Route::get('/{lead}/etiquetas', [\App\Http\Controllers\Backend\Crm\ContactTagController::class, 'leadIndex'])->whereNumber('lead')->name('tags.index');
    Route::post('/{lead}/etiquetas', [\App\Http\Controllers\Backend\Crm\ContactTagController::class, 'leadAttach'])->whereNumber('lead')->name('tags.attach')->middleware('permission:leads-inbox,edit');
    Route::delete('/{lead}/etiquetas/{tag}', [\App\Http\Controllers\Backend\Crm\ContactTagController::class, 'leadDetach'])->whereNumber(['lead', 'tag'])->name('tags.detach')->middleware('permission:leads-inbox,edit');
});

// Catálogo de etiquetas de contacto (leads y clientes): búsqueda con conteo de uso y color.
// El permiso (leads-inbox O clients) se revisa en el controlador.
Route::get('/etiquetas-contacto/buscar', [\App\Http\Controllers\Backend\Crm\ContactTagController::class, 'search'])->name('contact-tags.search');
Route::patch('/etiquetas-contacto/{tag}/color', [\App\Http\Controllers\Backend\Crm\ContactTagController::class, 'color'])->whereNumber('tag')->name('contact-tags.color');

// Conversiones a Google (Data Manager API) — convive con el panel legado admin.google-ads.*
Route::prefix('conversiones-google')->name('google-conversions.')->middleware('permission:google-conversions')->group(function () {
    Route::get('/', [GoogleConversionUploadController::class, 'index'])->name('index');
    Route::post('/reintentar-fallidas', [GoogleConversionUploadController::class, 'retryFailed'])->name('retry-failed')->middleware('permission:google-conversions,edit');
    Route::get('/{upload}', [GoogleConversionUploadController::class, 'show'])->whereNumber('upload')->name('show');
    Route::post('/{upload}/reintentar', [GoogleConversionUploadController::class, 'retry'])->whereNumber('upload')->name('retry')->middleware('permission:google-conversions,edit');
});

<?php

use App\Http\Controllers\Backend\Mail\MailAttachmentController;
use App\Http\Controllers\Backend\Mail\MailboxController;
use App\Http\Controllers\Backend\Mail\MailComposeController;
use App\Http\Controllers\Backend\Mail\MailContactSearchController;
use Illuminate\Support\Facades\Route;

// Gestión de correos (cliente IMAP/SMTP del buzón, reemplaza Outlook para Ventas).
// Se carga dentro del grupo admin (prefijo admin/, nombres admin.*). Ver docs/correo/CONTRATO.md.
// Permiso 'emails': ver (leer), create (redactar/enviar), edit (marcar, mover, etiquetar,
// clasificar, asignar, ligar, papelera) y delete (eliminar definitivamente).
Route::prefix('correos')->name('emails.')->middleware('permission:emails')->group(function () {
    // ── Lectura ──
    Route::get('/', [MailboxController::class, 'index'])->name('index');
    Route::get('/en-vivo', [MailboxController::class, 'live'])->name('live');
    Route::post('/sincronizar', [MailboxController::class, 'sync'])->name('sync');
    Route::get('/mensajes/{message}/cuerpo', [MailboxController::class, 'body'])->whereNumber('message')->name('messages.body');
    Route::get('/hilos/{thread}/imprimir', [MailboxController::class, 'print'])->whereNumber('thread')->name('threads.print');
    Route::get('/adjuntos/{attachment}', [MailAttachmentController::class, 'show'])->whereNumber('attachment')->name('attachments.show');
    Route::get('/contactos', MailContactSearchController::class)->name('contacts');

    // ── Organizar (editar) ──
    Route::middleware('permission:emails,edit')->group(function () {
        Route::post('/hilos/acciones', [MailboxController::class, 'bulk'])->name('threads.bulk');
        Route::post('/hilos/{thread}/asignar', [MailboxController::class, 'assign'])->whereNumber('thread')->name('threads.assign');
        Route::post('/hilos/{thread}/vincular', [MailboxController::class, 'link'])->whereNumber('thread')->name('threads.link');
        Route::post('/hilos/{thread}/etiquetas', [MailboxController::class, 'labels'])->whereNumber('thread')->name('threads.labels');
        Route::post('/hilos/{thread}/categoria', [MailboxController::class, 'category'])->whereNumber('thread')->name('threads.category');
        Route::post('/hilos/{thread}/crear-lead', [MailboxController::class, 'createLead'])->whereNumber('thread')->name('threads.create-lead');
        Route::post('/hilos/{thread}/crear-cliente', [MailboxController::class, 'createCustomer'])->whereNumber('thread')->name('threads.create-customer');
    });

    // ── Eliminar definitivamente ──
    Route::middleware('permission:emails,delete')->group(function () {
        Route::post('/hilos/eliminar', [MailboxController::class, 'destroy'])->name('threads.destroy');
        Route::post('/carpetas/{folder}/vaciar', [MailboxController::class, 'emptyFolder'])->whereNumber('folder')->name('folders.empty');
    });

    // ── Redactar / responder / reenviar ──
    Route::middleware('permission:emails,create')->group(function () {
        Route::get('/redactar', [MailComposeController::class, 'create'])->name('compose');
        Route::get('/redactar/plantilla', [MailComposeController::class, 'template'])->name('compose.template');
        Route::get('/redactar/cotizaciones', [MailComposeController::class, 'quotes'])->name('compose.quotes');
        Route::get('/redactar/contacto', [MailComposeController::class, 'party'])->name('compose.party');
        Route::post('/borradores', [MailComposeController::class, 'saveDraft'])->name('drafts.save');
        Route::delete('/borradores/{message}', [MailComposeController::class, 'discardDraft'])->whereNumber('message')->name('drafts.discard');
        Route::post('/enviar', [MailComposeController::class, 'send'])->name('send');
    });
});

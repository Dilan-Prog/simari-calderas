<?php

use App\Http\Controllers\Backend\LeadsV2\InboxController;
use App\Http\Controllers\Backend\LeadsV2\InboxDataController;
use Illuminate\Support\Facades\Route;

// Inbox de correo / Inbox de entrada v2 (vista a la medida). Hereda prefijo /admin, nombre admin. y web+auth.
// Interruptores ui.sap_leads_mail / ui.sap_leads_entry + módulo leads-inbox-v2 (sap.leads:inbox lee {box}).
// Las acciones llaman a los mismos métodos de la bandeja clásica (admin.leads-inbox.*) y responden JSON.
// Contrato: side-session-notes/contratos-leads-embudo-sap.md (INBOX).
Route::prefix('leads-v2/bandeja/{box}')
    ->middleware(['permission:leads-inbox', 'sap.leads:inbox'])
    ->group(function () {
        $box = ['box' => 'entrada|correo'];

        Route::get('/', [InboxController::class, 'index'])->where($box)->name('leads-v2.inbox');
        Route::get('/datos', [InboxDataController::class, 'data'])->where($box)->name('leads-v2.inbox.data');
        Route::post('/leads', [InboxController::class, 'store'])->where($box)
            ->middleware('permission:leads-inbox,create')->name('leads-v2.inbox.store');

        Route::prefix('leads/{lead}')->whereNumber('lead')->group(function () use ($box) {
            $edit = 'permission:leads-inbox,edit';
            Route::post('/asignar', [InboxController::class, 'assign'])->where($box)->middleware($edit)->name('leads-v2.inbox.assign');
            Route::post('/cerrar', [InboxController::class, 'close'])->where($box)->middleware($edit)->name('leads-v2.inbox.close');
            Route::post('/reabrir', [InboxController::class, 'reopen'])->where($box)->middleware($edit)->name('leads-v2.inbox.reopen');
            Route::post('/notas', [InboxController::class, 'note'])->where($box)->middleware('permission:leads-inbox,create')->name('leads-v2.inbox.note');
            Route::post('/contacto', [InboxController::class, 'contact'])->where($box)->middleware($edit)->name('leads-v2.inbox.contact');
            Route::post('/whatsapp', [InboxController::class, 'whatsapp'])->where($box)->middleware($edit)->name('leads-v2.inbox.whatsapp');
            Route::post('/correo', [InboxController::class, 'email'])->where($box)->middleware([$edit, 'throttle:10,1'])->name('leads-v2.inbox.email');
            Route::post('/etapa', [InboxController::class, 'stage'])->where($box)->middleware($edit)->name('leads-v2.inbox.stage');
            Route::post('/tarea', [InboxController::class, 'task'])->where($box)->middleware($edit)->name('leads-v2.inbox.task');
            Route::post('/negocio', [InboxController::class, 'deal'])->where($box)
                ->middleware([$edit, 'permission:deals,create'])->name('leads-v2.inbox.deal');
            Route::delete('/negocio/{deal}/cotizaciones/{quote}', [InboxController::class, 'unlink'])->where($box)->whereNumber(['deal', 'quote'])
                ->middleware([$edit, 'permission:deals,edit'])->name('leads-v2.inbox.unlink');
        });
    });

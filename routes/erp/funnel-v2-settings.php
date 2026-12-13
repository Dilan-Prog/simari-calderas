<?php

use App\Http\Controllers\Backend\FunnelV2\SettingsController;
use Illuminate\Support\Facades\Route;

// Embudo de Venta · Configuración — vista SAP (v2), Embudo-configuracion.dc.html. Hereda prefijo /admin, nombre
// admin. y web+auth. Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md (CFG).
// Ojo: routes/erp/funnel-v2.php ya tiene POST embudo-v2/configuracion (admin.funnel-v2.settings, JSON del tablero):
// aquí se usa GET y PUT sobre la misma ruta y POST solo en subrutas.
Route::prefix('embudo-v2/configuracion')->name('funnel-v2.settings.')
    ->middleware(['permission:sales-funnel', 'permission:sales-funnel,edit', 'sap.funnel:settings'])
    ->group(function () {
        Route::get('/', [SettingsController::class, 'edit'])->name('edit');
        Route::put('/', [SettingsController::class, 'update'])->name('update');
        Route::post('/probar-correo', [SettingsController::class, 'testMail'])->name('test-mail')->middleware('throttle:6,1');
    });

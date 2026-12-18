<?php

use App\Http\Controllers\Backend\Nav\NavController;
use Illuminate\Support\Facades\Route;

// Header SAP (buscador, Directorios, Favoritos, Recientes, resumen y preferencias). Hereda prefijo
// /admin, nombre admin. y el middleware del panel. Sin permiso de módulo: todo se filtra por usuario.
// Contrato: side-session-notes/contratos-fase6-navegacion.md (sección A).
Route::get('/nav/arbol', [NavController::class, 'tree'])->name('nav.tree');
Route::post('/nav/favoritos', [NavController::class, 'favorite'])->name('nav.favorite');
Route::post('/nav/recientes', [NavController::class, 'recent'])->name('nav.recent');
Route::get('/nav/resumen/{moduleKey}', [NavController::class, 'summary'])->name('nav.summary')
    ->where('moduleKey', '[a-z0-9.\-]+');
Route::put('/preferencias/navegacion', [NavController::class, 'updatePreferences'])->name('nav.preferences.update');

// Hojas SAP: filas por página por defecto del usuario (casilla «Por defecto» junto a «Mostrar»).
Route::put('/hojas/{grid}/filas-por-defecto', [\App\Http\Controllers\Backend\SapGridPrefController::class, 'perPage'])
    ->name('sap-grid.per-page')->where('grid', '[a-z0-9][a-z0-9.\-]{1,39}');

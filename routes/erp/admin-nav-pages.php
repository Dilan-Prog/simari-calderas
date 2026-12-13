<?php

use App\Http\Controllers\Backend\Nav\NavPagesController;
use Illuminate\Support\Facades\Route;

// Header y navegación (sin menú lateral): Inicio (página en blanco solo con el header) y
// «Mi perfil › Preferencias de navegación». Hereda el prefijo /admin, el nombre admin. y el grupo auth.
// Los endpoints JSON (árbol, favoritos, recientes, resumen, guardar preferencias) están en admin-nav.php.
Route::get('/inicio', [NavPagesController::class, 'home'])->name('nav.home');
Route::get('/preferencias/navegacion', [NavPagesController::class, 'preferences'])->name('nav.preferences');

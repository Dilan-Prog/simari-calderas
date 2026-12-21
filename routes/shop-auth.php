<?php

use App\Http\Controllers\Frontend\Shop\AccountController;
use App\Http\Controllers\Frontend\Shop\Auth\LoginController;
use App\Http\Controllers\Frontend\Shop\Auth\PasswordResetController;
use App\Http\Controllers\Frontend\Shop\Auth\RegisterController;
use App\Http\Controllers\Frontend\Shop\CustomerAddressController;
use App\Http\Controllers\Frontend\Shop\PortalRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shop Auth Routes — autenticación de CLIENTES de la tienda pública
|--------------------------------------------------------------------------
|
| Guard exclusivo: customer. Independiente del login Breeze del admin
| (/login) y del portal /customer (reportes de servicio), que no se tocan.
|
*/

Route::prefix('cuenta')->name('shop.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('iniciar-sesion', [LoginController::class, 'create'])->name('login');
        Route::post('iniciar-sesion', [LoginController::class, 'store'])->name('login.store');

        Route::get('registro', [RegisterController::class, 'create'])->name('register');
        Route::post('registro', [RegisterController::class, 'store'])->middleware('throttle:5,1')->name('register.store');

        Route::get('olvide-contrasena', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('olvide-contrasena', [PasswordResetController::class, 'email'])->name('password.email');
        Route::get('restablecer/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
        Route::post('restablecer', [PasswordResetController::class, 'update'])->name('password.update');
    });

    // Cerrar sesión: también los usuarios del equipo del portal.
    Route::post('cerrar-sesion', [LoginController::class, 'destroy'])->middleware('auth:customer')->name('logout');

    // deny.portal.member: los usuarios del equipo (roles del portal) no operan la cuenta de la tienda.
    Route::middleware(['auth:customer', 'deny.portal.member'])->group(function () {
        Route::get('/', [AccountController::class, 'index'])->name('account');

        // «Mis compras» → Calificar un producto entregado (mismo formulario que el enlace /r/{token}, origen «Cuenta»).
        Route::get('calificar/{type}/{order}/{product}', [\App\Http\Controllers\Frontend\Shop\ProductReviewController::class, 'rate'])
            ->whereIn('type', ['store', 'sales'])->whereNumber('order')->whereNumber('product')->name('reviews.rate');
        Route::post('calificar/{type}/{order}/{product}', [\App\Http\Controllers\Frontend\Shop\ProductReviewController::class, 'submitRate'])
            ->whereIn('type', ['store', 'sales'])->whereNumber('order')->whereNumber('product')->middleware('throttle:10,1')->name('reviews.rate.store');

        // Solicitud de acceso al portal de servicios (wizard con autosave)
        Route::post('portal/solicitud/respuesta', [PortalRequestController::class, 'answer'])->name('portal-request.answer');
        Route::post('portal/solicitud/finalizar', [PortalRequestController::class, 'finish'])->name('portal-request.finish');

        // Direcciones guardadas -- consumido desde /cuenta#direcciones y desde
        // el selector de dirección del paso de Envío del checkout.
        Route::post('direcciones', [CustomerAddressController::class, 'store'])->name('addresses.store');
        Route::put('direcciones/{address}', [CustomerAddressController::class, 'update'])->name('addresses.update');
        Route::delete('direcciones/{address}', [CustomerAddressController::class, 'destroy'])->name('addresses.destroy');
    });
});

<?php

use App\Http\Controllers\Auth\AccesoRapidoController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\Cuenta\SeguridadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticacion
|--------------------------------------------------------------------------
|
| Acceso, registro, recuperacion de credenciales, verificacion de correo y
| segundo factor para cuentas sensibles de Atlantia Supermarket.
|
*/

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware(['login.lockout', 'turnstile'])
        ->name('login.store');

    /* Acceso sin contrasena para clientes: codigo por WhatsApp o Google. */
    Route::get('/entrar/telefono', [AccesoRapidoController::class, 'telefono'])->name('acceso.telefono');
    Route::post('/entrar/telefono', [AccesoRapidoController::class, 'enviarCodigo'])
        ->middleware(['throttle:6,1', 'turnstile'])
        ->name('acceso.telefono.enviar');
    Route::post('/entrar/telefono/verificar', [AccesoRapidoController::class, 'verificarCodigo'])
        ->middleware('throttle:10,1')
        ->name('acceso.telefono.verificar');
    Route::post('/entrar/telefono/cambiar', [AccesoRapidoController::class, 'cambiarNumero'])->name('acceso.telefono.cambiar');
    Route::get('/entrar/google', [AccesoRapidoController::class, 'google'])->name('acceso.google');
    Route::get('/entrar/google/callback', [AccesoRapidoController::class, 'googleCallback'])
        ->middleware('throttle:10,1')
        ->name('acceso.google.callback');

    Route::get('/registro', [RegisterController::class, 'create'])->name('register');
    Route::post('/registro', [RegisterController::class, 'store'])->middleware(['throttle:registro', 'turnstile'])->name('register.store');

    Route::get('/password/forgot', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/password/email', [ForgotPasswordController::class, 'store'])
        ->middleware(['throttle:6,1', 'turnstile'])
        ->name('password.email');

    Route::get('/password/reset/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/password/reset', [ResetPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    /* 10 por minuto: el bloqueo real tras 5 códigos fallidos lo aplica TwoFactorService por cuenta. */
    Route::post('/two-factor/verify', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('two-factor.verify');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verify-code', [VerificationController::class, 'verifyCode'])
        ->middleware('throttle:6,1')
        ->name('verification.code');
    Route::post('/email/verification-notification', [VerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/two-factor/respaldo', [TwoFactorController::class, 'respaldo'])->name('two-factor.respaldo');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])
        ->middleware('throttle:5,15')
        ->name('two-factor.enable');
    Route::delete('/two-factor/disable', [TwoFactorController::class, 'disable'])
        ->middleware('throttle:5,15')
        ->name('two-factor.disable');

    /* Seguridad de la cuenta: contraseña, códigos de respaldo y sesiones abiertas. */
    Route::get('/cuenta/seguridad', [SeguridadController::class, 'edit'])->name('cuenta.seguridad');
    Route::middleware('throttle:6,1')->group(function (): void {
        Route::put('/cuenta/seguridad/contrasena', [SeguridadController::class, 'cambiarContrasena'])->name('cuenta.seguridad.contrasena');
        Route::post('/cuenta/seguridad/codigos', [SeguridadController::class, 'regenerarCodigos'])->name('cuenta.seguridad.codigos');
        Route::post('/cuenta/seguridad/cerrar-otras', [SeguridadController::class, 'cerrarOtrasSesiones'])->name('cuenta.seguridad.cerrar-otras');
    });
});

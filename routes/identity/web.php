<?php

use App\Http\Controllers\Identity\AuthorizeController;
use App\Http\Controllers\Identity\EndSessionController;
use App\Http\Controllers\Identity\EntityAccessController;
use App\Http\Controllers\Identity\NewPasswordController;
use App\Http\Controllers\Identity\PasswordRecoveryController;
use App\Http\Controllers\Identity\SessionController;
use App\Http\Middleware\RequireConfirmedIdentityAccount;
use Illuminate\Support\Facades\Route;

/*
 * The OpenID Connect issuer's browser routes (session, CSRF). Registered
 * only while the issuer is enabled (App\Services\Identity\IssuerSettings).
 */

// "Sus entidades", and proving which Financiero user is theirs in each one.
Route::middleware(RequireConfirmedIdentityAccount::class)->group(function () {
    Route::get('/', [EntityAccessController::class, 'index'])->name('home');
    Route::get('entities/{entity}', [EntityAccessController::class, 'show'])->name('entities.show');
    Route::post('entities/{entity}/verify', [EntityAccessController::class, 'verify'])->name('entities.verify');
    Route::post('entities/{entity}/request', [EntityAccessController::class, 'request'])->name('entities.request');
});

Route::get('login', [SessionController::class, 'create'])->name('login');
Route::post('login', [SessionController::class, 'store'])->name('login.store');
Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

// "¿Primera vez? Cree su cuenta": the same mailed link, also for an email without an account.
Route::get('register', [PasswordRecoveryController::class, 'createAccount'])->name('register');
Route::post('register', [PasswordRecoveryController::class, 'storeAccount'])->middleware('throttle:identity-mail')->name('register.store');

// "¿Olvidó su contraseña?": create or change the central password by mail.
Route::get('password/forgot', [PasswordRecoveryController::class, 'create'])->name('password.request');
Route::post('password/forgot', [PasswordRecoveryController::class, 'store'])->middleware('throttle:identity-mail')->name('password.email');
Route::get('password/sent', [PasswordRecoveryController::class, 'sentPage'])->name('password.sent');
Route::get('password/reset/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
Route::post('password/reset', [NewPasswordController::class, 'store'])->middleware('throttle:identity-password')->name('password.store');

Route::get('oauth/authorize', AuthorizeController::class)->name('authorize');
Route::match(['get', 'post'], 'oauth/logout', EndSessionController::class)->name('end-session');

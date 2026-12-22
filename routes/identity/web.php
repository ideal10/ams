<?php

use App\Http\Controllers\Identity\AuthorizeController;
use App\Http\Controllers\Identity\EndSessionController;
use App\Http\Controllers\Identity\NewPasswordController;
use App\Http\Controllers\Identity\PasswordRecoveryController;
use App\Http\Controllers\Identity\SessionController;
use Illuminate\Support\Facades\Route;

/*
 * The OpenID Connect issuer's browser routes (session, CSRF). Registered
 * only while the issuer is enabled (App\Services\Identity\IssuerSettings).
 */

Route::get('/', [SessionController::class, 'home'])->name('home');

Route::get('login', [SessionController::class, 'create'])->name('login');
Route::post('login', [SessionController::class, 'store'])->name('login.store');
Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

// "¿Olvidó su contraseña?": create or change the central password by mail.
Route::get('password/forgot', [PasswordRecoveryController::class, 'create'])->name('password.request');
Route::post('password/forgot', [PasswordRecoveryController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
Route::get('password/confirm', [PasswordRecoveryController::class, 'confirm'])->name('password.confirm');
// The confirm step has its own limiter: five wrong passwords a minute per email.
Route::post('password/confirm', [PasswordRecoveryController::class, 'confirmStore'])->name('password.confirm.store');
Route::get('password/sent', [PasswordRecoveryController::class, 'sentPage'])->name('password.sent');
Route::get('password/reset/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
Route::post('password/reset', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');

Route::get('oauth/authorize', AuthorizeController::class)->name('authorize');
Route::match(['get', 'post'], 'oauth/logout', EndSessionController::class)->name('end-session');

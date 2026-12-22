<?php

use App\Office\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Office\Http\Controllers\Auth\IdentitySignInController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

// "Ingresar con IDEAL.10": 404 unless the entity has an Office client on the issuer.
Route::get('/sso/redirect', [IdentitySignInController::class, 'redirect'])->name('sso.redirect');
Route::get('/sso/callback', [IdentitySignInController::class, 'callback'])->name('sso.callback');

<?php

use App\Http\Controllers\Identity\AuthorizeController;
use App\Http\Controllers\Identity\EndSessionController;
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

Route::get('oauth/authorize', AuthorizeController::class)->name('authorize');
Route::match(['get', 'post'], 'oauth/logout', EndSessionController::class)->name('end-session');

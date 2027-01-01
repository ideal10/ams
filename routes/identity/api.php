<?php

use App\Http\Controllers\Identity\DiscoveryController;
use App\Http\Controllers\Identity\TokenController;
use App\Http\Controllers\Identity\UserinfoController;
use Illuminate\Support\Facades\Route;

/*
 * The OpenID Connect issuer's machine routes (no session, no CSRF).
 * Registered only while the issuer is enabled.
 */

Route::get('.well-known/openid-configuration', [DiscoveryController::class, 'configuration'])->name('discovery');
Route::get('oauth/jwks', [DiscoveryController::class, 'jwks'])->name('jwks');
Route::post('oauth/token', TokenController::class)->middleware('throttle:identity-token')->name('token');
Route::match(['get', 'post'], 'oauth/userinfo', UserinfoController::class)->name('userinfo');

<?php

use Illuminate\Support\Facades\Route;

Route::get('/login')->name('login');
Route::post('/login')->name('login.store');
Route::post('/logout')->name('logout');

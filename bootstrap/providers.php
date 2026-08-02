<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\BroadcastServiceProvider;
use App\Providers\RouteServiceProvider;
use App\Providers\TelescopeServiceProvider;
use App\Providers\TenancyServiceProvider;
use Milon\Barcode\BarcodeServiceProvider;

return [
    AppServiceProvider::class,
    AuthServiceProvider::class,
    BroadcastServiceProvider::class,
    RouteServiceProvider::class,
    TelescopeServiceProvider::class,
    TenancyServiceProvider::class,
    BarcodeServiceProvider::class,
];

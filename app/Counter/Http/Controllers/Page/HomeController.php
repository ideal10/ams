<?php

namespace App\Counter\Http\Controllers\Page;

use App\Enums\TenantFeature;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Home', [
            'icaTaxEnabled' => TenantFeature::IcaTax->active(),
        ]);
    }
}

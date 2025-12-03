<?php

namespace App\Admin\Http\Controllers;

use App\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function index(): Response
    {
        $hostname = '.' . parse_url(env('APP_URL'), PHP_URL_HOST);

        $tenantPages = Tenant::all()->map(fn ($tenant) => array_merge(
            $tenant->only(['name', 'entity', 'department', 'slogan', 'website']), [
            'href' => tenant_route($tenant->domains()->first()->domain . $hostname, 'public.home'),
        ]));

        return Inertia::render('Welcome', ['pages' => $tenantPages]);
    }
}

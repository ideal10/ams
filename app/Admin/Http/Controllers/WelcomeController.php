<?php

namespace App\Admin\Http\Controllers;

use App\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantPages = Tenant::all()->map(fn ($tenant) => array_merge(
            $tenant->only(['name', 'entity', 'department', 'slogan', 'website']), [
            'href' => ($domain = $tenant->domains()?->first()?->domain) ? tenant_route($domain . '.' . $request->getHost(), 'public.home') : '#',
        ]));

        return Inertia::render('Welcome', ['pages' => $tenantPages]);
    }
}

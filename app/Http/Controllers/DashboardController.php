<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * The Admin's home. For now a greeting and today's date; the section counts,
 * recent changes and site visits come with the dashboard port.
 */
class DashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Dashboard', [
            'today' => now()->format('d/m/Y'),
        ]);
    }
}

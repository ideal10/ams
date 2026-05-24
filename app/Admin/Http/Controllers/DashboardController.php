<?php

namespace App\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index() // : Response
    {
        // return Inertia::render('Dashboard');
        return to_route('admin.tenants.index');
    }
}

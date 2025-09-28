<?php

namespace App\Public\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Home');
    }

    public function propertyTax(): Response
    {
        return Inertia::render('PropertyTax');
    }

    public function industryTax(): Response
    {
        return Inertia::render('IndustryTax');
    }

    public function publicUtilities(): Response
    {
        return Inertia::render('PublicUtilities');
    }
}

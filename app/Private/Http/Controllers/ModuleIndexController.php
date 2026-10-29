<?php

namespace App\Private\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Private\Navigation\NavigationBuilder;
use App\Private\Navigation\PendingWork;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Landing page of a module: its navbar laid out as cards of links, plus the
 * module's pending-work counters. The route middleware already checked that
 * the user can reach at least one link of the module.
 */
class ModuleIndexController extends Controller
{
    public function __invoke(Request $request, NavigationBuilder $navigation, PendingWork $pendingWork): Response
    {
        $user = $request->user('private');
        $module = $navigation->current($user, $request->route()->getName());

        abort_if($module === null, 404);

        return Inertia::render('modules/Index', [
            'module' => [
                'key' => $module->key,
                'label' => $module->label(),
                'description' => $module->description(),
                'icon' => $module->icon,
            ],
            'sections' => $navigation->items($user, $module),
            'pendingWork' => Inertia::defer(fn (): array => $pendingWork->for($user, $module->key)),
        ]);
    }
}

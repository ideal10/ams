<?php

namespace App\Public\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'public';

    protected string $flashPrefix = 'public.';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the public subapp here.
            'auth' => ['user' => $request->user('public')],
        ]);
    }
}

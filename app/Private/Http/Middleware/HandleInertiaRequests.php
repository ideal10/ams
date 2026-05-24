<?php

namespace App\Private\Http\Middleware;

use Illuminate\Http\Request;
use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'private';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the private subapp here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => ['user' => $request->user('private')],
        ]);
    }
}

<?php

namespace App\Private\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'private';

    protected string $flashPrefix = 'private.';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the private subapp here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => ['user' => $request->user('private')],
        ]);
    }
}

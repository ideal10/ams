<?php

namespace App\Counter\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'counter';

    protected string $flashPrefix = 'counter.';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the Counter portal here.
            'auth' => ['user' => $request->user('counter')],
        ]);
    }
}

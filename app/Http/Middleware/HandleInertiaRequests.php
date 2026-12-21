<?php

namespace App\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'admin';

    protected string $flashPrefix = 'admin.';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the admin subapp here.
            'auth' => ['user' => $request->user('admin')],
            'commandRunnerAvailable' => fn (): bool => EnsureCommandRunnerIsAvailable::allows($request->user('admin')),
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequestsBase extends Middleware
{
    /**
     * Session key prefix for flash messages, scoped to each subapp to prevent
     * flash leakage across the shared session store (e.g. 'private.', 'public.').
     */
    protected string $flashPrefix = '';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     */
    public function share(Request $request): array
    {
        $p = $this->flashPrefix;

        return array_merge(parent::share($request), [
            'flash' => [
                'error' => fn () => $request->session()->get("{$p}error"),
                'warning' => fn () => $request->session()->get("{$p}warning"),
                'success' => fn () => $request->session()->get("{$p}success"),
                'info' => fn () => $request->session()->get("{$p}info"),
            ],

            'tenant' => function () {
                $tenant = tenant();

                if ($tenant instanceof Tenant) {
                    return $tenant->except(['id']);
                }

                return null;
            },
        ]);
    }
}

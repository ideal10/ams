<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequestsBase extends Middleware
{
    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     * @see https://inertiajs.com/shared-data
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'flash' => [
                'error'     => fn () => $request->session()->get('error'),
                'raw_error' => fn () => $request->session()->get('raw_error'),
                'warning'   => fn () => $request->session()->get('warning'),
                'success'   => fn () => $request->session()->get('success'),
                'info'      => fn () => $request->session()->get('info'),
            ],

            'tenant' => function () {
                $tenant = tenant();

                if ($tenant instanceof Tenant) {
                    return $tenant->except(['id']);
                }

                return null;
            }
        ]);
    }
}

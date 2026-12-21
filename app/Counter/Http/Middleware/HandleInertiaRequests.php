<?php

namespace App\Counter\Http\Middleware;

use App\Enums\TenantFeature;
use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use Illuminate\Http\Request;

/**
 * Inertia for the Counter. A tenant with `counter-restyle` on gets the
 * IDEAL.10 Tailwind layout and pages (`counter-tailwind` root view and
 * bundle, resources/js/counter/tailwind); the others keep the Bootstrap ones.
 */
class HandleInertiaRequests extends Middleware
{
    public const ROOT_VIEW = 'counter';

    public const RESTYLED_ROOT_VIEW = 'counter-tailwind';

    protected $rootView = self::ROOT_VIEW;

    protected string $flashPrefix = 'counter.';

    public function rootView(Request $request): string
    {
        return self::isRestyled() ? self::RESTYLED_ROOT_VIEW : self::ROOT_VIEW;
    }

    /**
     * The two designs are separate bundles, so turning the flag on or off
     * makes an open page reload in full instead of resolving a page from the
     * other bundle.
     */
    public function version(Request $request): ?string
    {
        $version = parent::version($request);

        return self::isRestyled() ? $version.'-restyle' : $version;
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the Counter portal here.
            'auth' => ['user' => $request->user('counter')],
        ]);
    }

    public static function isRestyled(): bool
    {
        return TenantFeature::CounterRestyle->active();
    }
}

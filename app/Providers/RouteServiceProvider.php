<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // One caller per entity, an authenticated server: its live reads and the messages it retries all count here.
        RateLimiter::for('financiero-api', function (Request $request) {
            return Limit::perMinute(600)->by($request->user()?->id ?: $request->ip());
        });

        // Gateways notify from a handful of shared egress IPs and retry anything that
        // is not answered successfully, so a 429 here would turn a burst into more load.
        RateLimiter::for('payment-gateways', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });

        $this->limitCounterLogin();
    }

    /**
     * Counter sign-in: 5 tries a minute per email and IP, 20 per IP. Past a
     * limit the form says to wait instead of showing an error page.
     */
    private function limitCounterLogin(): void
    {
        RateLimiter::for('counter-login', function (Request $request): array {
            $tooMany = fn (): RedirectResponse => back()->withInput($request->except('password'))->withErrors([
                'email' => __('Demasiados intentos de inicio de sesión. Espere un minuto e inténtelo de nuevo.'),
            ]);

            return [
                Limit::perMinute(5)->by('counter-login:'.Str::lower(trim($request->string('email')->toString())).'|'.$request->ip())->response($tooMany),
                Limit::perMinute(20)->by('counter-login-ip:'.$request->ip())->response($tooMany),
            ];
        });
    }
}

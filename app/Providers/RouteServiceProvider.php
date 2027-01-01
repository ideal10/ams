<?php

namespace App\Providers;

use App\PolicyPublishCode;
use App\Services\Identity\ClientNetwork;
use Closure;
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
            $caller = $request->user()?->id ?: $request->ip();

            // Every home page of the entity reads the content, so it has its
            // own allowance and never uses up the one of the other endpoints.
            if ($request->routeIs('*financiero.content.*')) {
                return Limit::perMinute(600)->by('content:'.$caller);
            }

            return Limit::perMinute(600)->by($caller);
        });

        // Gateways notify from a handful of shared egress IPs and retry anything that
        // is not answered successfully, so a 429 here would turn a burst into more load.
        RateLimiter::for('payment-gateways', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });

        $this->limitContactForm();
        $this->limitPolicyPublishing();
        $this->limitCounterLogin();
        $this->limitIdentityRecovery();
    }

    /**
     * The issuer's mails, the forms they lead to and its token endpoint. High per IP: a whole town
     * hall goes out through one address. Past a limit the form says to wait.
     */
    private function limitIdentityRecovery(): void
    {
        $tooMany = fn (string $field): Closure => fn (Request $request): RedirectResponse => back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
            $field => __('Hizo demasiados intentos. Espere unos minutos e inténtelo de nuevo.'),
        ]);

        RateLimiter::for('identity-mail', fn (Request $request): array => [
            Limit::perHour(5)->by('identity-mail:'.Str::lower(trim($request->string('email')->toString())))->response($tooMany('email')),
            Limit::perMinutes(10, 120)->by('identity-mail-ip:'.ClientNetwork::of($request))->response($tooMany('email')),
        ]);

        RateLimiter::for('identity-password', fn (Request $request): Limit => Limit::perMinutes(10, 120)
            ->by('identity-password:'.ClientNetwork::of($request))
            ->response($tooMany('password')));

        // Each sign-in is one request from Financiero's server, and several
        // Financieros go out through one address.
        RateLimiter::for('identity-token', fn (Request $request): Limit => Limit::perMinute(600)->by('identity-token:'.$request->ip()));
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

    /**
     * The Site's contact form, per IP (5 a minute, 10 an hour, 20 a day) and
     * per sender email (3 a day). Past a limit the form shows why, in its
     * own error slot, instead of an error page.
     */
    private function limitContactForm(): void
    {
        RateLimiter::for('contact', function (Request $request): array {
            $ip = $request->ip();
            $email = Str::lower(trim($request->string('email')->toString()));
            $tooMany = fn (): RedirectResponse => back()->withInput()->withErrors([
                'form' => __('Recibimos demasiados mensajes desde aquí. Vuelve a intentarlo más tarde o escríbenos por WhatsApp.'),
            ]);

            return array_map(fn (Limit $limit): Limit => $limit->response($tooMany), array_values(array_filter([
                Limit::perMinute(5)->by('contact-minute:'.$ip),
                Limit::perHour(10)->by('contact-hour:'.$ip),
                Limit::perDay(20)->by('contact-day:'.$ip),
                $email !== '' ? Limit::perDay(3)->by('contact-email:'.$email) : null,
            ])));
        });
    }

    /**
     * Publishing or withdrawing the data policy in the Admin
     * (PolicyPublishCode): per user, 5 code requests and 10 confirm attempts
     * every 10 minutes. (The minute between two codes is checked when one is
     * actually sent, so a request with a mistake doesn't make anyone wait.)
     * Past a limit the dialog says how long to wait instead of showing an
     * error page.
     */
    private function limitPolicyPublishing(): void
    {
        $wait = fn (string $message): Closure => fn (Request $request, array $headers): RedirectResponse => back()->withErrors([
            'code' => __($message, ['time' => PolicyPublishCode::waitText((int) ($headers['Retry-After'] ?? 60))]),
        ]);

        RateLimiter::for('policy-code', fn (Request $request): Limit => Limit::perMinutes(10, 5)
            ->by('policy-code:'.$request->user('admin')?->getAuthIdentifier())
            ->response($wait('Pediste demasiados códigos. Espera :time e inténtalo de nuevo.')));

        RateLimiter::for('policy-publish', fn (Request $request): Limit => Limit::perMinutes(10, 10)
            ->by('policy-publish:'.$request->user('admin')?->getAuthIdentifier())
            ->response($wait('Demasiados intentos de publicar. Espera :time e inténtalo de nuevo.')));
    }
}

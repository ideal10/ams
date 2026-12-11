<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the Admin in the signed-in user's language (Profile → Idioma, one of
 * `app.admin_locales`). Only on signed-in Admin routes: the Site, Office and
 * Counter keep the app locale.
 *
 * A language the app locale already speaks ("es" for "es_CO") keeps the app
 * locale, so its PHP translations (validation, passwords...) still apply.
 */
class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user('admin')?->locale;

        if (! $locale
            || ! array_key_exists($locale, config('app.admin_locales'))
            || static::language(App::getLocale()) === $locale) {
            return $next($request);
        }

        // Restored afterwards, so a long-lived worker (Octane) never carries
        // one user's language into the next request.
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            return $next($request);
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * The language part of a locale: "es" for "es_CO".
     */
    public static function language(string $locale): string
    {
        return Str::before(str_replace('-', '_', $locale), '_');
    }
}

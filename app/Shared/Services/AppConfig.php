<?php

namespace App\Shared\Services;

class AppConfig
{
    /**
     * App-level values the frontend needs (e.g. for page titles/branding).
     * Sourced from runtime config and handed to the client via a
     * Blade-rendered script tag, so the compiled JS bundle never needs
     * environment-specific values baked in at build time.
     *
     * @return array{name: ?string}
     */
    public static function forClient(): array
    {
        return [
            'name' => config('app.name'),
        ];
    }
}

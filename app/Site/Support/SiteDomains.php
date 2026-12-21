<?php

namespace App\Site\Support;

/**
 * Which hosts serve Admin and which of them also serve the marketing Site.
 *
 * The Site lands dark: it is served only on admin domains listed in
 * `APP_SITE_DOMAINS` (`tenancy.site_domains`). Until then the admin domains
 * keep main's AMS welcome page at `/`, and unknown pages get the framework's
 * 404 instead of the Site's.
 */
class SiteDomains
{
    /**
     * Central domains that serve Admin (`APP_ADMIN_DOMAINS`, every central domain by default).
     *
     * @return list<string>
     */
    public static function admin(): array
    {
        return array_values(config('tenancy.admin_domains') ?? config('tenancy.central_domains', []));
    }

    /**
     * Admin domains that also serve the Site.
     *
     * @return list<string>
     */
    public static function site(): array
    {
        return array_values(array_intersect(self::admin(), config('tenancy.site_domains', [])));
    }

    public static function servesSite(string $host): bool
    {
        return in_array($host, self::site(), true);
    }
}

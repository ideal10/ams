<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Exception;
use Stancl\Tenancy\Exceptions\NotASubdomainException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;

/**
 * Resolves the tenant from the subdomain, but only for central domains that
 * allow subdomain tenancy (`tenancy.subdomain_tenancy_domains`).
 */
class InitializeTenancyByAllowedSubdomain extends InitializeTenancyBySubdomain
{
    /**
     * @return string|Exception
     */
    protected function makeSubdomain(string $hostname)
    {
        $hostname = strtolower($hostname);

        foreach ($this->subdomainTenancyDomains() as $domain) {
            $suffix = '.'.strtolower($domain);

            if (! str_ends_with($hostname, $suffix)) {
                continue;
            }

            $subdomain = substr($hostname, 0, -strlen($suffix));

            if ($subdomain !== '' && ! str_contains($subdomain, '.')) {
                return $subdomain;
            }
        }

        return new NotASubdomainException($hostname);
    }

    /**
     * @return array<int, string>
     */
    private function subdomainTenancyDomains(): array
    {
        return config('tenancy.subdomain_tenancy_domains') ?? config('tenancy.central_domains', []);
    }
}

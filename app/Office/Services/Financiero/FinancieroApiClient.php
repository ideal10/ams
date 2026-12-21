<?php

namespace App\Office\Services\Financiero;

use App\Enums\TenantFeature;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTTP client for financiero's own exposed API (the `api/*.php` endpoints),
 * replacing `Tenant::legacyDatabase()` raw access to financiero's database.
 */
class FinancieroApiClient
{
    /**
     * Financiero calls can run inside a webhook or a queue worker, so a slow
     * Financiero must fail fast instead of holding the caller for Guzzle's default.
     */
    private const TIMEOUT_SECONDS = 10;

    protected function http(): PendingRequest
    {
        $config = config('services.financiero');
        $baseUrl = "{$config['scheme']}://{$this->tenantHost($config['host'])}:{$config['port']}/api";

        return Http::baseUrl($baseUrl)->timeout(self::TIMEOUT_SECONDS)->withToken(tenant()->financiero_api_token);
    }

    /**
     * Financiero identifies the tenant by the first label of the Host header,
     * so the configured Financiero host is prefixed with the tenant's subdomain.
     */
    protected function tenantHost(string $financieroHost): string
    {
        $domain = tenant()->domains()->value('domain');

        if (blank($domain)) {
            throw new RuntimeException('The tenant has no domain to identify it to Financiero.');
        }

        return explode('.', $domain)[0].'.'.$financieroHost;
    }

    /**
     * Redirects are failures: Financiero redirects an endpoint it does not have
     * to its home page, and following it would end in a 200 for a call nobody
     * handled. A 2xx whose body is not JSON comes back as an empty array.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function post(string $path, array $data = []): array
    {
        $response = $this->http()->withoutRedirecting()->post($path, $data)->throw();

        if ($response->redirect()) {
            throw new RequestException($response);
        }

        return (array) $response->json();
    }

    public function get(string $path, array $query = []): array
    {
        return $this->http()->get($path, $query)->throw()->json();
    }

    /**
     * Fields only Financiero's `main` line reads (the booking cycle, the staff
     * document), sent only when the tenant's Financiero is on that line
     * (`TenantFeature::FinancieroMainLine`). Null values are left out.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public static function mainLineFields(array $fields): array
    {
        if (! TenantFeature::FinancieroMainLine->active()) {
            return [];
        }

        return array_filter($fields, fn (mixed $value): bool => $value !== null && $value !== '');
    }
}

<?php

namespace App\Private\Services\Financiero;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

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
        $baseUrl = "{$config['scheme']}://{$config['host']}:{$config['port']}/api";

        return Http::baseUrl($baseUrl)->timeout(self::TIMEOUT_SECONDS)->withToken(tenant()->financiero_api_token);
    }

    public function post(string $path, array $data = []): array
    {
        // A 2xx with an empty or non-JSON body still means Financiero accepted the call.
        return $this->http()->post($path, $data)->throw()->json() ?? [];
    }

    public function get(string $path, array $query = []): array
    {
        return $this->http()->get($path, $query)->throw()->json();
    }
}

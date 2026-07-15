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
    protected function http(): PendingRequest
    {
        $config = config('services.financiero');
        $baseUrl = "{$config['scheme']}://{$config['host']}:{$config['port']}/api";

        return Http::baseUrl($baseUrl)->withToken(tenant()->financiero_api_token);
    }

    public function post(string $path, array $data = []): array
    {
        return $this->http()->post($path, $data)->throw()->json();
    }

    public function get(string $path, array $query = []): array
    {
        return $this->http()->get($path, $query)->throw()->json();
    }
}

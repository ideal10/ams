<?php

namespace App\Http\Controllers;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Financiero\MintFinancieroServiceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinancieroBridgeController extends Controller
{
    /**
     * Presence-only overview of each tenant's bridge configuration: stored
     * secrets are never sent to the browser.
     */
    public function index(): Response
    {
        $principals = FinancieroServicePrincipal::with('tokens')->get()->keyBy('tenant_id');

        $tenants = Tenant::with('domains')->orderBy('name')->get()->map(function (Tenant $tenant) use ($principals) {
            $token = $principals->get($tenant->id)?->tokens->sortByDesc('id')->first();

            return [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'domain' => $tenant->domains->first()?->domain,
                'has_api_token' => filled($tenant->financiero_api_token),
                'service_token' => $token ? [
                    'abilities' => $token->abilities,
                    'created_at' => $token->created_at,
                    'last_used_at' => $token->last_used_at,
                ] : null,
            ];
        });

        return Inertia::render('financiero-bridge/Index', [
            'tenants' => $tenants,
            // financiero prefixes each tenant's subdomain onto AMS_HOST, so the base host is the first subdomain-tenancy domain.
            'defaultHost' => collect(config('tenancy.subdomain_tenancy_domains') ?? config('tenancy.central_domains'))->first(),
        ]);
    }

    /**
     * Stores the bearer token AMS presents to financiero for this tenant
     * (financiero's AMS_INBOUND_TOKEN). Write-only: it is never read back.
     */
    public function updateApiToken(Request $request, Tenant $tenant): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:255'],
        ]);

        $tenant->financiero_api_token = $validated['token'];
        $tenant->save();

        return response()->json(['has_api_token' => true]);
    }

    /**
     * Live AMS -> financiero check: proves the tenant's outbound token round-trips.
     */
    public function checkConnectivity(Tenant $tenant): JsonResponse
    {
        tenancy()->initialize($tenant);

        try {
            $start = microtime(true);
            (new FinancieroApiClient)->get('/health');

            return response()->json([
                'ok' => true,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Mints a replacement financiero service token; the plaintext is only
     * returned here, once. The earlier one keeps working for a day.
     */
    public function mintToken(Request $request, Tenant $tenant, MintFinancieroServiceToken $mint): JsonResponse
    {
        $validated = $request->validate([
            'scheme' => ['required', 'in:http,https'],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
        ]);

        $token = $mint($tenant);

        return response()->json([
            'token' => $token,
            'ams_configure_command' => sprintf(
                'php ams-configure --scheme="%s" --host="%s" --port="%s" --token="%s"',
                $validated['scheme'],
                $validated['host'],
                $validated['port'],
                $token,
            ),
        ]);
    }
}

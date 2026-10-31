<?php

namespace Tests\Private\Unit;

use App\Private\Services\Financiero\Treasury\FinancieroTaxpayer;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroTaxpayerTest extends TenantTestCase
{
    public function test_search_returns_matching_taxpayers(): void
    {
        Http::fake(['*' => Http::response([
            [
                'identification_number' => '900123456',
                'document_type' => '31',
                'name' => 'ACME SAS',
                'address' => 'Calle 1 # 2-3',
                'phone' => null,
                'mobile_phone' => null,
                'email' => null,
                'department_code' => '05',
                'municipality_code' => '001',
                'tax_regime' => 'COMUN',
                'is_taxpayer' => true,
                'is_active' => true,
            ],
        ])]);

        $results = app(FinancieroTaxpayer::class)->search('acme');

        $this->assertSame('900123456', $results[0]['identification_number']);
        $this->assertSame('ACME SAS', $results[0]['name']);

        Http::assertSent(function ($request) {
            $config = config('services.financiero');
            $expectedUrl = "{$config['scheme']}://{$this->financieroHost()}:{$config['port']}/api/terceros-search?q=acme";

            return $request->url() === $expectedUrl;
        });
    }

    public function test_search_degrades_to_empty_array_when_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $results = app(FinancieroTaxpayer::class)->search('acme');

        $this->assertSame([], $results);
    }

    public function test_find_returns_the_taxpayer_when_found(): void
    {
        Http::fake(['*' => Http::response([
            'identification_number' => '900123456',
            'document_type' => '31',
            'name' => 'ACME SAS',
            'address' => 'Calle 1 # 2-3',
            'phone' => null,
            'mobile_phone' => null,
            'email' => null,
            'department_code' => '05',
            'municipality_code' => '001',
            'tax_regime' => 'COMUN',
            'is_taxpayer' => true,
            'is_active' => true,
        ])]);

        $taxpayer = app(FinancieroTaxpayer::class)->find('900123456');

        $this->assertSame('900123456', $taxpayer['identification_number']);
        $this->assertSame('ACME SAS', $taxpayer['name']);
        $this->assertSame('COMUN', $taxpayer['tax_regime']);

        Http::assertSent(function ($request) {
            $config = config('services.financiero');
            $expectedUrl = "{$config['scheme']}://{$this->financieroHost()}:{$config['port']}/api/terceros?cedulanit=900123456";

            return $request->url() === $expectedUrl;
        });
    }

    public function test_find_returns_null_when_the_taxpayer_is_not_found(): void
    {
        Http::fake(['*' => Http::response([])]);

        $taxpayer = app(FinancieroTaxpayer::class)->find('does-not-exist');

        $this->assertNull($taxpayer);
    }

    public function test_find_returns_null_when_the_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $taxpayer = app(FinancieroTaxpayer::class)->find('900123456');

        $this->assertNull($taxpayer);
    }

    /**
     * Financiero identifies the tenant by the first label of the Host header,
     * so the client prefixes the tenant's subdomain to the configured host.
     */
    private function financieroHost(): string
    {
        return explode('.', tenant()->domains()->value('domain'))[0].'.'.config('services.financiero.host');
    }
}

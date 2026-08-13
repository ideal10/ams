<?php

namespace Tests\Private\Unit;

use App\Private\Services\Financiero\Treasury\FinancieroTaxpayer;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroTaxpayerTest extends TenantTestCase
{
    public function test_search_returns_the_bridge_results(): void
    {
        Http::fake(['*' => Http::response([
            ['identification_number' => '900123456', 'name' => 'ACME SAS'],
        ])]);

        $results = app(FinancieroTaxpayer::class)->search('acme');

        $this->assertSame([
            ['identification_number' => '900123456', 'name' => 'ACME SAS'],
        ], $results);

        Http::assertSent(function ($request) {
            $config = config('services.financiero');
            $expectedUrl = "{$config['scheme']}://{$config['host']}:{$config['port']}/api/terceros-search?q=acme";

            return $request->url() === $expectedUrl;
        });
    }

    public function test_search_returns_an_empty_array_when_the_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $results = app(FinancieroTaxpayer::class)->search('acme');

        $this->assertSame([], $results);
    }

    public function test_find_returns_the_bridge_result(): void
    {
        Http::fake(['*' => Http::response([
            'identification_number' => '900123456',
            'document_type' => '31',
            'name' => 'ACME SAS',
            'address' => 'Calle 1 # 2-3',
            'phone' => null,
            'mobile_phone' => null,
            'email' => null,
            'department_code' => '50',
            'municipality_code' => '001',
            'tax_regime' => '1',
            'is_taxpayer' => true,
            'is_active' => true,
        ])]);

        $tercero = app(FinancieroTaxpayer::class)->find('900123456');

        $this->assertSame('ACME SAS', $tercero['name']);

        Http::assertSent(function ($request) {
            $config = config('services.financiero');
            $expectedUrl = "{$config['scheme']}://{$config['host']}:{$config['port']}/api/terceros?cedulanit=900123456";

            return $request->url() === $expectedUrl;
        });
    }

    public function test_find_returns_null_when_the_taxpayer_is_not_found(): void
    {
        Http::fake(['*' => Http::response([])]);

        $tercero = app(FinancieroTaxpayer::class)->find('does-not-exist');

        $this->assertNull($tercero);
    }

    public function test_find_returns_null_when_the_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $tercero = app(FinancieroTaxpayer::class)->find('900123456');

        $this->assertNull($tercero);
    }
}

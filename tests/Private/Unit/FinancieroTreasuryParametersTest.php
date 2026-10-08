<?php

namespace Tests\Private\Unit;

use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroTreasuryParametersTest extends TenantTestCase
{
    public function test_merges_what_financiero_returns_including_the_ica_minimum_wage_floor(): void
    {
        Http::fake(['*' => Http::response(['art_predial' => '12', 'ica_minimum_wage_floor' => 1423500.0])]);

        $parameters = app(FinancieroTreasuryParameters::class)->get();

        $this->assertSame('12', $parameters['art_predial']);
        $this->assertSame(1423500.0, $parameters['ica_minimum_wage_floor']);
        $this->assertNull($parameters['treasurer_name']);
    }

    public function test_falls_back_to_null_defaults_when_financiero_is_unavailable(): void
    {
        Http::fake(['*' => Http::response(null, 503)]);

        $parameters = app(FinancieroTreasuryParameters::class)->get();

        $this->assertNull($parameters['art_predial']);
        $this->assertNull($parameters['ica_minimum_wage_floor']);
    }
}

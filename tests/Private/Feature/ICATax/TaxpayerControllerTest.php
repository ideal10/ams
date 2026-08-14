<?php

namespace Tests\Private\Feature\ICATax;

use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class TaxpayerControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_search_returns_matching_taxpayers_from_the_bridge(): void
    {
        Http::fake(['*' => Http::response([
            ['identification_number' => '900123456', 'name' => 'ACME SAS'],
        ])]);

        $response = $this->actingAs($this->user, 'private')
            ->getJson(route('private.treasury.ica_tax.taxpayers.search', ['q' => 'acme']));

        $response->assertOk();
        $response->assertJson(['results' => [
            ['identification_number' => '900123456', 'name' => 'ACME SAS'],
        ]]);
    }

    public function test_search_requires_at_least_two_characters(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->getJson(route('private.treasury.ica_tax.taxpayers.search', ['q' => 'a']));

        $response->assertStatus(422);
    }
}

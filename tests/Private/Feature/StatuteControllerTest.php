<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class StatuteControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_destroy_deletes_statute(): void
    {
        $statute = StatuteFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.statutes.destroy', $statute));

        $response->assertRedirect(route('private.treasury.property_tax_settings.statutes.index'));
        $this->assertDatabaseMissing('property_tax_statutes', ['id' => $statute->id]);
    }
}

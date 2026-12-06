<?php

namespace Tests\Office\Feature;

use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Tests\TenantTestCase;

class StatuteControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
    }

    public function test_destroy_deletes_statute(): void
    {
        $statute = StatuteFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('office.treasury.property_tax_settings.statutes.destroy', $statute));

        $response->assertRedirect(route('office.treasury.property_tax_settings.statutes.index'));
        $this->assertDatabaseMissing('property_tax_statutes', ['id' => $statute->id]);
    }
}

<?php

namespace Tests\Office\Feature;

use App\Counter\Models\CounterUser;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use Database\Seeders\TenantSeeder;
use Tests\TenantTestCase;

class TenantSeederTest extends TenantTestCase
{
    public function test_it_seeds_demo_users_and_property_tax_data(): void
    {
        $this->seed(TenantSeeder::class);

        $this->assertTrue(OfficeUser::where('username', 'prueba')->exists());
        $this->assertTrue(CounterUser::where('email', 'contribuyente@ams.com')->exists());
        $this->assertGreaterThan(0, Property::count());
    }
}

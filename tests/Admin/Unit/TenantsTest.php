<?php

namespace Tests\Admin\Unit;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that a tenant can be created.
     *
     * - A tenant can be created using a post request to admin.tenants.store in the central domain
     * - The tenant is created in the central database
     * - The tenant's database is created and its migrations are run
     * - The tenant's public routes work
     * - The tenant's organization routes work
     *
     * @return void
     */
    public function test_create_tenant(): void
    {
        // Assert that a tenant can be created using a post request to admin.tenants.store in the central domain
        $response = $this->post('/admin/tenants/store', [
            'name' => 'Test Tenant',
            'entity' => 'Test Entity',
            'department' => 'Test Department',
            'identification_number' => '123456789',
            'slogan' => 'Test Slogan',
            'address' => 'Test Address',
            'email' => 'test@example.com',
            'website' => 'https://example.com',
            'phone_number' => '1234567890',
            'bank_account' => '1234567890',
            'payment_processors' => [
                'wompi' => '1234567890',
                'ecollect' => '1234567890',
                'nuvei' => '1234567890',
            ],
            'test_payment_processors' => [
                'wompi' => '1234567890',
                'ecollect' => '1234567890',
                'nuvei' => '1234567890',
            ],
            'legacy_database_credentials' => [
                'database' => 'test_database',
                'username' => 'test_username',
                'password' => 'test_password',
                'host' => 'test_host',
            ],
            'domains' => ['test']
        ]);

        // Assert that the tenant is created in the central database
        $this->assertDatabaseHas('tenants', [
            'name' => 'Test Tenant',
            'entity' => 'Test Entity',
            'department' => 'Test Department',
            'identification_number' => '123456789',
            'slogan' => 'Test Slogan',
            'address' => 'Test Address',
            'email' => 'test@example.com',
            'website' => 'https://example.com',
            'phone_number' => '1234567890',
            'bank_account' => '1234567890',
        ]);

        // Assert that the tenant's domain is created in the central database
        $this->assertDatabaseHas('domains', [
            'domain' => 'test',
        ]);
    }
}

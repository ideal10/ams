<?php

namespace Tests;

use App\Models\Tenant;

class TestTenantCase extends TestCase
{
    protected $tenancy = false;
    protected $tenant;

    public function setUp(): void
    {
        parent::setUp();

        if ($this->tenancy) {
            $this->initializeTenancy();
        }
    }

    public function tearDown(): void
    {
        if ($this->tenancy) {
            $this->tenant->delete();
        }

        parent::tearDown();
    }

    public function initializeTenancy()
    {
        $this->tenant = Tenant::create([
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

        tenancy()->initialize($this->tenant);
    }
}

<?php

namespace Tests;

use App\Models\Tenant;
use Database\Factories\TenantFactory;

class TenantTestCase extends TestCase
{
    protected ?Tenant $tenant = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->initializeTenancy();
    }

    protected function tearDown(): void
    {
        tenancy()->end();

        config([
            'tenancy.queue_database_deletion' => null,
        ]);

        $this->tenant?->delete();

        parent::tearDown();
    }

    public function initializeTenancy()
    {
        $this->artisan('migrate:fresh');

        config([
            'tenancy.queue_database_creation' => false,
        ]);

        $this->tenant = TenantFactory::new()->create();

        $this->tenant->domains()->create([
            'domain' => 'testing',
        ]);

        tenancy()->initialize($this->tenant);

        $tenantHost = 'testing.'.config('tenancy.central_domains')[0];
        $this->baseUrl = "http://{$tenantHost}";
        $this->app['url']->forceRootUrl("http://{$tenantHost}");
    }
}

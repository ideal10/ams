<?php

namespace Tests;

use App\Models\Tenant;
use Database\Factories\TenantFactory;
use Illuminate\Support\Str;

class TenantTestCase extends TestCase
{
    protected ?Tenant $tenant = null;

    protected ?string $tenantId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->initializeTenancy();
    }

    protected function tearDown(): void
    {
        tenancy()->end();

        Tenant::find($this->tenantId)?->delete();

        parent::tearDown();
    }

    public function initializeTenancy()
    {
        $this->artisan('migrate:fresh');

        config([
            'tenancy.queue_database_creation' => false,
        ]);

        $this->tenantId = (string) Str::ulid();

        $this->tenant = TenantFactory::new()->create(['id' => $this->tenantId]);

        $this->tenant->domains()->create([
            'domain' => 'testing',
        ]);

        tenancy()->initialize($this->tenant);

        $tenantHost = 'testing.'.config('tenancy.central_domains')[0];
        $this->baseUrl = "http://{$tenantHost}";
        $this->app['url']->forceRootUrl("http://{$tenantHost}");
    }
}

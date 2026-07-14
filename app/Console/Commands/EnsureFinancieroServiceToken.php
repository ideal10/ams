<?php

namespace App\Console\Commands;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Illuminate\Console\Command;

class EnsureFinancieroServiceToken extends Command
{
    protected $signature = 'financiero:ensure-service-token
        {tenant : Tenant id or domain}
        {--scheme=http : AMS_API_SCHEME financiero should connect with}
        {--host=laravel.test : AMS_API_HOST financiero should connect with}';

    protected $description = 'Mint a fresh financiero service-principal token for a tenant and print the financiero-side command to configure .env.ams with it';

    public function handle(): int
    {
        $tenantIdOrDomain = $this->argument('tenant');

        $tenant = Tenant::find($tenantIdOrDomain)
            ?? Tenant::whereRelation('domains', 'domain', $tenantIdOrDomain)->first();

        if (! $tenant) {
            $this->error("No tenant found matching id or domain [{$tenantIdOrDomain}].");

            return self::FAILURE;
        }

        $domain = $tenant->domains()->first()?->domain ?? $tenantIdOrDomain;

        FinancieroServicePrincipal::where('tenant_id', $tenant->id)->get()->each->delete();

        $principal = FinancieroServicePrincipal::create([
            'tenant_id' => $tenant->id,
            'name' => 'financiero-dev',
        ]);

        $token = $principal->createToken('financiero-dev', [
            'property-tax:read',
            'property-tax:write',
            'payroll:read',
        ])->plainTextToken;

        $this->info("Token minted for tenant [{$domain}]. Run this in financiero to write .env.ams:");
        $this->newLine();
        $this->line(sprintf(
            'php ams-configure --tenant=%s --scheme=%s --host=%s --tenancy-host=%s.localhost --token=%s',
            $domain,
            $this->option('scheme'),
            $this->option('host'),
            $domain,
            $token,
        ));

        return self::SUCCESS;
    }
}

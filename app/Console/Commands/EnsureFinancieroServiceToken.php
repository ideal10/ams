<?php

namespace App\Console\Commands;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

class EnsureFinancieroServiceToken extends Command
{
    protected $signature = 'financiero:ensure-service-token
        {tenant : Tenant id or domain}
        {--scheme= : AMS_SCHEME financiero should connect with}
        {--host= : AMS_HOST financiero should connect with}
        {--port= : AMS_PORT financiero should connect with}';

    protected $description = 'Mint a fresh financiero service-principal token for a tenant and print the financiero-side command to configure .env with it';

    public function handle(): int
    {
        $tenantIdOrDomain = $this->argument('tenant');

        foreach (['scheme', 'host', 'port'] as $option) {
            if (! $this->option($option)) {
                $this->error("Missing required option --{$option}.");

                return self::FAILURE;
            }
        }

        $tenant = Tenant::find($tenantIdOrDomain)
            ?? Tenant::whereRelation('domains', 'domain', $tenantIdOrDomain)->first();

        if (! $tenant) {
            $this->error("No tenant found matching id or domain [{$tenantIdOrDomain}].");

            return self::FAILURE;
        }

        $domain = $tenant->domains()->first()?->domain ?? $tenantIdOrDomain;

        // Domains are stored as bare subdomain labels (e.g. "demo"); the
        // tenancy middleware resolves the tenant by stripping the central
        // domain suffix off the incoming Host header, so the Host financiero
        // sends must be the full "{subdomain}.{central domain}" form.
        if (! str_contains($domain, '.')) {
            $domain .= '.'.Arr::first(config('tenancy.central_domains'));
        }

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

        $this->info("Token minted for tenant [{$domain}]. Run this in financiero to write .env:");
        $this->newLine();
        $this->line(sprintf(
            'php ams-configure --scheme="%s" --host="%s" --port="%s" --tenant-domain="%s" --token="%s"',
            $this->option('scheme'),
            $this->option('host'),
            $this->option('port'),
            $domain,
            $token,
        ));

        return self::SUCCESS;
    }
}

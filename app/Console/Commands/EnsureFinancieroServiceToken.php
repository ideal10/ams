<?php

namespace App\Console\Commands;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Illuminate\Console\Command;

class EnsureFinancieroServiceToken extends Command
{
    protected $signature = 'financiero:ensure-service-token {tenant : Tenant id or domain} {--output= : File path to write the plaintext token to, instead of stdout}';

    protected $description = 'Mint a fresh financiero service-principal token for a tenant, replacing any existing one for that tenant';

    public function handle(): int
    {
        $tenantIdOrDomain = $this->argument('tenant');

        $tenant = Tenant::find($tenantIdOrDomain)
            ?? Tenant::whereRelation('domains', 'domain', $tenantIdOrDomain)->first();

        if (! $tenant) {
            $this->error("No tenant found matching id or domain [{$tenantIdOrDomain}].");

            return self::FAILURE;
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

        if ($outputPath = $this->option('output')) {
            file_put_contents($outputPath, $token);
            $this->info("Token written to {$outputPath}");

            return self::SUCCESS;
        }

        $this->line($token);

        return self::SUCCESS;
    }
}

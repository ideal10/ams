<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Shows and switches the features of `TenantFeature` per tenant. Every feature
 * is off until it is turned on here. Turning on `tenant-settings` first runs
 * `tenants:copy-settings` for the tenant.
 */
class ManageTenantFeatures extends Command
{
    protected $signature = 'tenants:feature
        {feature? : The feature to switch (omit to list every feature)}
        {--tenant=* : Tenant IDs (defaults to every tenant)}
        {--on : Turn the feature on}
        {--off : Turn the feature off}';

    protected $description = 'List or switch the features each tenant has turned on';

    public function handle(): int
    {
        $tenants = $this->option('tenant') === []
            ? Tenant::query()->orderBy('id')->get()
            : Tenant::query()->whereIn('id', $this->option('tenant'))->orderBy('id')->get();

        if ($this->option('tenant') !== [] && $tenants->count() !== count($this->option('tenant'))) {
            $this->error('Unknown tenant: '.implode(', ', array_diff($this->option('tenant'), $tenants->modelKeys())));

            return self::FAILURE;
        }

        if ($this->argument('feature') === null) {
            $this->table(
                ['Tenant', ...array_map(fn (TenantFeature $feature): string => $feature->value, TenantFeature::cases())],
                $tenants->map(fn (Tenant $tenant): array => [
                    $tenant->id,
                    ...array_map(fn (TenantFeature $feature): string => $feature->active($tenant) ? 'on' : 'off', TenantFeature::cases()),
                ])->all(),
            );

            return self::SUCCESS;
        }

        $feature = TenantFeature::tryFrom($this->argument('feature'));

        if ($feature === null) {
            $this->error('Unknown feature. Use one of: '.implode(', ', array_column(TenantFeature::cases(), 'value')));

            return self::FAILURE;
        }

        if ($this->option('on') === $this->option('off')) {
            $this->error('Pass exactly one of --on or --off.');

            return self::FAILURE;
        }

        foreach ($tenants as $tenant) {
            // The tenant database's copy must be complete before it is read;
            // the copy only fills values the tenant does not have yet.
            if ($this->option('on') && $feature === TenantFeature::TenantSettings
                && $this->call('tenants:copy-settings', ['--tenant' => [$tenant->id]]) !== self::SUCCESS) {
                $this->error("{$tenant->id}: settings could not be copied, {$feature->value} left off");

                return self::FAILURE;
            }

            $this->option('on') ? $feature->activate($tenant) : $feature->deactivate($tenant);

            $this->info("{$tenant->id}: {$feature->value} ".($this->option('on') ? 'on' : 'off'));
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Enums\TenantFeatureSwitchOutcome;
use App\Models\Tenant;
use App\Services\TenantFeatureSwitcher;
use Illuminate\Console\Command;

/**
 * Shows and switches the features of `TenantFeature` per tenant. Every feature
 * is off until it is turned on here (or in the Admin's feature screens).
 * Switching goes through `TenantFeatureSwitcher`: turning on
 * `tenant-settings` first runs `tenants:copy-settings` for the tenant, and
 * every switch is logged.
 */
class ManageTenantFeatures extends Command
{
    protected $signature = 'tenants:feature
        {feature? : The feature to switch (omit to list every feature)}
        {--tenant=* : Tenant IDs (defaults to every tenant)}
        {--on : Turn the feature on}
        {--off : Turn the feature off}';

    protected $description = 'List or switch the features each tenant has turned on';

    public function handle(TenantFeatureSwitcher $switcher): int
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
            // Kept as before for operators: a feature in FEATURES_FORCE_OFF
            // can still be stored, ready for when it leaves the list.
            $outcome = $switcher->switch($feature, $tenant, (bool) $this->option('on'), output: $this->output, evenIfForcedOff: true);

            if ($outcome === TenantFeatureSwitchOutcome::SettingsNotCopied) {
                $this->error("{$tenant->id}: settings could not be copied, {$feature->value} left off");

                return self::FAILURE;
            }

            $this->info("{$tenant->id}: {$feature->value} ".($this->option('on') ? 'on' : 'off'));
        }

        return self::SUCCESS;
    }
}

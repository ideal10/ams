<?php

namespace App\Services;

use App\Enums\TenantFeature;
use App\Enums\TenantFeatureSwitchOutcome;
use App\Models\AdminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Turns a `TenantFeature` on or off for a tenant, for `tenants:feature` and
 * the Admin's feature screens alike:
 *
 * - a feature in `FEATURES_FORCE_OFF` is refused (unless the caller allows
 *   it), since storing it would change nothing until it leaves the list;
 * - every switch that changes something is logged on the tenant in the
 *   central activity log, with the Admin user who made it when there is one.
 */
class TenantFeatureSwitcher
{
    public function switch(
        TenantFeature $feature,
        Tenant $tenant,
        bool $on,
        ?AdminUser $causer = null,
        ?OutputInterface $output = null,
        bool $evenIfForcedOff = false,
    ): TenantFeatureSwitchOutcome {
        if ($feature->forcedOff() && ! $evenIfForcedOff) {
            return TenantFeatureSwitchOutcome::ForcedOff;
        }

        $wasOn = $feature->active($tenant);

        $on ? $feature->activate($tenant) : $feature->deactivate($tenant);

        if ($wasOn !== $on) {
            $this->log($feature, $tenant, $wasOn, $on, $causer);
        }

        return TenantFeatureSwitchOutcome::Switched;
    }

    /**
     * An "updated" activity on the tenant naming the feature, its value
     * before and after ("encendida", "apagada").
     */
    private function log(TenantFeature $feature, Tenant $tenant, bool $wasOn, bool $on, ?AdminUser $causer): void
    {
        $field = "funcionalidad {$feature->value}";
        $state = fn (bool $value): string => $value ? 'encendida' : 'apagada';

        $activity = activity($tenant->auditLogName())
            ->event('updated')
            ->performedOn($tenant)
            ->withChanges([
                'attributes' => [$field => $state($on)],
                'old' => [$field => $state($wasOn)],
            ])
            ->withProperties(['feature' => $feature->value, 'on' => $on]);

        if ($causer !== null) {
            $activity->causedBy($causer);
        } else {
            $activity->causedByAnonymous()->withProperty('source', 'system');
        }

        $activity->log('updated');
    }
}

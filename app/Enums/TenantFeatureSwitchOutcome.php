<?php

namespace App\Enums;

/**
 * What came of switching a `TenantFeature` for a tenant
 * (`TenantFeatureSwitcher`).
 */
enum TenantFeatureSwitchOutcome: string
{
    /** The feature is now on or off, as asked. */
    case Switched = 'switched';

    /** Refused: `FEATURES_FORCE_OFF` keeps it off for every tenant. */
    case ForcedOff = 'forced-off';

    /** `tenants:copy-settings` failed, so `tenant-settings` was left off. */
    case SettingsNotCopied = 'settings-not-copied';

    public function succeeded(): bool
    {
        return $this === self::Switched;
    }
}

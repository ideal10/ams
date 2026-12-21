<?php

namespace App\Enums;

use App\Models\Tenant;
use Laravel\Pennant\Feature;

/**
 * Features a tenant turns on once it is ready for them, so code can reach
 * `main` and be deployed while every tenant keeps today's behaviour.
 *
 * Every feature is off until an operator turns it on for a tenant
 * (`tenants:feature`). `FEATURES_FORCE_OFF` (comma-separated values) turns
 * features off for every tenant, whatever was stored.
 *
 * Flags are scoped by the tenant id as a plain string, not the model, so a
 * stored flag survives the model being moved or given a morph alias.
 */
enum TenantFeature: string
{
    /** Writes the taxpayer account ledger and shows its screens. */
    case TreasuryLedger = 'treasury-ledger';

    /** Sends Financiero bookings through the posting log (outbox, retries, reversals) instead of the per-document jobs. */
    case FinancieroPostingLog = 'financiero-posting-log';

    /**
     * The tenant's Financiero runs its `main` line: it takes the booking
     * cycle and the staff document on vouchers, and reverses electronic
     * payments. Not an API version; the API is v1 either way.
     */
    case FinancieroMainLine = 'financiero-main-line';

    /**
     * Reads the entity's business data and payment settings from its tenant
     * database and lets its staff edit them in Office. Off, they are read
     * from the central database and edited in Admin, as before. Both copies
     * are written either way, so the flag can be turned back off.
     */
    case TenantSettings = 'tenant-settings';

    public function label(): string
    {
        return match ($this) {
            self::TreasuryLedger => 'Registro de cuenta del contribuyente',
            self::FinancieroPostingLog => 'Registro de contabilizaciones en Financiero',
            self::FinancieroMainLine => 'Financiero actualizado (línea main)',
            self::TenantSettings => 'Datos de la entidad en su propia base de datos',
        };
    }

    /**
     * Whether the feature is on for the tenant (the current one by default).
     * Outside a tenant every feature is off.
     */
    public function active(?Tenant $tenant = null): bool
    {
        $tenant ??= tenant();

        if ($tenant === null || $this->forcedOff()) {
            return false;
        }

        return Feature::for(self::scope($tenant))->active($this->value);
    }

    public function activate(Tenant $tenant): void
    {
        Feature::for(self::scope($tenant))->activate($this->value);
    }

    public function deactivate(Tenant $tenant): void
    {
        Feature::for(self::scope($tenant))->deactivate($this->value);
    }

    public static function scope(Tenant $tenant): string
    {
        return 'tenant:'.$tenant->getTenantKey();
    }

    /**
     * Registers every feature with Pennant, off by default.
     */
    public static function define(): void
    {
        foreach (self::cases() as $feature) {
            Feature::define($feature->value, fn (mixed $scope): bool => false);
        }
    }

    private function forcedOff(): bool
    {
        return in_array($this->value, config('features.force_off', []), true);
    }
}

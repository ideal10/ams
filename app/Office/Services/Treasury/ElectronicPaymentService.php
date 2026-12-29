<?php

namespace App\Office\Services\Treasury;

use App\Enums\TenantFeature;
use App\Models\ElectronicPaymentSetting;
use App\Models\Tenant;
use App\Office\Models\Treasury\EntityElectronicPaymentSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Electronic Payment Orchestrator
 *
 * Surfaces the active payment settings for the current tenant and resolves
 * the correct concrete payment service for a given setting. The settings are
 * the central rows until the tenant turns on `tenant-settings`, and the
 * tenant database's copy of them after that.
 */
class ElectronicPaymentService
{
    public function availableSettings(): Collection
    {
        return $this->settings()
            ->where('is_active', true)
            ->latest()
            ->get()
            ->unique('type')
            ->values();
    }

    public function latestSettingForType(string $type): ?ElectronicPaymentSetting
    {
        return $this->settings()
            ->where('type', $type)
            ->where('is_active', true)
            ->latest()
            ->first();
    }

    /**
     * @return Builder<EntityElectronicPaymentSetting>|HasMany<ElectronicPaymentSetting, Tenant>
     */
    private function settings(): Builder|HasMany
    {
        return TenantFeature::TenantSettings->active()
            ? EntityElectronicPaymentSetting::query()
            : tenant()->electronicPaymentSettings();
    }

    public function resolveService(ElectronicPaymentSetting $setting): ElectronicPaymentGateway
    {
        return match ($setting->type) {
            'ecollect' => app(EcollectElectronicPaymentService::class, ['settings' => $setting]),
            'wompi' => app(WompiElectronicPaymentService::class, ['settings' => $setting]),
            default => throw new \InvalidArgumentException("Unsupported payment service type: {$setting->type}"),
        };
    }
}

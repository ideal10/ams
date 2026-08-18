<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;
use Illuminate\Support\Collection;

/**
 * Electronic Payment Orchestrator
 *
 * Surfaces the active payment settings for the current tenant and resolves
 * the correct concrete payment service for a given setting.
 */
class ElectronicPaymentService
{
    public function availableSettings(): Collection
    {
        $tenantId = tenant()->id;

        return tenancy()->central(
            fn () => ElectronicPaymentSetting::where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->latest()
                ->get()
        )->unique('type')->values();
    }

    public function latestSettingForType(string $type): ?ElectronicPaymentSetting
    {
        $tenantId = tenant()->id;

        return tenancy()->central(
            fn () => ElectronicPaymentSetting::where('tenant_id', $tenantId)
                ->where('type', $type)
                ->where('is_active', true)
                ->latest()
                ->first()
        );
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

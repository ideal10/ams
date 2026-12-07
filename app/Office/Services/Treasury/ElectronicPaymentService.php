<?php

namespace App\Office\Services\Treasury;

use App\Office\Models\Treasury\ElectronicPaymentSetting;
use Illuminate\Support\Collection;

/**
 * Electronic Payment Orchestrator
 *
 * Surfaces the active payment settings of the current tenant's database and resolves
 * the correct concrete payment service for a given setting.
 */
class ElectronicPaymentService
{
    public function availableSettings(): Collection
    {
        return ElectronicPaymentSetting::where('is_active', true)
            ->latest()
            ->get()
            ->unique('type')
            ->values();
    }

    public function latestSettingForType(string $type): ?ElectronicPaymentSetting
    {
        return ElectronicPaymentSetting::where('type', $type)
            ->where('is_active', true)
            ->latest()
            ->first();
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

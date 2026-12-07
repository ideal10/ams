<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreElectronicPaymentSettingRequest;
use App\Http\Requests\UpdateElectronicPaymentSettingRequest;
use App\Models\Tenant;
use App\Office\Models\Treasury\ElectronicPaymentSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin management of the electronic payment settings. They live in each
 * tenant's own database, so every write runs inside that tenant, and the
 * index aggregates them by visiting every tenant (the explicit cross-tenant
 * case `docs/architecture.md` allows).
 */
class ElectronicPaymentSettingController extends Controller
{
    protected const INERTIA_PREFIX = 'electronic-payment-settings';

    protected const ROUTE_PREFIX = 'admin.electronic-payment-settings';

    public function index(): Response
    {
        $settings = collect();
        $unreachableTenants = [];

        foreach (Tenant::orderBy('name')->get() as $tenant) {
            try {
                $settings = $settings->concat($tenant->run(
                    fn (): Collection => ElectronicPaymentSetting::all()->map(
                        fn (ElectronicPaymentSetting $setting): array => $this->present($setting, $tenant)
                    )
                ));
            } catch (Throwable) {
                $unreachableTenants[] = ['id' => $tenant->id, 'name' => $tenant->name];
            }
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'settings' => $settings->values(),
            'unreachableTenants' => $unreachableTenants,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreElectronicPaymentSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Tenant::findOrFail($validated['tenant_id'])->run(function () use ($validated): void {
            $setting = new ElectronicPaymentSetting([
                'type' => $validated['type'],
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $setting->test_mode = $validated['test_mode'] ?? false;

            foreach (Arr::except($validated, ['tenant_id', 'type', 'is_active', 'test_mode']) as $key => $value) {
                $setting->{$key} = $value;
            }

            $setting->save();
        });

        return to_route(static::ROUTE_PREFIX.'.index')
            ->with('admin.success', 'Electronic payment setting created successfully.');
    }

    public function edit(Tenant $tenant, int $setting): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'setting' => $tenant->run(fn (): array => $this->present(ElectronicPaymentSetting::findOrFail($setting), $tenant)),
        ]);
    }

    public function update(UpdateElectronicPaymentSettingRequest $request, Tenant $tenant, int $setting): RedirectResponse
    {
        $validated = $request->validated();

        $tenant->run(function () use ($validated, $setting): void {
            $electronicPaymentSetting = ElectronicPaymentSetting::findOrFail($setting);

            $electronicPaymentSetting->type = $validated['type'];
            $electronicPaymentSetting->is_active = $validated['is_active'] ?? true;
            $electronicPaymentSetting->test_mode = $validated['test_mode'] ?? false;

            foreach (Arr::except($validated, ['type', 'is_active', 'test_mode']) as $key => $value) {
                $electronicPaymentSetting->{$key} = $value;
            }

            $electronicPaymentSetting->save();
        });

        return to_route(static::ROUTE_PREFIX.'.index')
            ->with('admin.success', 'Electronic payment setting updated successfully.');
    }

    public function destroy(Tenant $tenant, int $setting): RedirectResponse
    {
        $tenant->run(fn () => ElectronicPaymentSetting::findOrFail($setting)->delete());

        return back()->with('admin.success', 'Electronic payment setting deleted successfully.');
    }

    /**
     * The setting with its credentials flattened to top-level keys, plus the
     * tenant it belongs to (which is not part of the tenant's own row).
     *
     * @return array<string, mixed>
     */
    private function present(ElectronicPaymentSetting $setting, Tenant $tenant): array
    {
        return array_merge($setting->toArray(), $setting->settings ?? [], [
            'tenant_id' => $tenant->id,
            'tenant' => ['id' => $tenant->id, 'name' => $tenant->name],
        ]);
    }
}

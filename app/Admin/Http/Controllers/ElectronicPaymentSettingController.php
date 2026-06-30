<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Http\Requests\StoreElectronicPaymentSettingRequest;
use App\Admin\Http\Requests\UpdateElectronicPaymentSettingRequest;
use App\Admin\Models\ElectronicPaymentSetting;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ElectronicPaymentSettingController extends Controller
{
    protected const INERTIA_PREFIX = 'electronic-payment-settings';

    protected const ROUTE_PREFIX = 'admin.electronic-payment-settings';

    public function index(): Response
    {
        $settings = ElectronicPaymentSetting::with('tenant')
            ->get()
            ->map(fn (ElectronicPaymentSetting $s) => array_merge($s->toArray(), $s->settings ?? []));

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['settings' => $settings]);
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

        $setting = new ElectronicPaymentSetting([
            'tenant_id' => $validated['tenant_id'],
            'type' => $validated['type'],
            'is_active' => $validated['is_active'] ?? true,
        ]);
        $setting->test_mode = $validated['test_mode'] ?? false;
        $setting->entity_code = $validated['entity_code'];
        $setting->api_key = $validated['api_key'];
        $setting->service_code = $validated['service_code'];
        $setting->save();

        return to_route(static::ROUTE_PREFIX.'.index')
            ->with('admin.success', 'Electronic payment setting created successfully.');
    }

    public function edit(ElectronicPaymentSetting $electronicPaymentSetting): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'setting' => array_merge($electronicPaymentSetting->toArray(), $electronicPaymentSetting->settings ?? []),
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateElectronicPaymentSettingRequest $request, ElectronicPaymentSetting $electronicPaymentSetting): RedirectResponse
    {
        $validated = $request->validated();

        $electronicPaymentSetting->tenant_id = $validated['tenant_id'];
        $electronicPaymentSetting->type = $validated['type'];
        $electronicPaymentSetting->is_active = $validated['is_active'] ?? true;
        $electronicPaymentSetting->test_mode = $validated['test_mode'] ?? false;
        $electronicPaymentSetting->entity_code = $validated['entity_code'];
        $electronicPaymentSetting->api_key = $validated['api_key'];
        $electronicPaymentSetting->service_code = $validated['service_code'];
        $electronicPaymentSetting->save();

        return to_route(static::ROUTE_PREFIX.'.index')
            ->with('admin.success', 'Electronic payment setting updated successfully.');
    }

    public function destroy(ElectronicPaymentSetting $electronicPaymentSetting): RedirectResponse
    {
        $electronicPaymentSetting->delete();

        return back()->with('admin.success', 'Electronic payment setting deleted successfully.');
    }
}

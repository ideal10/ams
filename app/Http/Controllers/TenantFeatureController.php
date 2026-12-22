<?php

namespace App\Http\Controllers;

use App\Enums\TenantFeature;
use App\Enums\TenantFeatureSwitchOutcome;
use App\Models\Tenant;
use App\Services\TenantFeatureSwitcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sistema → Funcionalidades: every tenant against every `TenantFeature`.
 * Changes are collected in the browser and saved together, confirmed with
 * the user's password; each goes through `TenantFeatureSwitcher`, the same
 * path as `tenants:feature`. The Tenants page saves its single switches
 * here too.
 */
class TenantFeatureController extends Controller
{
    public function index(): Response
    {
        $tenants = Tenant::query()
            ->with('entityRecord:id,slug,name,tenant_id')
            ->orderBy('name')
            ->get(['id', 'name']);

        $active = TenantFeature::activeByTenant($tenants);

        return Inertia::render('tenant-features/Index', [
            'tenants' => $tenants->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'entity' => $tenant->entityRecord?->name,
                'features' => $active[$tenant->id] ?? [],
            ])->values(),
            'features' => TenantFeature::options(),
        ]);
    }

    /**
     * Applies the changes in order. The ones that cannot be applied (a
     * feature forced off, settings that could not be copied) are reported
     * in the error flash; the rest are saved.
     */
    public function update(Request $request, TenantFeatureSwitcher $switcher): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'current_password:admin'],
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.tenant_id' => ['required', 'string', Rule::exists(Tenant::class, 'id')],
            'changes.*.feature' => ['required', Rule::enum(TenantFeature::class)],
            'changes.*.on' => ['required', 'boolean'],
        ], [], [
            'changes.*.tenant_id' => 'tenant',
            'changes.*.feature' => __('funcionalidad'),
        ]);

        $tenants = Tenant::query()->whereIn('id', array_column($validated['changes'], 'tenant_id'))->get()->keyBy('id');
        $applied = 0;
        $failures = [];

        foreach ($validated['changes'] as $change) {
            $tenant = $tenants[$change['tenant_id']];
            $feature = TenantFeature::from($change['feature']);
            $on = (bool) $change['on'];

            $outcome = $switcher->switch($feature, $tenant, $on, $request->user('admin'));

            if ($outcome->succeeded()) {
                $applied++;

                continue;
            }

            $failures[] = "{$tenant->name}: {$feature->value} — ".match ($outcome) {
                TenantFeatureSwitchOutcome::ForcedOff => __('está apagada para todos por FEATURES_FORCE_OFF'),
                TenantFeatureSwitchOutcome::SettingsNotCopied => __('no se pudieron copiar los datos de la entidad, quedó apagada'),
            };
        }

        $response = back();

        if ($applied > 0) {
            $response->with('admin.status', trans_choice(':count cambio guardado.|:count cambios guardados.', $applied));
        }

        if ($failures !== []) {
            $response->with('admin.error', __('No se aplicó: :changes', ['changes' => implode('; ', $failures)]));
        }

        return $response;
    }
}

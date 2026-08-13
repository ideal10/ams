<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EconomicActivityController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/ica-tax-settings/economic-activities';

    protected const ROUTE_PREFIX = 'private.treasury.ica_tax_settings.economic_activities';

    public function index(): Response
    {
        $filter_version = request('version');

        $economicActivities = EconomicActivity::query()
            ->when($filter_version, fn ($q) => $q->where('version', $filter_version))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        $versions = EconomicActivity::query()->distinct()->orderByDesc('version')->pluck('version');

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'economicActivities' => $economicActivities,
            'versions' => $versions,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'rate' => 'required|numeric|min:0',
            'division_code' => 'nullable|string|max:255',
            'group_code' => 'nullable|string|max:255',
            'section_code' => 'nullable|string|max:255',
            'version' => 'required|integer|min:1',
        ]);

        EconomicActivity::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Actividad económica creada correctamente.');
    }

    public function edit(EconomicActivity $economic_activity): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['economicActivity' => $economic_activity]);
    }

    public function update(Request $request, EconomicActivity $economic_activity): RedirectResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'rate' => 'required|numeric|min:0',
            'division_code' => 'nullable|string|max:255',
            'group_code' => 'nullable|string|max:255',
            'section_code' => 'nullable|string|max:255',
            'version' => 'required|integer|min:1',
        ]);

        $economic_activity->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Actividad económica actualizada correctamente.');
    }

    public function activeToggle(EconomicActivity $economic_activity): RedirectResponse
    {
        $economic_activity->toggleActive();

        return back();
    }

    public function destroy(EconomicActivity $economic_activity): RedirectResponse
    {
        $economic_activity->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Actividad económica eliminada correctamente.');
    }
}

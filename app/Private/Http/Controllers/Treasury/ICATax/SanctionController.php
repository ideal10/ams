<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ICATax\Sanction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SanctionController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/ica-tax-settings/sanctions';

    protected const ROUTE_PREFIX = 'private.treasury.ica_tax_settings.sanctions';

    public function index(): Response
    {
        $sanctions = Sanction::query()->orderBy('name')->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['sanctions' => $sanctions]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'rate' => 'required|numeric|min:0',
            'legacy_sanction_id' => 'nullable|string|max:255',
        ]);

        Sanction::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Sanción creada correctamente.');
    }

    public function edit(Sanction $sanction): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['sanction' => $sanction]);
    }

    public function update(Request $request, Sanction $sanction): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'rate' => 'required|numeric|min:0',
            'legacy_sanction_id' => 'nullable|string|max:255',
        ]);

        $sanction->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Sanción actualizada correctamente.');
    }

    public function activeToggle(Sanction $sanction): RedirectResponse
    {
        $sanction->toggleActive();

        return back();
    }

    public function destroy(Sanction $sanction): RedirectResponse
    {
        $sanction->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Sanción eliminada correctamente.');
    }
}

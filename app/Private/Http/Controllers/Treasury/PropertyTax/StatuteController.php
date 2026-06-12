<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Private\Models\Treasury\PropertyTax\Statute;

class StatuteController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/Statute';
    protected const ROUTE_PREFIX = 'org.treasury.property_tax_settings.property_tax_statutes';

    public function index(): Response
    {
        $statutes = Statute::query()
            ->orderByDesc('applies_from_year')
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['statutes' => $statutes]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
        ]);

        Statute::create($validated);

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Statute created successfully.');
    }

    public function edit(Statute $statute): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['statute' => $statute]);
    }

    public function update(Request $request, Statute $statute): RedirectResponse
    {
        $validated = $request->validate([
        ]);

        $statute->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Statute updated successfully.');
    }

    public function destroy(Statute $statute)
    {
        $statute->forceDelete();

        return to_route(static::ROUTE_PREFIX . '.index')->with('success', 'Statute deleted successfully.');
    }
}

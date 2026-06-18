<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyTypeController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/property-types';

    protected const ROUTE_PREFIX = 'private.treasury.property_tax_settings.property_types';

    public function index(): Response
    {
        $propertyTypes = PropertyType::withTrashed()
            ->paginate(15);

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['propertyTypes' => $propertyTypes]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:property_types,code',
        ]);

        PropertyType::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(PropertyType $propertyType): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['propertyType' => $propertyType]);
    }

    public function update(Request $request, PropertyType $propertyType)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:property_types,code,'.$propertyType->id,
        ]);

        $propertyType->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function trashedToggle(PropertyType $propertyType): RedirectResponse
    {
        if ($propertyType->trashed()) {
            $propertyType->restore();
        } else {
            $propertyType->delete();
        }

        return back();
    }

    public function destroy(PropertyType $propertyType)
    {
        // TODO: forceDelete should go here if needed
    }
}

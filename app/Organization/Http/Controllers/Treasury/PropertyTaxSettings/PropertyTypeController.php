<?php

namespace App\Organization\Http\Controllers\Treasury\PropertyTaxSettings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyType;

class PropertyTypeController extends Controller
{
    public function index(): Response
    {
        $propertyTypes = PropertyType::withTrashed()
            ->paginate(15);

        return Inertia::render('treasury/property-tax-settings/PropertyType/Index', ['propertyTypes' => $propertyTypes]);
    }

    public function create(): Response
    {
        return Inertia::render('treasury/property-tax-settings/PropertyType/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:property_types,code'
        ]);

        PropertyType::create($request->validated());

        return to_route('org.treasury.property_tax_settings.property_types.index');
    }

    public function edit(PropertyType $propertyType): Response
    {
        return Inertia::render('treasury/property-tax-settings/PropertyType/Edit', ['propertyType' => $propertyType]);
    }

    public function update(Request $request, PropertyType $propertyType)
    {
        $propertyType->update($request->validated());

        return to_route('org.treasury.property_tax_settings.property_types.index');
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

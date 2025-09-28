<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\Property;

class PropertyController extends Controller
{
    protected const INERTIA_PREFIX = 'Treasury/Property';
    protected const ROUTE_PREFIX = 'org.treasury.properties';

    public function index(Request $request)
    {
        $to_route = $request->input('to_route');
        $filter_search = $request->input('search');

        $properties = Property::withTrashed()
            ->when($filter_search, fn ($q) =>
                $q->where('id', $filter_search)
                    ->orWhere('registration_number', 'like', "%{$filter_search}%")
                    ->orWhere('cadastral_code', 'like', "%{$filter_search}%")
                    ->orWhereHas('records', fn ($q) => $q->where('address', 'like', "%{$filter_search}%"))
                    ->orWhereHas('owners', fn ($q) =>
                        $q->where('document_number', 'like', "%{$filter_search}%")
                            ->orWhere('name', 'like', "%{$filter_search}%")
                    )
            )
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['properties' => $properties, 'to_route' => $to_route]);
    }

    public function create() //: Response
    {
        return back(); //Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function show(Request $request, Property $property): Response
    {
        $filter_record_year = $request->query('record_year');

        $records = $property->records()
            ->latest()
            ->when($filter_record_year, fn($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_document = $request->query('owner_document');

        $owners = $property->owners()
            ->latest()
            ->orderByDesc('order')
            ->when($filter_owner_year, fn($q) => $q->inYear($filter_owner_year))
            ->when($filter_owner_order, fn($q) => $q->where('order', $filter_owner_order))
            ->when($filter_owner_name, fn($q) => $q->where('name', 'like', "%{$filter_owner_name}%"))
            ->when($filter_owner_document, fn($q) => $q->where('document_number', 'like', "%{$filter_owner_document}%"))
            ->paginate(5, pageName: 'owners')
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Show', [
            'property' => $property,
            'records' => $records,
            'owners' => $owners
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0'
        ]);

        Property::create($validated);

        return to_route('org.treasury.interest_rates.index');
    }

    public function edit(Property $property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['Property' => $property]);
    }

    public function update(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0'
        ]);

        $property->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function trashedToggle(Property $property): RedirectResponse
    {
        if ($property->trashed()) {
            $property->restore();
        } else {
            $property->delete();
        }

        return back();
    }

    public function destroy(Property $property)
    {
        // TODO: forceDelete should go here if needed
    }
}

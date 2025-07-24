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
        $perPage = $request->input('perPage', 15);
        $filterSearch = $request->input('search');

        $properties = Property::withTrashed()
            ->when($filterSearch, fn ($q) =>
                $q->where('id', $filterSearch)
                    ->orWhere('registration_number', 'like', "%{$filterSearch}%")
                    ->orWhere('cadastral_code', 'like', "%{$filterSearch}%")
                    ->orWhereHas('records', fn ($q) => $q->where('address', 'like', "%{$filterSearch}%"))
                    ->orWhereHas('owners', fn ($q) =>
                        $q->where('document_number', 'like', "%{$filterSearch}%")
                            ->orWhere('name', 'like', "%{$filterSearch}%")
                    )
            )
            ->paginate($perPage)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', ['properties' => $properties]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create');
    }

    public function show(Request $request, Property $property): Response
    {
        $filterRecordYear = $request->query('record_year');

        $records = $property->records()
            ->orderByDesc('fiscal_year')
            ->when($filterRecordYear, fn($query) => $query->inYear($filterRecordYear))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filterOwnerYear = $request->query('owner_year');
        $filterOwnerOrder = $request->query('owner_order');
        $filterOwnerName = $request->query('owner_name');
        $filterOwnerDocument = $request->query('owner_document');

        $owners = $property->owners()
            ->orderByDesc('fiscal_year')
            ->orderBy('order')
            ->when($filterOwnerYear, fn($query) => $query->inYear($filterOwnerYear))
            ->when($filterOwnerOrder, fn($query) => $query->where('order', $filterOwnerOrder))
            ->when($filterOwnerName, fn($query) => $query->where('name', 'like', "%{$filterOwnerName}%"))
            ->when($filterOwnerDocument, fn($query) => $query->where('document_number', 'like', "%{$filterOwnerDocument}%"))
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

    public function edit(Property $Property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Edit', ['Property' => $Property]);
    }

    public function update(Request $request, Property $Property): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0'
        ]);

        $Property->update($validated);

        return to_route(static::ROUTE_PREFIX . '.index');
    }

    public function trashedToggle(Property $Property): RedirectResponse
    {
        if ($Property->trashed()) {
            $Property->restore();
        } else {
            $Property->delete();
        }

        return back();
    }

    public function destroy(Property $Property)
    {
        // TODO: forceDelete should go here if needed
    }
}

<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyOwner;
use App\Traits\HandlesSoftDeletes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class PropertyController extends Controller
{
    use HandlesSoftDeletes;

    protected const INERTIA_PREFIX = 'treasury/properties';

    protected const ROUTE_PREFIX = 'private.treasury.properties';

    public function index(Request $request)
    {
        $to_route = $request->input('to_route');
        $filter_search = $request->input('search');

        $properties = Property::withTrashed()
            ->when($filter_search, fn ($q) => $q->where('id', $filter_search)
                ->orWhere('registration_number', 'like', "%{$filter_search}%")
                ->orWhere('cadastral_code', 'like', "%{$filter_search}%")
                ->orWhereHas('records', fn ($q) => $q->where('address', 'like', "%{$filter_search}%"))
                ->orWhereHas('owners', fn ($q) => $q->where('identification_number', 'like', "%{$filter_search}%")
                    ->orWhere('name', 'like', "%{$filter_search}%")
                )
            )
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['properties' => $properties, 'to_route' => $to_route]);
    }

    public function create()
    {
        return back();
    }

    public function show(Request $request, Property $property): Response
    {
        $filter_record_year = $request->query('record_year');

        $records = $property->records()
            ->with('economic_destination')
            ->latest()
            ->when($filter_record_year, fn ($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_identification = $request->query('owner_identification');

        $owners = $property->owners()
            ->latest()
            ->orderByDesc('order')
            ->when($filter_owner_year, fn ($q) => $q->inYear($filter_owner_year))
            ->when($filter_owner_order, fn ($q) => $q->where('order', $filter_owner_order))
            ->when($filter_owner_name, fn ($q) => $q->where('name', 'like', "%{$filter_owner_name}%"))
            ->when($filter_owner_identification, fn ($q) => $q->where('identification_number', 'like', "%{$filter_owner_identification}%"))
            ->paginate(5, pageName: 'owners')
            ->withQueryString();

        $invoices = $property->invoices()
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(5, pageName: 'invoices')
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'records' => $records,
            'owners' => $owners,
            'invoices' => $invoices,
        ]);
    }

    public function store(Request $request)
    {
        return back();
    }

    public function edit(Property $property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['Property' => $property]);
    }

    public function update(Request $request, Property $property)
    {
        return back();
    }

    public function download(Property $property, Request $request): HttpResponse
    {
        $invoices = $property->invoices()->withTrashed()->orderByDesc('created_at')->get();
        $latestRecord = $property->records()->latest()->first();
        $mainOwner = $property->owners()->main()->latest()->first();

        return Pdf::view('pdf.treasury.property-tax.PropertyHistory', [
            'property' => $property,
            'invoices' => $invoices,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("historico-predial-{$property->cadastral_code}.pdf")
            ->toResponse($request);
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

    public function mainOwnerToggle(PropertyOwner $propertyOwner): RedirectResponse
    {
        DB::transaction(function () use ($propertyOwner): void {
            PropertyOwner::query()
                ->where('property_id', $propertyOwner->property_id)
                ->where('fiscal_year', $propertyOwner->fiscal_year)
                ->update(['is_main' => false]);

            $propertyOwner->update(['is_main' => true]);
        });

        return back();
    }

    public function destroy(Property $property)
    {
        // TODO: forceDelete should go here if needed
    }
}

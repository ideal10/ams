<?php

namespace App\Office\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use App\Traits\HandlesSoftDeletes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class PropertyController extends Controller
{
    use HandlesSoftDeletes;

    protected const INERTIA_PREFIX = 'treasury/properties';

    protected const ROUTE_PREFIX = 'office.treasury.properties';

    public function index(Request $request)
    {
        $to_route = $request->input('to_route');
        $filter_search = $request->input('search');

        $properties = Property::withTrashed()
            ->search($filter_search)
            ->paginate(15)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'properties' => $properties,
            'to_route' => $to_route,
            'back_href' => is_string($to_route) ? $this->pickerBackHref($to_route) : null,
        ]);
    }

    /**
     * "Atrás" of the property picker: when a creation flow asked to pick a
     * property (`office.treasury.properties.invoices.create`), it returns to the
     * property-less Index of that same resource (`office.treasury.invoices.index`),
     * or nowhere when that resource has none.
     */
    private function pickerBackHref(string $toRoute): ?string
    {
        $indexRoute = preg_replace(['/\.properties\./', '/\.[^.]+$/'], ['.', '.index'], $toRoute, 1);

        return Route::has($indexRoute) ? route($indexRoute, [], false) : null;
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
            ->orderByDesc('fiscal_year')
            ->latest()
            ->when($filter_record_year, fn ($q) => $q->inYear($filter_record_year))
            ->paginate(5, pageName: 'records')
            ->withQueryString();

        $filter_owner_year = $request->query('owner_year');
        $filter_owner_order = $request->query('owner_order');
        $filter_owner_name = $request->query('owner_name');
        $filter_owner_identification = $request->query('owner_identification');

        $owners = $property->owners()
            ->newestFirst()
            ->when($filter_owner_year, fn ($q) => $q->inYear($filter_owner_year))
            ->when($filter_owner_order, fn ($q) => $q->where('order', $filter_owner_order))
            ->when($filter_owner_name, fn ($q) => $q->where('name', 'like', "%{$filter_owner_name}%"))
            ->when($filter_owner_identification, fn ($q) => $q->where('identification_number', 'like', "%{$filter_owner_identification}%"))
            ->paginate(5, pageName: 'owners')
            ->withQueryString();

        // Regular and authorized invoices, as one list.
        $invoices = InvoiceSeries::paginateForProperty($property, 5, pageName: 'invoices', withAnnulled: true)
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
        $invoices = InvoiceSeries::allForProperty($property, withAnnulled: true);
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(now()->year)->first();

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

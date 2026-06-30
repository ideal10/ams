<?php

namespace App\Public\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Services\Treasury\ElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Shared\Services\PiiRedactor;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class PropertyTaxController extends Controller
{
    protected const INERTIA_PREFIX = 'property-tax';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PiiRedactor $redactor,
        protected ElectronicPaymentService $paymentService,
    ) {}

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        $properties = Property::withTrashed()
            ->where('id', $filter_search)
            ->orWhere('registration_number', 'like', "%{$filter_search}%")
            ->orWhere('cadastral_code', 'like', "%{$filter_search}%")
            ->orWhereHas('records', fn ($q) => $q->where('address', 'like', "%{$filter_search}%"))
            ->paginate(10)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['properties' => $properties]);
    }

    public function show(Request $request, Property $property): Response
    {
        $filter_record_year = $request->query('record_year');

        $records = $property->records()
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

        $assessmentsPage = LengthAwarePaginator::resolveCurrentPage('assessments');
        try {
            $assessmentsCollection = collect($this->taxService->calculate($property))
                ->sortByDesc('fiscal_year')
                ->values();
        } catch (PropertyTaxCalculationException) {
            session()->flash('public.error', 'No fue posible calcular el impuesto predial en este momento. Por favor intente más tarde o comuníquese con la oficina de tesorería.');
            $assessmentsCollection = collect();
        }
        $assessments = new LengthAwarePaginator(
            $assessmentsCollection->forPage($assessmentsPage, 5),
            $assessmentsCollection->count(),
            5,
            $assessmentsPage,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query(), 'pageName' => 'assessments']
        );

        $paymentServices = $this->paymentService->availableSettings()
            ->map(fn ($s) => ['type' => $s->type])
            ->values();

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'records' => $records,
            'owners' => $this->redactor->redact($owners),
            'assessments' => $assessments,
            'paymentServices' => $paymentServices,
        ]);
    }
}

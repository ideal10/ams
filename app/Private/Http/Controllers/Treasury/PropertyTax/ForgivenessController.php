<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ForgivenessController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/forgiveness';

    protected const ROUTE_PREFIX = 'private.treasury.properties.forgiveness';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    public function index(?Property $property = null): Response
    {
        if ($property) {
            $forgiveness = $property->forgiveness()
                ->withTrashed()
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'forgiveness' => $forgiveness,
            ]);
        }

        $forgiveness = Forgiveness::query()
            ->with('property')
            ->withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/forgiveness/Index', [
            'forgiveness' => $forgiveness,
        ]);
    }

    public function create(Property $property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', ['property' => $property]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer',
            'reason' => 'required|string|max:255',
            'resolution_number' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $forgiveness = $this->documentService->createForgivenessForProperty(
            $property,
            $validated['years'],
            $validated['reason'],
            $validated['resolution_number'],
            $validated['amount'],
            $request->file('document'),
        );

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $forgiveness]);
    }

    public function show(Property $property, Forgiveness $forgiveness): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'forgiveness' => $forgiveness,
        ]);
    }

    public function download(Property $property, Forgiveness $forgiveness, Request $request): HttpResponse
    {
        $latestRecord = $property->records()->latest()->first();
        $mainOwner = $property->owners()->main()->latest()->first();

        return Pdf::view('pdf.treasury.property-tax.Forgiveness', [
            'property' => $property,
            'forgiveness' => $forgiveness,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("condonacion-{$forgiveness->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadDocument(Property $property, Forgiveness $forgiveness): StreamedResponse
    {
        return Storage::download($forgiveness->document_path, $forgiveness->document_filename);
    }

    public function trashedToggle(Property $property, Forgiveness $forgiveness): RedirectResponse
    {
        if ($forgiveness->trashed()) {
            $forgiveness->restore();
        } else {
            $forgiveness->delete();
        }

        return back();
    }
}

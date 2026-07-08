<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PersuasiveInvoiceGenerationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/persuasive-invoice-generations';

    protected const ROUTE_PREFIX = 'private.treasury.persuasive_invoice_generations';

    public function index(): Response
    {
        $generations = PersuasiveInvoiceGeneration::withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'generations' => $generations,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property_types' => PropertyType::orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'from_year' => 'nullable|integer|min:2000|max:2100',
            'to_year' => 'nullable|integer|min:2000|max:2100|gte:from_year',
            'minimum_debt' => 'nullable|numeric|min:0',
            'maximum_debt' => 'nullable|numeric|min:0',
            'property_type_ids' => 'nullable|array',
            'property_type_ids.*' => 'exists:property_types,id',
        ]);

        $generation = PersuasiveInvoiceGeneration::create($validated);

        GenerateMassPersuasiveInvoices::dispatch($generation);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $generation);
    }

    public function show(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'generation' => $persuasiveInvoiceGeneration,
            'property_types' => $persuasiveInvoiceGeneration->propertyTypes(),
        ]);
    }

    public function download(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): BinaryFileResponse
    {
        abort_unless($persuasiveInvoiceGeneration->path, 404);

        return response()->download(storage_path('app/'.$persuasiveInvoiceGeneration->path));
    }

    public function bundle(Request $request, PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): RedirectResponse
    {
        $validated = $request->validate([
            'from_consecutive' => 'nullable|integer|min:1',
            'to_consecutive' => 'nullable|integer|min:1|gte:from_consecutive',
        ]);

        $persuasiveInvoiceGeneration->update(['bundle_state' => 'pending']);

        GenerateMassInvoiceDocumentBundle::dispatch(
            $persuasiveInvoiceGeneration,
            $validated['from_consecutive'] ?? null,
            $validated['to_consecutive'] ?? null,
        );

        return back();
    }

    public function downloadBundle(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration, string $type): BinaryFileResponse
    {
        $path = $type === 'zip'
            ? $persuasiveInvoiceGeneration->zip_bundle_path
            : $persuasiveInvoiceGeneration->pdf_bundle_path;

        abort_unless($path, 404);

        return response()->download(storage_path('app/'.$path));
    }
}

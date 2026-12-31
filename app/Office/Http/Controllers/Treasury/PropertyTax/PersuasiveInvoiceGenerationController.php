<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Office\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PersuasiveInvoiceGenerationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/persuasive-invoice-generations';

    protected const ROUTE_PREFIX = 'office.treasury.persuasive_invoice_generations';

    public function index(): Response
    {
        $generations = PersuasiveInvoiceGeneration::withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'generations' => $generations,
            'mass_generation_enabled' => DocumentSetting::current()->persuasiveInvoiceGenerationMode()->allowsMass(),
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
            'from_consecutive' => 'nullable|integer|min:1',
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
            // The PDF run renders one file per invoice, so its progress is
            // measured against the invoice count, not total_count (every
            // candidate property, including skipped ones).
            'generation' => $persuasiveInvoiceGeneration->loadCount('persuasiveInvoices'),
            'property_types' => $persuasiveInvoiceGeneration->propertyTypes(),
            'mass_generation_enabled' => DocumentSetting::current()->persuasiveInvoiceGenerationMode()->allowsMass(),
        ]);
    }

    public function downloadXlsx(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $path = 'private/persuasive-invoices/'.$persuasiveInvoiceGeneration->id.'/export.xlsx';
        abort_unless($disk->exists($path), 404);

        $name = ($persuasiveInvoiceGeneration->name ?? $persuasiveInvoiceGeneration->id).'.xlsx';

        return response()->download($disk->path($path), $name);
    }

    public function downloadBundle(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration, string $type): BinaryFileResponse
    {
        $folder = $persuasiveInvoiceGeneration->folder;
        abort_unless($folder !== null, 404);

        $disk = Storage::disk('local');
        $ext = $type === 'zip' ? '.zip' : '.pdf';
        $path = $folder.'/bundle'.$ext;
        abort_unless($disk->exists($path), 404);

        return response()->download($disk->path($path), $persuasiveInvoiceGeneration->name.$ext);
    }

    public function generateDocuments(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): RedirectResponse
    {
        if (! $persuasiveInvoiceGeneration->canGenerateDocuments()) {
            return redirect()->back()->withErrors(['generate_documents' => 'The PDFs can only be generated once the generation has finished and while they are not already being generated.']);
        }

        $persuasiveInvoiceGeneration->update([
            'documents_state' => 'pending',
            'documents_processed_count' => 0,
            'documents_exception' => null,
        ]);

        GenerateMassPersuasiveInvoiceDocuments::dispatch($persuasiveInvoiceGeneration);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $persuasiveInvoiceGeneration);
    }

    public function regenerate(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): RedirectResponse
    {
        if (! in_array($persuasiveInvoiceGeneration->state, ['completed', 'completed_with_errors', 'failed'], true)
            || in_array($persuasiveInvoiceGeneration->documents_state, ['pending', 'processing'], true)) {
            return redirect()->back()->withErrors(['regenerate' => 'This generation cannot be regenerated while it is pending or processing.']);
        }

        $persuasiveInvoiceGeneration->persuasiveInvoices()->notAnnulled()->get()->each(function (PersuasiveInvoice $invoice) {
            $invoice->assessments()->detach();
            $invoice->delete();
        });

        if ($persuasiveInvoiceGeneration->folder !== null) {
            Storage::disk('local')->deleteDirectory($persuasiveInvoiceGeneration->folder);
        }

        $persuasiveInvoiceGeneration->update([
            'state' => 'pending',
            'folder' => null,
            'total_count' => 0,
            'processed_count' => 0,
            'documents_state' => null,
            'documents_processed_count' => 0,
            'log_entries' => [],
            'exception' => null,
            'documents_exception' => null,
        ]);

        GenerateMassPersuasiveInvoices::dispatch($persuasiveInvoiceGeneration);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $persuasiveInvoiceGeneration);
    }

    public function destroy(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): RedirectResponse
    {
        if ($persuasiveInvoiceGeneration->state === 'processing' || $persuasiveInvoiceGeneration->documents_state === 'processing') {
            return redirect()->back()->withErrors(['delete' => 'This generation cannot be deleted while it is still processing.']);
        }

        if ($persuasiveInvoiceGeneration->folder !== null) {
            Storage::disk('local')->deleteDirectory($persuasiveInvoiceGeneration->folder);
        }

        $persuasiveInvoiceGeneration->forceDelete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Persuasive invoice generation deleted successfully.');
    }
}

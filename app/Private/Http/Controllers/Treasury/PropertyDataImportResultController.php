<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyDataImportResultController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-data-imports';

    protected const ROUTE_PREFIX = 'private.treasury.property_data_imports';

    /**
     * @var list<string>
     */
    private const DETAIL_FILTERS = ['none', 'all', 'ok', 'error'];

    public function index(): Response
    {
        $imports = PropertyDataImportResult::query()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'imports' => $imports,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'types' => collect(PropertyDataImportType::cases())
                ->map(fn (PropertyDataImportType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(PropertyDataImportType::class)],
            'file' => ['required', 'file', 'max:51200'],
        ]);

        $filename = $validated['file']->getClientOriginalName();
        $file = $validated['file']->store('property-data-imports');

        $importResult = PropertyDataImportResult::create([
            'type' => $validated['type'],
            'file' => $file,
            'filename' => $filename,
            'ip' => $request->ip(),
        ]);

        ProcessPropertyDataImport::dispatch($importResult);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $importResult);
    }

    public function show(Request $request, PropertyDataImportResult $importResult): Response
    {
        $detailFilter = in_array($request->query('type'), self::DETAIL_FILTERS, true)
            ? $request->query('type')
            : $importResult->defaultDetailFilter();
        $search = trim($request->string('search')->toString());

        $details = $importResult->details()
            ->when($detailFilter === 'none', fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($detailFilter === 'ok', fn (Builder $query) => $query->whereNull('exception'))
            ->when($detailFilter === 'error', fn (Builder $query) => $query->whereNotNull('exception'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('cadastral_code', 'like', "%{$search}%")
                ->orWhere('owner_name', 'like', "%{$search}%")
                ->orWhere('document', 'like', "%{$search}%")
                ->orWhere('exception', 'like', "%{$search}%")
                ->when(ctype_digit($search), fn (Builder $query) => $query->orWhere('line', (int) $search))))
            ->orderBy('line')
            ->paginate(50)
            ->withQueryString();

        $errorCount = $importResult->details()->whereNotNull('exception')->count();
        $totalCount = $importResult->details()->count();

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'import' => $importResult,
            'details' => $details,
            'error_count' => $errorCount,
            'detail_counts' => [
                'all' => $totalCount,
                'ok' => $totalCount - $errorCount,
                'error' => $errorCount,
            ],
            'filters' => [
                'type' => $detailFilter,
                'search' => $search,
            ],
        ]);
    }

    public function file(PropertyDataImportResult $importResult): StreamedResponse
    {
        return Storage::download($importResult->file, $importResult->filename);
    }
}

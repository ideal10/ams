<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MassAccountStatementGenerationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/mass-account-statement-generations';

    protected const ROUTE_PREFIX = 'private.treasury.mass_account_statement_generations';

    public function index(): Response
    {
        $generations = MassAccountStatementGeneration::withTrashed()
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

        $generation = MassAccountStatementGeneration::create($validated);

        GenerateMassAccountStatements::dispatch($generation);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $generation);
    }

    public function show(MassAccountStatementGeneration $generation): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'generation' => $generation,
            'property_types' => $generation->propertyTypes(),
        ]);
    }

    public function download(MassAccountStatementGeneration $generation): BinaryFileResponse
    {
        abort_unless($generation->path, 404);

        return response()->download(storage_path('app/'.$generation->path));
    }
}

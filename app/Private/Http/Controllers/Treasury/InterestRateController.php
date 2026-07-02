<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\InterestRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InterestRateController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/settings/interest-rates';

    protected const ROUTE_PREFIX = 'private.treasury.interest_rates';

    public function index(): Response
    {
        $rates = InterestRate::orderByDesc('applies_in_year')
            ->get();

        $years = $rates->pluck('applies_in_year')->unique()->sortDesc()->values();

        $matrix = $rates->groupBy('applies_in_year')
            ->map(fn ($yearRates) => $yearRates->keyBy('applies_in_month'));

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'years' => $years,
            'matrix' => $matrix,
        ]);
    }

    public function upsert(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|integer|min:2000|max:2100',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0',
        ]);

        InterestRate::updateOrCreate(
            ['applies_in_year' => $validated['applies_in_year'], 'applies_in_month' => $validated['applies_in_month']],
            ['late_rate' => $validated['late_rate'], 'current_rate' => $validated['current_rate']]
        );

        return back()->with('private.success', 'Tasa de interés guardada correctamente.');
    }

    public function activeToggle(InterestRate $interestRate): RedirectResponse
    {
        $interestRate->toggleActive();

        return back();
    }

    public function destroy(InterestRate $interestRate): RedirectResponse
    {
        $interestRate->delete();

        return back()->with('private.success', 'Tasa de interés eliminada correctamente.');
    }
}

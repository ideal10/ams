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

    public function index(Request $request): Response
    {
        $perPage = $request->input('perPage', 12);
        $filterYear = $request->input('year');
        $filterMonth = $request->input('month');

        $interestRates = InterestRate::withTrashed()
            ->orderByDesc('applies_in_year')->orderByDesc('applies_in_month')
            ->when($filterYear, function ($q) use ($filterYear) {
                $q->inYear($filterYear);
            })
            ->when($filterMonth, function ($q) use ($filterMonth) {
                $q->inMonth($filterMonth);
            })
            ->paginate($perPage)->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['interestRates' => $interestRates]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0',
        ]);

        InterestRate::create($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function edit(InterestRate $interestRate): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Edit', ['interestRate' => $interestRate]);
    }

    public function update(Request $request, InterestRate $interestRate): RedirectResponse
    {
        $validated = $request->validate([
            'applies_in_year' => 'required|date_format:Y',
            'applies_in_month' => 'required|integer|min:1|max:12',
            'late_rate' => 'required|numeric|min:0',
            'current_rate' => 'required|numeric|min:0',
        ]);

        $interestRate->update($validated);

        return to_route(static::ROUTE_PREFIX.'.index');
    }

    public function trashedToggle(InterestRate $interestRate): RedirectResponse
    {
        if ($interestRate->trashed()) {
            $interestRate->restore();
        } else {
            $interestRate->delete();
        }

        return back();
    }

    public function destroy(InterestRate $interestRate)
    {
        // TODO: forceDelete should go here if needed
    }
}

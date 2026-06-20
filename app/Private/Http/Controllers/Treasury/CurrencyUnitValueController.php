<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\CurrencyUnit;
use App\Private\Models\Treasury\CurrencyUnitValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrencyUnitValueController extends Controller
{
    public function store(Request $request, CurrencyUnit $currency_unit): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:1',
            'applies_in_year' => 'required|date_format:Y',
        ]);

        $currency_unit->values()->create($validated);

        return back();
    }

    public function update(Request $request, CurrencyUnitValue $currency_unit_value)
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:1',
            'applies_in_year' => 'required|date_format:Y',
        ]);

        $currency_unit_value->update($validated);

        return back();
    }

    public function activeToggle(CurrencyUnitValue $currency_unit_value): RedirectResponse
    {
        $currency_unit_value->toggleActive();

        return back();
    }

    public function destroy(CurrencyUnitValue $currency_unit_value): RedirectResponse
    {
        $currency_unit_value->delete();

        return back();
    }
}

<?php

namespace App\Organization\Http\Controllers\Treasury\Settings\CurrencyUnit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use App\Organization\Models\Treasury\Settings\CurrencyUnitValue;
use App\Organization\Models\Treasury\Settings\CurrencyUnit;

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

    public function trashedToggle(CurrencyUnitValue $currency_unit_value): RedirectResponse
    {
        if ($currency_unit_value->trashed()) {
            $currency_unit_value->restore();
        } else {
            $currency_unit_value->delete();
        }

        return back();
    }

    public function destroy(CurrencyUnitValue $currency_unit_value): RedirectResponse
    {
        $currency_unit_value->forceDelete();

        return back();
    }
}

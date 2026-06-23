<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\FiscalUnit;
use App\Private\Models\Treasury\FiscalUnitValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FiscalUnitValueController extends Controller
{
    public function store(Request $request, FiscalUnit $fiscal_unit): RedirectResponse
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:1',
            'applies_in_year' => 'required|date_format:Y',
        ]);

        $fiscal_unit->values()->create($validated);

        return back();
    }

    public function update(Request $request, FiscalUnitValue $fiscal_unit_value)
    {
        $validated = $request->validate([
            'value' => 'required|numeric|min:1',
            'applies_in_year' => 'required|date_format:Y',
        ]);

        $fiscal_unit_value->update($validated);

        return back();
    }

    public function activeToggle(FiscalUnitValue $fiscal_unit_value): RedirectResponse
    {
        $fiscal_unit_value->toggleActive();

        return back();
    }

    public function destroy(FiscalUnitValue $fiscal_unit_value): RedirectResponse
    {
        $fiscal_unit_value->delete();

        return back();
    }
}

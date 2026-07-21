<?php

namespace App\Private\Http\Controllers\Api\Financiero\HumanResources;

use App\Http\Controllers\Controller;
use App\Private\Models\HumanResources\PayrollSheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RawPayrollSheetController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $request->user()->tokenCan('payroll:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
            'month' => 'required|integer',
        ]);

        $sheet = PayrollSheet::where('fiscal_year', $validated['fiscal_year'])
            ->where('month', $validated['month'])
            ->with('entries')
            ->first();

        return response()->json($sheet?->entries ?? []);
    }
}

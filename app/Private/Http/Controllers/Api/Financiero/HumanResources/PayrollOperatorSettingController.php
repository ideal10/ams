<?php

namespace App\Private\Http\Controllers\Api\Financiero\HumanResources;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollOperatorSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $request->user()->tokenCan('payroll:read') || abort(403);

        return response()->json(['payroll_operator' => tenant()->payroll_operator]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->user()->tokenCan('payroll:write') || abort(403);

        $validated = $request->validate([
            'payroll_operator' => 'required|string|max:255',
        ]);

        $tenant = tenant();
        $tenant->payroll_operator = $validated['payroll_operator'];
        $tenant->save();

        return response()->json(['payroll_operator' => $tenant->payroll_operator]);
    }
}

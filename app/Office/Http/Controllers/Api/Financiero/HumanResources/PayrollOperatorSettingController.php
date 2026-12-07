<?php

namespace App\Office\Http\Controllers\Api\Financiero\HumanResources;

use App\Http\Controllers\Controller;
use App\Office\Models\EntitySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollOperatorSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $request->user()->tokenCan('payroll:read') || abort(403);

        return response()->json(['payroll_operator' => EntitySetting::current()->payroll_operator]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->user()->tokenCan('payroll:write') || abort(403);

        $validated = $request->validate([
            'payroll_operator' => 'required|string|max:255',
        ]);

        $settings = EntitySetting::current();
        $settings->payroll_operator = $validated['payroll_operator'];
        $settings->save();

        return response()->json(['payroll_operator' => $settings->payroll_operator]);
    }
}

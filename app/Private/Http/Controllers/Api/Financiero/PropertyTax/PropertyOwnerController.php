<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyOwnerController extends Controller
{
    public function index(Request $request, Property $property): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'fiscal_year' => 'required|integer',
        ]);

        $owners = $property->owners()
            ->inYear($validated['fiscal_year'])
            ->orderBy('order')
            ->get();

        return response()->json($owners);
    }
}

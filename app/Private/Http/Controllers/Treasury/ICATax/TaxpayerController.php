<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Services\Financiero\Treasury\FinancieroTaxpayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Backs the declaration taxpayer picker. AMS has no local Taxpayer model —
 * this reads financiero's `terceros` live over the bridge (see
 * FinancieroTaxpayer / docs/ica-tax-implementation-plan.md §1).
 */
class TaxpayerController extends Controller
{
    public function __construct(
        protected FinancieroTaxpayer $taxpayers,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'required|string|min:2|max:255',
        ]);

        return response()->json([
            'results' => $this->taxpayers->search($validated['q']),
        ]);
    }
}

<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\Exemption;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Services\Financiero\PropertyTax\BridgePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Forgiveness (prescripciones) and exemptions (exoneraciones, exentos)
 * created between two dates, with the amounts they settled per fiscal year,
 * for Financiero's write-off report; replaces its `tesoprescripciones*`
 * reads and its re-computation of the amounts.
 */
class SettlementReadController extends Controller
{
    public function __construct(protected BridgePresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'kind' => ['required', Rule::in(['forgiveness', 'exoneration', 'exemption'])],
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        $relations = [
            'property' => fn ($query) => $query->withTrashed(),
            'property.records',
            'assessments.details',
            'assessments.record',
        ];

        $query = $validated['kind'] === 'forgiveness'
            ? Forgiveness::withTrashed()
            : Exemption::withTrashed()->where('kind', $validated['kind']);

        $settlements = $query->with($relations)
            ->whereDate('created_at', '>=', $validated['from'])
            ->whereDate('created_at', '<=', $validated['to'])
            ->orderBy('consecutive')
            ->get();

        return response()->json([
            'data' => $settlements->map(fn ($settlement) => $this->presenter->settlement($settlement))->values(),
        ]);
    }
}

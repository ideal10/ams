<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use App\Private\Services\Financiero\PropertyTax\BridgePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agreement payments as Financiero reads them: by consecutive (a cash
 * receipt whose `id_recaudo` is an agreement payment, the abono re-post page)
 * or by payment date (the daily cash close). Replaces its `tesoabono*` reads.
 */
class AgreementPaymentReadController extends Controller
{
    private const MAX_LOOKUP = 5000;

    private const RELATIONS = [
        'agreement.property.owners',
        'agreement.installments',
        'agreement.assessments.details',
        'agreement.assessments.record',
    ];

    public function __construct(protected BridgePresenter $presenter) {}

    public function lookup(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'consecutives' => 'required|array|max:'.self::MAX_LOOKUP,
            'consecutives.*' => 'integer',
        ]);

        $consecutives = array_values(array_unique(array_map('intval', $validated['consecutives'])));
        $payments = AgreementPayment::query()->with(self::RELATIONS)->whereIn('consecutive', $consecutives)->orderBy('consecutive')->get();

        return response()->json([
            'data' => $payments->map(fn (AgreementPayment $payment) => $this->presenter->agreementPayment($payment))->values(),
            'missing' => array_values(array_diff($consecutives, $payments->pluck('consecutive')->all())),
        ]);
    }

    /**
     * Payments made between two dates, reversed ones included (they carry
     * `reversed_at`), oldest first.
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'paid_from' => 'required|date',
            'paid_to' => 'required|date|after_or_equal:paid_from',
        ]);

        $payments = AgreementPayment::query()
            ->with(self::RELATIONS)
            ->where(fn (Builder $query) => $query
                ->whereBetween('paid_on', [$validated['paid_from'], $validated['paid_to']])
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('paid_on')
                    ->whereDate('created_at', '>=', $validated['paid_from'])
                    ->whereDate('created_at', '<=', $validated['paid_to'])))
            ->orderBy('consecutive')
            ->get();

        return response()->json([
            'data' => $payments->map(fn (AgreementPayment $payment) => $this->presenter->agreementPayment($payment))->values(),
        ]);
    }
}

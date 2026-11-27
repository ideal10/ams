<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Financiero\PropertyTax\BridgePresenter;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Money\Money;

/**
 * What a property owes as of a date, calculated by AMS's own rules without
 * persisting anything: Financiero's account statement, arrears, portfolio and
 * collection reports read it instead of re-computing the debt from its
 * gen-1 tables (`generaReporteSinPagos` and its copies).
 */
class PropertyDebtController extends Controller
{
    public function __construct(
        protected PropertyTaxCalculationService $calculation_service,
        protected BridgePresenter $presenter,
    ) {}

    /**
     * One property's outstanding years as of a date.
     */
    public function show(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'cadastral_code' => 'required|string',
            'as_of' => 'nullable|date',
        ]);

        $property = Property::query()
            ->with(BridgePresenter::PROPERTY_RELATIONS)
            ->where('cadastral_code', $validated['cadastral_code'])
            ->firstOrFail();

        return response()->json($this->debt($property, $this->asOf($validated)));
    }

    /**
     * Every property in a cadastral code range (all of them by default), in
     * code order, cursor-paginated; one calculation per property, so pages
     * are small. Properties owing less than `minimum_total` are left out of
     * the page but still advance the cursor.
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'code_from' => 'nullable|string',
            'code_to' => 'nullable|string',
            'zone' => 'nullable|in:urban,rural',
            'minimum_total' => 'nullable|numeric|min:0',
            'as_of' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $asOf = $this->asOf($validated);

        $page = Property::query()
            ->with(BridgePresenter::PROPERTY_RELATIONS)
            ->when($validated['code_from'] ?? null, fn ($query, $from) => $query->where('cadastral_code', '>=', $from))
            ->when($validated['code_to'] ?? null, fn ($query, $to) => $query->where('cadastral_code', '<=', $to))
            ->when(($validated['zone'] ?? null) === 'rural', fn ($query) => $query->where('cadastral_code', 'like', '00%'))
            ->when(($validated['zone'] ?? null) === 'urban', fn ($query) => $query->where('cadastral_code', 'not like', '00%'))
            ->orderBy('cadastral_code')
            ->orderBy('id')
            ->cursorPaginate($validated['per_page'] ?? 25);

        $minimum = isset($validated['minimum_total']) ? MoneyFactory::fromDecimalString((string) $validated['minimum_total']) : null;

        $data = collect($page->items())
            ->map(fn (Property $property) => $this->debt($property, $asOf))
            ->filter(fn (array $debt) => $minimum === null || $debt['error'] !== null || MoneyFactory::fromDecimalString($debt['total'])->greaterThanOrEqual($minimum))
            ->values();

        return response()->json([
            'data' => $data,
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function debt(Property $property, CarbonInterface $asOf): array
    {
        $base = ['property' => $this->presenter->property($property), 'as_of' => $asOf->toDateString()];

        try {
            $assessments = $this->calculation_service->calculate(property: $property, now: $asOf);
        } catch (PropertyTaxCalculationException $e) {
            return $base + ['total' => '0', 'years' => [], 'error' => $e->getMessage()];
        }

        $years = array_map(fn (Assessment $assessment) => (int) $assessment->fiscal_year, $assessments);
        $agreementYears = Agreement::query()
            ->where('property_id', $property->id)
            ->whereNull('annulled_at')
            ->whereNull('paid_at')
            ->get(['consecutive', 'years']);
        $pendingInvoices = Invoice::query()
            ->where('property_id', $property->id)
            ->whereNull('paid_at')
            ->where(fn ($query) => $query->whereNull('due_date')->orWhere('due_date', '>=', $asOf->copy()->startOfDay()))
            ->get(['consecutive', 'years']);

        // Each year goes out rounded up, so the total is the sum of those, not a separately rounded sum.
        $total = array_reduce($assessments, fn (Money $sum, Assessment $assessment) => $sum->add(MoneyFactory::ceilToMajorUnit($assessment->total)), MoneyFactory::zero());

        return $base + [
            'total' => MoneyFactory::toWholeUnitDecimalString($total),
            'years' => array_map(fn (Assessment $assessment) => $this->presenter->debtYear($assessment) + [
                'agreement_consecutive' => $agreementYears->first(fn (Agreement $agreement) => in_array($assessment->fiscal_year, $agreement->years ?? []))?->consecutive,
                'pending_invoice_consecutive' => $pendingInvoices->first(fn (Invoice $invoice) => in_array($assessment->fiscal_year, $invoice->years ?? []))?->consecutive,
            ], $assessments),
            'oldest_year' => $years === [] ? null : min($years),
            'latest_year' => $years === [] ? null : max($years),
            'error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function asOf(array $validated): CarbonInterface
    {
        return isset($validated['as_of']) ? Carbon::parse($validated['as_of'])->endOfDay() : Carbon::now();
    }
}

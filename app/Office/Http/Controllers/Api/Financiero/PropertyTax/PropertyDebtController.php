<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\PropertyTax\BridgePresenter;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
        protected YearAmounts $year_amounts,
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
        $base = ['property' => $this->presenter->property($property), 'as_of' => LocalDate::of($asOf)];

        try {
            $assessments = $this->calculation_service->calculate(property: $property, now: $asOf);
            // Together, so the total is the one a document of these years would have.
            $yearAmounts = $this->year_amounts->allocate($assessments);
        } catch (PropertyTaxCalculationException $e) {
            return $base + ['total' => '0', 'years' => [], 'error' => $e->getMessage()];
        }

        $years = array_map(fn (Assessment $assessment) => (int) $assessment->fiscal_year, $assessments);
        $agreementYears = Agreement::query()
            ->where('property_id', $property->id)
            ->whereNull('annulled_at')
            ->whereNull('paid_at')
            ->get(['consecutive', 'years']);
        $pendingInvoices = InvoiceSeries::pending($property, $asOf);

        $daysOfDelay = collect($assessments)->pluck('days_of_delay', 'fiscal_year');

        return $base + [
            'total' => MoneyFactory::toWholeUnitDecimalString(YearAmounts::total($yearAmounts)),
            'years' => array_map(fn (array $year): array => $year + [
                'days_of_delay' => $daysOfDelay[$year['fiscal_year']],
                'agreement_consecutive' => $agreementYears->first(fn (Agreement $agreement) => in_array($year['fiscal_year'], $agreement->years ?? []))?->consecutive,
                'pending_invoice_consecutive' => $pendingInvoices->first(fn (Invoice|AuthorizedInvoice $invoice) => in_array($year['fiscal_year'], $invoice->years ?? []))?->consecutive,
            ], YearAmounts::forBridge($yearAmounts)),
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
        return isset($validated['as_of']) ? LocalDate::endOfDay($validated['as_of']) : Carbon::now();
    }
}

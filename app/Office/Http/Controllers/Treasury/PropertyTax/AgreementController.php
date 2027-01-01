<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Enums\TenantFeature;
use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exports\Treasury\AgreementReportExport;
use App\Office\Http\Controllers\Treasury\PropertyTax\Concerns\FlashesCalculationErrors;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgreementController extends Controller
{
    use FlashesCalculationErrors;

    protected const INERTIA_PREFIX = 'treasury/properties/agreements';

    protected const ROUTE_PREFIX = 'office.treasury.properties.agreements';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    public function index(Request $request, ?Property $property = null): Response
    {
        if ($property) {
            $agreements = $property->agreements()
                ->withPaymentProgress()
                ->with('installments')
                ->orderByDesc('created_at')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'agreements' => $agreements,
            ]);
        }

        $agreements = $this->filteredAgreements($request)
            ->with(['property.owners', 'property.records', 'installments'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/agreements/Index', [
            'agreements' => $agreements,
            'search' => $request->string('search')->toString(),
        ]);
    }

    /**
     * Streams the agreements matching the list's filters as a spreadsheet.
     */
    public function export(Request $request): StreamedResponse
    {
        $agreements = $this->filteredAgreements($request)
            ->with('property')
            ->orderByDesc('created_at')
            ->get();

        return response()->streamDownload(
            fn () => (new AgreementReportExport)->write($agreements, 'php://output'),
            'acuerdos-de-pago-'.LocalDate::at()->format('Ymd').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @return Builder<Agreement>
     */
    private function filteredAgreements(Request $request): Builder
    {
        return Agreement::query()
            ->search($request->string('search')->toString())
            ->withStatus($request->query('status'))
            ->when($request->date('from'), fn (Builder $query, $from) => $query->where('agreed_at', '>=', LocalDate::startOfDay($from->toDateString())))
            ->when($request->date('to'), fn (Builder $query, $to) => $query->where('agreed_at', '<=', LocalDate::endOfDay($to->toDateString())))
            ->withPaymentProgress();
    }

    public function create(Property $property): Response
    {
        $accountStatements = $property->accountStatements()
            ->with('assessments.details', 'assessments.record')
            ->latest()
            ->paginate(10)
            ->withQueryString()
            ->through(fn (AccountStatement $statement): AccountStatement => $statement->exposeYearAmounts());

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'accountStatements' => $accountStatements,
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'account_statement_id' => [
                'required',
                Rule::exists('property_tax_account_statements', 'id')->where('property_id', $property->id),
            ],
            'assessment_ids' => 'nullable|array',
            'assessment_ids.*' => 'string',
            'installments' => 'required|array|min:1',
            'installments.*.due_date' => 'required|date',
            'installments.*.amount' => 'required|integer|min:1',
        ]);

        $accountStatement = AccountStatement::findOrFail($validated['account_statement_id']);

        try {
            $agreement = $this->documentService->createAgreementFromAccountStatement(
                $accountStatement,
                $validated['installments'],
                $validated['assessment_ids'] ?? null,
            );
        } catch (PropertyTaxCalculationException $e) {
            return $this->backWithCalculationError($e);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $agreement]);
    }

    public function show(Property $property, Agreement $agreement): Response
    {
        $agreement->load('installments', 'assessments.details', 'payments.installments');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'agreement' => $agreement,
            // Null while the tenant has the ledger off: the page then leaves the progress card out.
            'progress' => ! TenantFeature::TreasuryLedger->active() ? null : array_map(fn (array $row): array => [
                'fiscal_year' => $row['fiscal_year'],
                'concept' => $row['concept']->label(),
                'charged' => MoneyFactory::toDecimalString($row['charged']),
                'paid' => MoneyFactory::toDecimalString($row['paid']),
                'outstanding' => MoneyFactory::toDecimalString($row['outstanding']),
            ], app(AgreementLedger::class)->progress($agreement)),
            'postings' => $this->latestPostings($agreement),
        ]);
    }

    /**
     * Each abono's latest Financiero posting (its voucher, or the reversal
     * of it), keyed by abono id, for the "Contabilidad" column. Its voucher
     * has the abono's number, or the next free one when Financiero had that
     * one taken, so the number is the one Financiero answered.
     *
     * @return array<string, array{id: string, operation: string, status: string, status_label: string, status_variant: string, retryable: bool, voucher_number: int|null}>
     */
    private function latestPostings(Agreement $agreement): array
    {
        return FinancieroPosting::query()
            ->where('postable_type', (new AgreementPayment)->getMorphClass())
            ->whereIn('postable_id', $agreement->payments->modelKeys())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('postable_id')
            ->map(function (Collection $postings): array {
                $posting = $postings->last();

                return [
                    'id' => $posting->id,
                    'operation' => $posting->operation->label(),
                    'status' => $posting->status->value,
                    'status_label' => $posting->status->label(),
                    'status_variant' => $posting->status->variant(),
                    'retryable' => $posting->isRetryable(),
                    'voucher_number' => $postings->pluck('financiero_reference.numerotipo')->filter()->last(),
                ];
            })
            ->all();
    }

    public function annul(Property $property, Agreement $agreement): RedirectResponse
    {
        $agreement->annul();

        return back();
    }

    public function download(Property $property, Agreement $agreement, Request $request): HttpResponse
    {
        $agreement->load('installments');
        $latestRecord = $property->latest_record;
        $mainOwner = $property->owners()->mainAsOf(! empty($agreement->years) ? max($agreement->years) : LocalDate::at()->year)->first();

        return Pdf::view('pdf.treasury.property-tax.Agreement', [
            'property' => $property,
            'agreement' => $agreement,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ])
            ->driver('dompdf')
            ->name("acuerdo-pago-{$agreement->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadInstallment(Property $property, Agreement $agreement, AgreementInstallment $installment, Request $request): HttpResponse
    {
        abort_unless($installment->agreement_id === $agreement->id, 404);

        $agreement->load('installments');

        return Pdf::view('pdf.treasury.property-tax.AgreementInstallment', [
            'property' => $property,
            'agreement' => $agreement,
            'installment' => $installment,
            'latest_record' => $property->latest_record,
            'main_owner' => $property->owners()->mainAsOf(! empty($agreement->years) ? max($agreement->years) : LocalDate::at()->year)->first(),
        ])
            ->driver('dompdf')
            ->name("cuota-{$installment->number}-acuerdo-pago-{$agreement->consecutive}.pdf")
            ->toResponse($request);
    }
}

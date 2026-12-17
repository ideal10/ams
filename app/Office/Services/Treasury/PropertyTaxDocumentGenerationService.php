<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Office\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Office\Exceptions\Treasury\PropertyTaxOutstandingDebtException;
use App\Office\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Property Tax Document Generation Service
 */
class PropertyTaxDocumentGenerationService
{
    public function __construct(
        protected PropertyTaxCalculationService $calculation_service,
        protected PropertyTaxDueDateResolver $due_date_resolver,
        protected PropertyTaxBarcodeService $barcode_service,
    ) {}

    protected function calculateAssessments(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): array {
        $assessments = $this->calculation_service->calculateAndPersist(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $amount = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $assessment) => $carry->add($assessment->total),
            MoneyFactory::zero(),
        );

        $years = array_map(
            fn (Assessment $assessment) => $assessment->fiscal_year,
            $assessments,
        );

        return [
            'assessments' => $assessments,
            'amount' => $amount,
            'years' => $years,
        ];
    }

    /**
     * Compute per-column totals for a set of prior-year assessments.
     *
     * @param  array<Assessment>  $assessments
     * @return array{Money, Money, Money, Money} [predial, interest, sobretasa, descuento]
     */
    protected function sumPriorYearsBreakdown(array $assessments): array
    {
        $predial = MoneyFactory::zero();
        $interest = MoneyFactory::zero();
        $sobretasa = MoneyFactory::zero();
        $descuento = MoneyFactory::zero();

        foreach ($assessments as $a) {
            $pd = $a->property_detail;
            $fd = $a->fire_department_detail;
            $ed = $a->environmental_detail;

            $grossPredial = ($pd?->net_amount ?? MoneyFactory::zero())
                ->add($pd?->incentive_discount ?? MoneyFactory::zero())
                ->add($pd?->interest_discount ?? MoneyFactory::zero())
                ->add($fd?->interest_discount ?? MoneyFactory::zero())
                ->add($ed?->interest_discount ?? MoneyFactory::zero());

            $predial = $predial->add($grossPredial);
            $interest = $interest->add($pd?->interest ?? MoneyFactory::zero());
            $sobretasa = $sobretasa
                ->add($fd?->net_amount ?? MoneyFactory::zero())
                ->add($fd?->interest ?? MoneyFactory::zero())
                ->add($ed?->net_amount ?? MoneyFactory::zero())
                ->add($ed?->interest ?? MoneyFactory::zero());
            $descuento = $descuento
                ->add($pd?->incentive_discount ?? MoneyFactory::zero())
                ->add($pd?->interest_discount ?? MoneyFactory::zero())
                ->add($fd?->interest_discount ?? MoneyFactory::zero())
                ->add($ed?->interest_discount ?? MoneyFactory::zero());
        }

        return [$predial, $interest, $sobretasa, $descuento];
    }

    /**
     * Resolve the administrative_charge for the given assessment batch, charged once
     * per document from the latest applicable statute (see resolveLatestStatute()).
     *
     * @param  array<Assessment>  $assessments
     */
    protected function resolveAdministrativeCharge(array $assessments): Money
    {
        return $this->resolveLatestStatute($assessments)?->administrative_charge ?? MoneyFactory::zero();
    }

    /**
     * Resolve the latest statute from the assessment batch, used for due-date and leniency offset.
     *
     * @param  array<Assessment>  $assessments
     */
    protected function resolveLatestStatute(array $assessments): ?Statute
    {
        return collect($assessments)
            ->sortByDesc('fiscal_year')
            ->map(fn (Assessment $a) => $a->statute)
            ->filter()
            ->first();
    }

    protected function assertDebtWithinRange(Money $total, ?float $minimum_debt, ?float $maximum_debt): void
    {
        if ($minimum_debt !== null && $total->lessThan(MoneyFactory::fromDecimalString((string) $minimum_debt))) {
            throw new PropertyTaxDebtOutOfRangeException(
                'exceptions.office.treasury.property_tax.debt_below_minimum',
                ['total' => MoneyFactory::toDecimalString($total), 'minimum' => $minimum_debt]
            );
        }

        if ($maximum_debt !== null && $total->greaterThan(MoneyFactory::fromDecimalString((string) $maximum_debt))) {
            throw new PropertyTaxDebtOutOfRangeException(
                'exceptions.office.treasury.property_tax.debt_above_maximum',
                ['total' => MoneyFactory::toDecimalString($total), 'maximum' => $maximum_debt]
            );
        }
    }

    /**
     * The most recent pending (unpaid, not annulled) invoice, regular or
     * authorized, whose fiscal years overlap the given ones. An invoice stays
     * pending through its whole due date, when it has no due date, or while a
     * recent electronic payment on it is still open (same rule as
     * treasury:annul-expired-invoices).
     *
     * @param  array<int>  $years
     */
    public function findPendingInvoiceOverlappingYears(Property $property, array $years, ?CarbonInterface $now = null): Invoice|AuthorizedInvoice|null
    {
        return InvoiceSeries::pendingOverlapping($property, $years, $now ?? Carbon::now());
    }

    /**
     * @param  array<int>  $years
     *
     * @throws PropertyTaxPendingInvoiceOverlapException
     */
    protected function assertNoPendingInvoiceOverlap(Property $property, array $years, CarbonInterface $now): void
    {
        $pending = $this->findPendingInvoiceOverlappingYears($property, $years, $now);

        if ($pending !== null) {
            throw new PropertyTaxPendingInvoiceOverlapException(
                'exceptions.office.treasury.property_tax.pending_invoice_overlap',
                ['consecutive' => $pending->consecutive],
            );
        }
    }

    public function generateInvoiceForProperty(
        Property $property,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
        bool $skip_pending_overlap_check = false,
    ): Invoice {
        $now ??= Carbon::now();

        // Preview (non-persisting) to guard the range before any DB writes.
        $preview_assessments = $this->calculation_service->calculate(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );
        $preview_filtered = $filter_years !== null
            ? array_values(array_filter(
                $preview_assessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $preview_assessments;
        $preview_amount = array_reduce(
            $preview_filtered,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_amount->add($preview_admin_charge), $minimum_debt, $maximum_debt);

        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $assessments = $filter_years !== null
            ? array_values(array_filter(
                $calculation_result['assessments'],
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $calculation_result['assessments'];
        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $amount = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $assessment) => $carry->add($assessment->total),
            MoneyFactory::zero(),
        );

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        $invoice = DB::transaction(function () use ($property, $amount, $adminCharge, $years, $dueDate, $now, $skip_pending_overlap_check) {
            if (! $skip_pending_overlap_check) {
                // Serialize concurrent generations for the same property so the
                // overlap check and the insert cannot interleave.
                Property::query()->whereKey($property->id)->lockForUpdate()->first();

                $this->assertNoPendingInvoiceOverlap($property, $years, $now);
            }

            $consecutive = Invoice::nextConsecutive(siblings: [AuthorizedInvoice::class]);
            $total = $amount->add($adminCharge);
            $barcode = $this->barcode_service->generate($consecutive, $total, $dueDate);

            return Invoice::create([
                'property_id' => $property->id,
                'consecutive' => $consecutive,
                'amount' => $total,
                'administrative_charge' => $adminCharge->isZero() ? null : $adminCharge,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
            ]);
        });

        $invoice->assessments()->attach($assessments);

        SyncPropertyTaxLiquidation::dispatch($invoice->consecutive)->afterCommit();

        return $invoice;
    }

    public function generateAndPersistInvoiceForProperty(
        Property $property,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
        bool $skip_pending_overlap_check = false,
    ): Invoice {
        $invoice = $this->generateInvoiceForProperty(
            property: $property,
            filter_years: $filter_years,
            minimum_debt: $minimum_debt,
            maximum_debt: $maximum_debt,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
            skip_pending_overlap_check: $skip_pending_overlap_check,
        );

        return $invoice;
    }

    /**
     * Persuasive invoices must select at least one fiscal year and, on
     * templates with the "Años anteriores" aggregate row, the selected years
     * must be consecutive. Templates without that row (IPU) may skip years in
     * between. Only enforced for manually-created invoices — mass generation
     * applies a from/to-year range filter across a whole portfolio, not
     * staff-picked years.
     *
     * @param  array<int>  $filter_years
     *
     * @throws PropertyTaxInvalidNoticeYearsException
     */
    protected function assertPersuasiveInvoiceYearsAreConsecutive(array $filter_years, PersuasiveInvoiceTemplate $template): void
    {
        $selected = array_values(array_unique(array_map('intval', $filter_years)));
        sort($selected);

        if ($selected === []) {
            throw new PropertyTaxInvalidNoticeYearsException('exceptions.office.treasury.property_tax.notice_years_empty');
        }

        if ($template->hasPriorYearsTotal() && $selected !== range(min($selected), max($selected))) {
            throw new PropertyTaxInvalidNoticeYearsException('exceptions.office.treasury.property_tax.notice_years_not_consecutive');
        }
    }

    /**
     * The fiscal years already carried by the property's active persuasive
     * invoices (not annulled and unpaid, manual or mass-generated), each
     * mapped to the consecutive of the newest invoice that carries it.
     *
     * @return array<int, int>
     */
    public function activePersuasiveInvoiceYears(Property $property): array
    {
        $years = [];

        $property->persuasiveInvoices()
            ->notAnnulled()
            ->whereNull('paid_at')
            ->oldest()
            ->get(['id', 'consecutive', 'years', 'created_at'])
            ->each(function (PersuasiveInvoice $invoice) use (&$years): void {
                foreach ($invoice->years ?? [] as $year) {
                    $years[(int) $year] = $invoice->consecutive;
                }
            });

        ksort($years);

        return $years;
    }

    /**
     * A manually-created persuasive invoice may not repeat a fiscal year that
     * an active persuasive invoice already carries: that invoice must be
     * annulled (or paid) first.
     *
     * @param  array<int>  $filter_years
     *
     * @throws PropertyTaxInvalidNoticeYearsException
     */
    protected function assertPersuasiveInvoiceYearsNotAlreadyInvoiced(Property $property, array $filter_years): void
    {
        $invoiced = array_intersect_key(
            $this->activePersuasiveInvoiceYears($property),
            array_flip(array_map('intval', $filter_years)),
        );

        if ($invoiced === []) {
            return;
        }

        throw new PropertyTaxInvalidNoticeYearsException(
            'exceptions.office.treasury.property_tax.notice_years_already_invoiced',
            [
                'years' => implode(', ', array_keys($invoiced)),
                'consecutive' => implode(', ', array_unique(array_values($invoiced))),
            ],
        );
    }

    /**
     * Generate and persist a persuasive invoice for a property.
     *
     * Unlike generateInvoiceForProperty(), this:
     *  - Creates a PersuasiveInvoice record (separate table, separate consecutive series).
     *  - Does not check for regular-invoice overlaps — persuasive invoices are independent.
     *
     * $batch is null for a manually/individually-created invoice (staff
     * picking one property's years) and set for one produced by a
     * PersuasiveInvoiceGeneration mass-generation run. $consecutive lets a
     * caller supply an explicit number (e.g. a fixed test fixture); leave it
     * null to have it resolved transactionally via PersuasiveInvoice::nextConsecutive().
     *
     * @throws PropertyTaxDebtOutOfRangeException
     * @throws PropertyTaxInvalidNoticeYearsException
     * @throws PropertyTaxCalculationException
     */
    public function generatePersuasiveInvoiceForProperty(
        Property $property,
        ?PersuasiveInvoiceGeneration $batch = null,
        ?int $consecutive = null,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
        ?int $floor = null,
    ): PersuasiveInvoice {
        $now ??= Carbon::now();

        $preview_assessments = $this->calculation_service->calculate(
            property: $property,
            interest_enabled: true,
            incentive_discount_enabled: true,
            interest_discount_enabled: true,
            to: $to,
            now: $now,
        );
        $preview_filtered = $filter_years !== null
            ? array_values(array_filter(
                $preview_assessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $preview_assessments;
        $preview_amount = array_reduce(
            $preview_filtered,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_amount->add($preview_admin_charge), $minimum_debt, $maximum_debt);

        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: true,
            incentive_discount_enabled: true,
            interest_discount_enabled: true,
            to: $to,
            now: $now,
        );

        $allAssessments = $calculation_result['assessments'];
        $template = PersuasiveInvoiceTemplate::resolveForTenant();

        if ($batch === null && $filter_years !== null) {
            $this->assertPersuasiveInvoiceYearsAreConsecutive($filter_years, $template);
            $this->assertPersuasiveInvoiceYearsNotAlreadyInvoiced($property, $filter_years);
        }

        $assessments = $filter_years !== null
            ? array_values(array_filter(
                $allAssessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $allAssessments;

        if (empty($assessments)) {
            throw new PropertyTaxDebtOutOfRangeException('exceptions.office.treasury.property_tax.no_pending_debt');
        }

        $prior_assessments = $template->hasPriorYearsTotal() && $filter_years !== null && $filter_years !== []
            ? array_values(array_filter(
                $allAssessments,
                fn (Assessment $a) => $a->fiscal_year < min($filter_years),
            ))
            : [];

        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $amount = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $total = $amount->add($adminCharge);

        $prior_fiscal_years = array_map(fn (Assessment $a) => $a->fiscal_year, $prior_assessments);
        $prior_amount = $prior_assessments !== []
            ? array_reduce($prior_assessments, fn (Money $carry, Assessment $a) => $carry->add($a->total), MoneyFactory::zero())
            : null;

        [$prior_predial, $prior_interest, $prior_sobretasa, $prior_descuento] = $prior_assessments !== []
            ? $this->sumPriorYearsBreakdown($prior_assessments)
            : [null, null, null, null];

        $persuasiveInvoice = DB::transaction(function () use (
            $property, $batch, $consecutive, $floor, $total, $adminCharge, $years, $dueDate,
            $prior_amount, $prior_fiscal_years, $prior_predial, $prior_interest, $prior_sobretasa, $prior_descuento,
        ) {
            $resolvedConsecutive = $consecutive ?? PersuasiveInvoice::nextConsecutive($floor ?? 1);
            $barcode = $this->barcode_service->generate($resolvedConsecutive, $total, $dueDate);

            return PersuasiveInvoice::create([
                'property_id' => $property->id,
                'persuasive_invoice_generation_id' => $batch?->id,
                'consecutive' => $resolvedConsecutive,
                'amount' => $total,
                'administrative_charge' => $adminCharge->isZero() ? null : $adminCharge,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
                'prior_years_amount' => $prior_amount,
                'prior_years_from' => $prior_fiscal_years !== [] ? min($prior_fiscal_years) : null,
                'prior_years_to' => $prior_fiscal_years !== [] ? max($prior_fiscal_years) : null,
                'prior_years_predial' => $prior_predial,
                'prior_years_interest' => $prior_interest,
                'prior_years_sobretasa' => $prior_sobretasa,
                'prior_years_descuento' => $prior_descuento,
            ]);
        });

        $persuasiveInvoice->assessments()->attach($assessments);

        return $persuasiveInvoice;
    }

    /**
     * Create an AuthorizedInvoice by reusing assessments already listed on an
     * existing AccountStatement — an exceptional invoicing path staff use
     * outside the normal invoice-generation flow. Unlike
     * generateInvoiceForProperty()/generatePersuasiveInvoiceForProperty(),
     * this does not recalculate assessments; it takes the ones already
     * attached to the account statement (optionally a subset of them).
     *
     * Otherwise it is an invoice like any other: the same pending-invoice
     * overlap rule applies and it is mirrored to Financiero.
     *
     * @param  array<string>|null  $assessmentIds  Subset of the statement's assessment IDs to invoice; null invoices all of them.
     *
     * @throws PropertyTaxCalculationException
     * @throws PropertyTaxPendingInvoiceOverlapException
     */
    public function generateAuthorizedInvoiceFromAccountStatement(
        AccountStatement $accountStatement,
        ?array $assessmentIds = null,
        ?CarbonInterface $now = null,
    ): AuthorizedInvoice {
        $now ??= Carbon::now();

        $assessments = $accountStatement->assessments()
            ->when($assessmentIds !== null, fn ($q) => $q->whereIn('property_tax_assessments.id', $assessmentIds))
            ->get()
            ->all();

        if ($assessments === []) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.no_fiscal_years_for_invoice');
        }

        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $amount = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        $authorizedInvoice = DB::transaction(function () use ($accountStatement, $amount, $adminCharge, $years, $dueDate, $assessments, $now) {
            // Same pending-invoice rule as regular invoices: serialize generations
            // for the property so the overlap check and the insert cannot interleave.
            $property = Property::query()->whereKey($accountStatement->property_id)->lockForUpdate()->firstOrFail();
            $this->assertNoPendingInvoiceOverlap($property, $years, $now);

            $consecutive = AuthorizedInvoice::nextConsecutive(siblings: [Invoice::class]);
            $total = $amount->add($adminCharge);
            $barcode = $this->barcode_service->generate($consecutive, $total, $dueDate);

            $authorizedInvoice = AuthorizedInvoice::create([
                'property_id' => $accountStatement->property_id,
                'account_statement_id' => $accountStatement->id,
                'consecutive' => $consecutive,
                'amount' => $total,
                'administrative_charge' => $adminCharge->isZero() ? null : $adminCharge,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
            ]);

            $authorizedInvoice->assessments()->attach($assessments);

            return $authorizedInvoice;
        });

        SyncPropertyTaxLiquidation::dispatch($authorizedInvoice->consecutive)->afterCommit();

        return $authorizedInvoice;
    }

    /**
     * Create an Agreement (payment plan) by reusing assessments already
     * listed on an existing AccountStatement, and financiero-supplied
     * installment schedule. Like generateAuthorizedInvoiceFromAccountStatement(),
     * this does not recalculate assessments; there is also no domain rule
     * for the installment schedule itself — financiero/staff decide it, this
     * only validates that it sums to the assessments' total.
     *
     * @param  array<string>|null  $assessmentIds  Subset of the statement's assessment IDs to include; null includes all of them.
     * @param  array<array{due_date: CarbonInterface|string, amount: float}>  $installments
     *
     * @throws PropertyTaxCalculationException
     */
    public function createAgreementFromAccountStatement(
        AccountStatement $accountStatement,
        array $installments,
        ?array $assessmentIds = null,
        ?CarbonInterface $now = null,
    ): Agreement {
        $now ??= Carbon::now();

        $assessments = $accountStatement->assessments()
            ->when($assessmentIds !== null, fn ($q) => $q->whereIn('property_tax_assessments.id', $assessmentIds))
            ->get()
            ->all();

        if ($assessments === []) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.no_fiscal_years_for_agreement');
        }

        $amount = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );

        $installmentsTotal = array_reduce(
            $installments,
            fn (Money $carry, array $installment) => $carry->add(MoneyFactory::fromDecimalString((string) $installment['amount'])),
            MoneyFactory::zero(),
        );

        if (! $installmentsTotal->equals($amount)) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.property_tax.installments_total_mismatch',
                [
                    'installments_total' => MoneyFactory::toDecimalString($installmentsTotal),
                    'agreement_total' => MoneyFactory::toDecimalString($amount),
                ]
            );
        }

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        $agreement = DB::transaction(function () use ($accountStatement, $amount, $years, $installments, $assessments, $now) {
            $this->guardAgainstActiveAgreementOverlap($accountStatement->property_id, $years);

            $consecutive = Agreement::nextConsecutive();

            $agreement = Agreement::create([
                'property_id' => $accountStatement->property_id,
                'account_statement_id' => $accountStatement->id,
                'consecutive' => $consecutive,
                'total_amount' => $amount,
                'years' => $years,
                'agreed_at' => $now,
                'ip' => request()?->ip(),
            ]);

            $agreement->assessments()->attach($assessments);

            foreach ($installments as $index => $installment) {
                $agreement->installments()->create([
                    'number' => $index + 1,
                    'due_date' => $installment['due_date'],
                    'amount' => $installment['amount'],
                ]);
            }

            app(LedgerOutbox::class)->record(LedgerEventKind::CHARGE, $agreement, $agreement->agreed_at);

            return $agreement;
        });

        return $agreement;
    }

    /**
     * The given fiscal years that are already in one of the property's live
     * (neither annulled nor paid) agreements.
     *
     * @param  array<int>  $years
     * @return Collection<int, int>
     */
    public function activeAgreementYearsOverlapping(?string $propertyId, array $years, bool $lock = false): Collection
    {
        return Agreement::query()
            ->where('property_id', $propertyId)
            ->whereNull('annulled_at')
            ->whereNull('paid_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->pluck('years')
            ->flatten()
            ->intersect($years)
            ->map(fn ($year): int => (int) $year)
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * A property may have only one live (neither annulled nor paid) agreement
     * per fiscal year; the legacy create page enforced the same rule on
     * property + vigencia. Locks the property's live agreements so two
     * concurrent requests cannot both pass the check.
     *
     * @param  array<int>  $years
     *
     * @throws PropertyTaxCalculationException
     */
    public function guardAgainstActiveAgreementOverlap(?string $propertyId, array $years): void
    {
        $overlappingYears = $this->activeAgreementYearsOverlapping($propertyId, $years, lock: true);

        if ($overlappingYears->isNotEmpty()) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.property_tax.agreement_already_active',
                ['years' => $overlappingYears->implode(', ')]
            );
        }
    }

    public function generateAccountStatementForProperty(
        Property $property,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): AccountStatement {
        return $this->buildAccountStatement(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
            filter_years: $filter_years,
            minimum_debt: $minimum_debt,
            maximum_debt: $maximum_debt,
        )['account_statement'];
    }

    /**
     * @return array{account_statement: AccountStatement, assessments: array<Assessment>}
     */
    protected function buildAccountStatement(
        Property $property,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?CarbonInterface $to,
        ?CarbonInterface $now,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
    ): array {
        $now ??= Carbon::now();

        // Preview (non-persisting) to guard the range before any DB writes.
        $preview_assessments = $this->calculation_service->calculate(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );
        $preview_filtered = $filter_years !== null
            ? array_values(array_filter(
                $preview_assessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $preview_assessments;
        $preview_total = array_reduce(
            $preview_filtered,
            fn (Money $carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_total->add($preview_admin_charge), $minimum_debt, $maximum_debt);

        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $assessments = $calculation_result['assessments'];

        if ($filter_years !== null) {
            $assessments = array_values(array_filter(
                $assessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ));
        }

        $total = array_reduce(
            $assessments,
            fn (Money $carry, Assessment $assessment) => $carry->add($assessment->total),
            MoneyFactory::zero(),
        );

        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $validBefore = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $account_statement = new AccountStatement([
            'property_id' => $property->id,
            'years' => array_map(fn (Assessment $a) => $a->fiscal_year, $assessments),
            'valid_before' => $validBefore,
            'administrative_charge' => $adminCharge->isZero() ? null : $adminCharge,
        ]);

        return ['account_statement' => $account_statement, 'assessments' => $assessments];
    }

    public function generateAndPersistAccountStatementForProperty(
        Property $property,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): AccountStatement {
        [
            'account_statement' => $account_statement,
            'assessments' => $assessments,
        ] = $this->buildAccountStatement(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
            filter_years: $filter_years,
            minimum_debt: $minimum_debt,
            maximum_debt: $maximum_debt,
        );

        DB::transaction(function () use ($account_statement, $assessments) {
            $account_statement->consecutive = AccountStatement::nextConsecutive();
            $account_statement->save();
            $account_statement->assessments()->attach($assessments);
        });

        return $account_statement;
    }

    /**
     * The total the property currently owes, calculated without persisting.
     *
     * @throws PropertyTaxCalculationException
     */
    public function outstandingDebtForProperty(Property $property, ?CarbonInterface $now = null): Money
    {
        return array_reduce(
            $this->calculation_service->calculate(property: $property, now: $now),
            fn (Money $carry, Assessment $assessment) => $carry->add($assessment->total),
            MoneyFactory::zero(),
        );
    }

    /**
     * Whether the property has a record for the current vigencia (fiscal year), required to issue a clearance certificate.
     */
    public function hasRecordForCurrentVigencia(Property $property, ?CarbonInterface $now = null): bool
    {
        return $property->records()->where('fiscal_year', ($now ?? Carbon::now())->year)->exists();
    }

    /**
     * @param  array{purpose?: string|null, cash_receipt_number?: string|null}  $attrs
     *
     * @throws PropertyTaxCalculationException
     * @throws PropertyTaxOutstandingDebtException
     */
    public function createClearanceCertificateForProperty(
        Property $property,
        array $attrs,
        ?CarbonInterface $now = null,
    ): ClearanceCertificate {
        $now ??= Carbon::now();

        if (! $this->hasRecordForCurrentVigencia($property, $now)) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.property_tax.clearance_without_current_vigencia',
                ['year' => $now->year],
            );
        }

        $debt = $this->outstandingDebtForProperty($property, $now);

        if ($debt->isPositive()) {
            throw new PropertyTaxOutstandingDebtException(
                'exceptions.office.treasury.property_tax.clearance_with_outstanding_debt',
                ['total' => MoneyFactory::toDecimalString($debt)],
            );
        }

        return DB::transaction(function () use ($property, $attrs, $now) {
            return ClearanceCertificate::create([
                'property_id' => $property->id,
                'consecutive' => ClearanceCertificate::nextConsecutive(),
                'valid_until' => $now->copy()->endOfYear(),
                'purpose' => $attrs['purpose'] ?? null,
                'cash_receipt_number' => $attrs['cash_receipt_number'] ?? null,
                'created_by' => request()?->user()?->id,
                'ip' => request()?->ip(),
            ]);
        });
    }

    /**
     * The property's current (latest fiscal year), active owners, deduplicated by identification number.
     *
     * @return Collection<int, PropertyOwner>
     */
    public function activeOwnersForProperty(Property $property): Collection
    {
        $latestYear = $property->owners()->max('fiscal_year');

        if ($latestYear === null) {
            return collect();
        }

        return $property->owners()
            ->inYear($latestYear)
            ->main()
            ->orderBy('order')
            ->get()
            ->unique('identification_number')
            ->values();
    }

    /**
     * The data the clearance certificate PDF prints, shared by the staff and
     * the citizen downloads.
     *
     * @return array{property: Property, clearanceCertificate: ClearanceCertificate, latest_record: PropertyRecord|null, main_owner: PropertyOwner|null, owners: Collection<int, PropertyOwner>, processed_by_name: string|null, signer_name: string|null, signer_title: string|null}
     */
    public function clearanceCertificatePdfData(Property $property, ClearanceCertificate $clearanceCertificate): array
    {
        $documentSettings = DocumentSetting::current();

        return [
            'property' => $property,
            'clearanceCertificate' => $clearanceCertificate,
            'latest_record' => $property->latest_record,
            'main_owner' => $property->owners()->mainAsOf(($clearanceCertificate->created_at ?? now())->year)->first(),
            'owners' => $this->activeOwnersForProperty($property),
            'processed_by_name' => $clearanceCertificate->creator?->name,
            'signer_name' => $documentSettings->clearance_signer_name,
            'signer_title' => $documentSettings->clearance_signer_title,
        ];
    }
}

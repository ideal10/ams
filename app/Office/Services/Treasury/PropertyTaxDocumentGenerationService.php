<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Office\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Office\Exceptions\Treasury\PropertyTaxOutstandingDebtException;
use App\Office\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Office\Exceptions\Treasury\PropertyTaxYearsNotOpenException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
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
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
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
        protected FinancieroPostingRecorder $postings,
        protected YearAmounts $year_amounts,
    ) {}

    /**
     * Calculates and saves the assessments of the given fiscal years, all of
     * the outstanding ones by default.
     *
     * @param  array<int>|null  $filter_years
     * @return list<Assessment>
     */
    protected function calculateAssessments(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
        ?array $filter_years = null,
    ): array {
        return $this->ofYears($this->calculation_service->calculateAndPersist(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        ), $filter_years);
    }

    /**
     * @param  array<Assessment>  $assessments
     * @param  array<int>|null  $years  all of them when null
     * @return list<Assessment>
     */
    protected function ofYears(array $assessments, ?array $years): array
    {
        return $years === null
            ? array_values($assessments)
            : array_values(array_filter($assessments, fn (Assessment $assessment): bool => in_array($assessment->fiscal_year, $years)));
    }

    /**
     * What a document of these assessments charges, in whole pesos: its amount
     * per fiscal year, its administrative charge and its total. The charge is
     * rounded up first, so the years do not depend on it.
     *
     * @param  array<Assessment>  $assessments
     * @return array{amount: Money, administrative_charge: Money|null, year_amounts: list<array<string, int|string|null>>}
     *
     * @throws PropertyTaxCalculationException
     */
    public function amountsFor(array $assessments): array
    {
        $charge = $this->wholeAdministrativeCharge($assessments);
        $yearAmounts = $this->year_amounts->allocate($assessments, $charge);

        return ['amount' => YearAmounts::total($yearAmounts), 'administrative_charge' => $charge, 'year_amounts' => $yearAmounts];
    }

    /**
     * What a document of the chosen years would charge, for the pages where
     * they are chosen. Nothing is saved.
     *
     * @param  array<Assessment>  $assessments  every outstanding year
     * @param  array<int>  $years  the chosen ones
     * @return array{years: list<int>, rows: array<int, array{total_value: int, total_interest: int, total_incentive_discount: int, total_interest_discount: int, total: int}>, total_interest: int, total_incentive_discount: int, total_interest_discount: int, administrative_charge: int, total: int}
     *
     * @throws PropertyTaxCalculationException
     */
    public function preview(array $assessments, array $years): array
    {
        $chosen = $this->ofYears($assessments, $years);
        $charge = (int) MoneyFactory::toWholeUnitDecimalString($chosen === [] ? MoneyFactory::zero() : $this->wholeAdministrativeCharge($chosen) ?? MoneyFactory::zero());
        $rows = AssessmentLiquidationTable::summaryRows($this->year_amounts->allocateChosen($assessments, $years));
        $chosenRows = array_intersect_key($rows, array_flip($years));

        return [
            'years' => array_keys($chosenRows),
            'rows' => $rows,
            'total_interest' => array_sum(array_column($chosenRows, 'total_interest')),
            'total_incentive_discount' => array_sum(array_column($chosenRows, 'total_incentive_discount')),
            'total_interest_discount' => array_sum(array_column($chosenRows, 'total_interest_discount')),
            'administrative_charge' => $charge,
            'total' => array_sum(array_column($chosenRows, 'total')) + $charge,
        ];
    }

    /**
     * Refuses a property whose debt is out of the range, before anything is saved.
     *
     * @param  array<int>|null  $filter_years
     *
     * @throws PropertyTaxDebtOutOfRangeException
     */
    protected function assertPropertyDebtWithinRange(
        Property $property,
        ?array $filter_years,
        ?float $minimum_debt,
        ?float $maximum_debt,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?CarbonInterface $to,
        ?CarbonInterface $now,
    ): void {
        $preview = $this->ofYears($this->calculation_service->calculate(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        ), $filter_years);

        $this->assertDebtWithinRange($this->amountsFor($preview)['amount'], $minimum_debt, $maximum_debt);
    }

    /**
     * What the prior years add up to per printed column, for the persuasive
     * invoice's aggregate row.
     *
     * @param  array<Assessment>  $assessments
     * @return array<string, Money|null> the invoice's `prior_years_*` amounts, null without prior years
     */
    protected function priorYearsAmounts(array $assessments): array
    {
        $rows = $this->year_amounts->allocate($assessments);
        $columns = AssessmentLiquidationTable::persuasiveTotals($rows);
        $money = fn (int $pesos): ?Money => $rows === [] ? null : MoneyFactory::fromDecimalString((string) $pesos);

        return [
            'prior_years_amount' => $rows === [] ? null : YearAmounts::total($rows),
            'prior_years_predial' => $money($columns['predial']),
            'prior_years_interest' => $money($columns['interest']),
            'prior_years_sobretasa' => $money($columns['sobretasa']),
            'prior_years_descuento' => $money($columns['descuento']),
        ];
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
     * The charge as a document bills it, in whole pesos; null when there is none.
     *
     * @param  array<Assessment>  $assessments
     */
    protected function wholeAdministrativeCharge(array $assessments): ?Money
    {
        $charge = MoneyFactory::ceilToMajorUnit($this->resolveAdministrativeCharge($assessments));

        return $charge->isZero() ? null : $charge;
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

    /**
     * An account statement stays as it was issued, so its years may have been
     * paid or settled since.
     *
     * @param  array<Assessment>  $assessments
     *
     * @throws PropertyTaxYearsNotOpenException
     */
    protected function assertStillOwed(array $assessments): void
    {
        $years = PropertyRecord::query()
            ->whereIn('id', array_map(fn (Assessment $assessment): string => $assessment->record_id, $assessments))
            ->where(fn (Builder $query) => $query->whereNotNull('paid_at')->orWhereNotNull('settled_at'))
            ->lockForUpdate()
            ->pluck('fiscal_year');

        if ($years->isNotEmpty()) {
            throw new PropertyTaxYearsNotOpenException(
                'exceptions.office.treasury.property_tax.years_not_outstanding',
                ['years' => $years->unique()->sort()->implode(', ')],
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

        $this->assertPropertyDebtWithinRange($property, $filter_years, $minimum_debt, $maximum_debt, $interest_enabled, $incentive_discount_enabled, $interest_discount_enabled, $to, $now);

        $assessments = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
            filter_years: $filter_years,
        );
        $amounts = $this->amountsFor($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        return DB::transaction(function () use ($property, $assessments, $amounts, $years, $dueDate, $now, $skip_pending_overlap_check): Invoice {
            if (! $skip_pending_overlap_check) {
                // Serialize concurrent generations for the same property so the
                // overlap check and the insert cannot interleave.
                Property::query()->whereKey($property->id)->lockForUpdate()->first();

                $this->assertNoPendingInvoiceOverlap($property, $years, $now);
            }

            $consecutive = Invoice::nextConsecutive(siblings: [AuthorizedInvoice::class]);
            $barcode = $this->barcode_service->generate($consecutive, $amounts['amount'], $dueDate);

            $invoice = Invoice::create([
                'property_id' => $property->id,
                'consecutive' => $consecutive,
                ...$amounts,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
            ]);

            $invoice->assessments()->attach($assessments);
            $this->postings->sync($invoice);

            return $invoice;
        });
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

        $this->assertPropertyDebtWithinRange($property, $filter_years, $minimum_debt, $maximum_debt, interest_enabled: true, incentive_discount_enabled: true, interest_discount_enabled: true, to: $to, now: $now);

        $allAssessments = $this->calculateAssessments(property: $property, to: $to, now: $now);
        $template = PersuasiveInvoiceTemplate::resolveForTenant();

        if ($batch === null && $filter_years !== null) {
            $this->assertPersuasiveInvoiceYearsAreConsecutive($filter_years, $template);
            $this->assertPersuasiveInvoiceYearsNotAlreadyInvoiced($property, $filter_years);
        }

        $assessments = $this->ofYears($allAssessments, $filter_years);

        if (empty($assessments)) {
            throw new PropertyTaxDebtOutOfRangeException('exceptions.office.treasury.property_tax.no_pending_debt');
        }

        $prior_assessments = $template->hasPriorYearsTotal() && $filter_years !== null && $filter_years !== []
            ? array_values(array_filter(
                $allAssessments,
                fn (Assessment $a) => $a->fiscal_year < min($filter_years),
            ))
            : [];

        $amounts = $this->amountsFor($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $prior_fiscal_years = array_map(fn (Assessment $a) => $a->fiscal_year, $prior_assessments);
        $prior_amounts = $this->priorYearsAmounts($prior_assessments);

        return DB::transaction(function () use (
            $property, $batch, $consecutive, $floor, $amounts, $years, $dueDate, $assessments, $prior_fiscal_years, $prior_amounts,
        ): PersuasiveInvoice {
            $resolvedConsecutive = $consecutive ?? PersuasiveInvoice::nextConsecutive($floor ?? 1);
            $barcode = $this->barcode_service->generate($resolvedConsecutive, $amounts['amount'], $dueDate);

            $persuasiveInvoice = PersuasiveInvoice::create([
                'property_id' => $property->id,
                'persuasive_invoice_generation_id' => $batch?->id,
                'consecutive' => $resolvedConsecutive,
                ...$amounts,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
                ...$prior_amounts,
                'prior_years_from' => $prior_fiscal_years !== [] ? min($prior_fiscal_years) : null,
                'prior_years_to' => $prior_fiscal_years !== [] ? max($prior_fiscal_years) : null,
            ]);

            $persuasiveInvoice->assessments()->attach($assessments);

            return $persuasiveInvoice;
        });
    }

    /**
     * Create an AuthorizedInvoice by reusing assessments already listed on an
     * existing AccountStatement — an exceptional invoicing path staff use
     * outside the normal invoice-generation flow. Unlike
     * generateInvoiceForProperty()/generatePersuasiveInvoiceForProperty(),
     * this does not recalculate assessments; it takes the ones already
     * attached to the account statement (optionally a subset of them), and
     * charges for them the pesos the statement says.
     *
     * Otherwise it is an invoice like any other: the same pending-invoice
     * overlap rule applies and Financiero gets a copy of it.
     *
     * @param  array<string>|null  $assessmentIds  Subset of the statement's assessment IDs to invoice; null invoices all of them.
     * @param  bool  $chargesAdministration  false for the years an agreement's payment settles, since agreements carry no administrative charge
     *
     * @throws PropertyTaxCalculationException
     * @throws PropertyTaxYearsNotOpenException when one of the years is no longer owed
     * @throws PropertyTaxPendingInvoiceOverlapException
     */
    public function generateAuthorizedInvoiceFromAccountStatement(
        AccountStatement $accountStatement,
        ?array $assessmentIds = null,
        ?CarbonInterface $now = null,
        bool $chargesAdministration = true,
    ): AuthorizedInvoice {
        $now ??= Carbon::now();

        $assessments = $accountStatement->assessments()
            ->when($assessmentIds !== null, fn ($q) => $q->whereIn('property_tax_assessments.id', $assessmentIds))
            ->get()
            ->all();

        if ($assessments === []) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.no_fiscal_years_for_invoice');
        }

        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $charge = $chargesAdministration ? $this->wholeAdministrativeCharge($assessments) : null;
        $yearAmounts = YearAmounts::copy($accountStatement->yearAmounts(), $years, $charge);
        $amounts = ['amount' => YearAmounts::total($yearAmounts), 'administrative_charge' => $charge, 'year_amounts' => $yearAmounts];

        return DB::transaction(function () use ($accountStatement, $amounts, $years, $dueDate, $assessments, $now): AuthorizedInvoice {
            // Same pending-invoice rule as regular invoices: serialize generations
            // for the property so the overlap check and the insert cannot interleave.
            $property = Property::query()->whereKey($accountStatement->property_id)->lockForUpdate()->firstOrFail();
            $this->assertStillOwed($assessments);
            $this->assertNoPendingInvoiceOverlap($property, $years, $now);

            $consecutive = AuthorizedInvoice::nextConsecutive(siblings: [Invoice::class]);
            $barcode = $this->barcode_service->generate($consecutive, $amounts['amount'], $dueDate);

            $authorizedInvoice = AuthorizedInvoice::create([
                'property_id' => $accountStatement->property_id,
                'account_statement_id' => $accountStatement->id,
                'consecutive' => $consecutive,
                ...$amounts,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
            ]);

            $authorizedInvoice->assessments()->attach($assessments);
            $this->postings->sync($authorizedInvoice);

            return $authorizedInvoice;
        });
    }

    /**
     * Create an Agreement (payment plan) by reusing assessments already
     * listed on an existing AccountStatement, and financiero-supplied
     * installment schedule. Like generateAuthorizedInvoiceFromAccountStatement(),
     * this does not recalculate assessments: it owes the pesos the statement
     * says. There is also no domain rule for the installment schedule itself —
     * financiero/staff decide it, this only validates that it sums to the
     * agreement's total.
     *
     * @param  array<string>|null  $assessmentIds  Subset of the statement's assessment IDs to include; null includes all of them.
     * @param  array<array{due_date: CarbonInterface|string, amount: int|float|string}>  $installments
     * @param  bool  $roundInstallments  see `installmentAmounts()`
     *
     * @throws PropertyTaxCalculationException
     */
    public function createAgreementFromAccountStatement(
        AccountStatement $accountStatement,
        array $installments,
        ?array $assessmentIds = null,
        ?CarbonInterface $now = null,
        bool $roundInstallments = false,
    ): Agreement {
        $now ??= Carbon::now();

        $assessments = $accountStatement->assessments()
            ->when($assessmentIds !== null, fn ($q) => $q->whereIn('property_tax_assessments.id', $assessmentIds))
            ->get()
            ->all();

        if ($assessments === []) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.no_fiscal_years_for_agreement');
        }

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $yearAmounts = YearAmounts::copy($accountStatement->yearAmounts(), $years);
        $total = YearAmounts::total($yearAmounts);
        $installmentAmounts = $this->installmentAmounts(array_column($installments, 'amount'), $total, count($years), $roundInstallments);

        return DB::transaction(function () use ($accountStatement, $total, $yearAmounts, $years, $installments, $installmentAmounts, $assessments, $now): Agreement {
            $this->guardAgainstActiveAgreementOverlap($accountStatement->property_id, $years);

            $consecutive = Agreement::nextConsecutive();

            $agreement = Agreement::create([
                'property_id' => $accountStatement->property_id,
                'account_statement_id' => $accountStatement->id,
                'consecutive' => $consecutive,
                'total_amount' => $total,
                'year_amounts' => $yearAmounts,
                'years' => $years,
                'agreed_at' => $now,
                'ip' => request()?->ip(),
            ]);

            $agreement->assessments()->attach($assessments);

            foreach (array_values($installments) as $index => $installment) {
                $agreement->installments()->create([
                    'number' => $index + 1,
                    'due_date' => Carbon::parse($installment['due_date'])->toDateString(),
                    'amount' => $installmentAmounts[$index],
                ]);
            }

            app(LedgerOutbox::class)->record(LedgerEventKind::CHARGE, $agreement, LocalDate::at($agreement->agreed_at));

            return $agreement;
        });
    }

    /**
     * The installments in whole pesos, adding up to the agreement's total.
     *
     * @param  list<int|float|string>  $amounts
     * @param  bool  $round  takes amounts in cents, as a Financiero from before the contract sends them: each is rounded up and the last one takes the difference, as long as it is only rounding: some years of a statement keep the pesos it gave them, less than one away from the cents in each component
     * @return list<Money>
     *
     * @throws PropertyTaxCalculationException
     */
    private function installmentAmounts(array $amounts, Money $total, int $years, bool $round): array
    {
        $exact = array_map(fn (int|float|string $amount): Money => MoneyFactory::fromDecimalString((string) $amount), $amounts);
        $whole = array_map(MoneyFactory::ceilToMajorUnit(...), $exact);
        $sum = Money::sum(...$exact);
        $rounding = MoneyFactory::fromDecimalString((string) max($years * count(YearAmounts::ALLOCATABLE), count($amounts)));

        if ($round && $total->subtract($sum)->absolute()->lessThanOrEqual($rounding)) {
            $last = array_key_last($whole);
            $whole[$last] = $whole[$last]->add($total->subtract(Money::sum(...$whole)));
        }

        if (! Money::sum(...$whole)->equals($total) || (! $round && ! $sum->equals($total)) || ! end($whole)->isPositive()) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.property_tax.installments_total_mismatch',
                [
                    'installments_total' => MoneyFactory::toDecimalString($sum),
                    'agreement_total' => MoneyFactory::toDecimalString($total),
                ]
            );
        }

        return $whole;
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

        $this->assertPropertyDebtWithinRange($property, $filter_years, $minimum_debt, $maximum_debt, $interest_enabled, $incentive_discount_enabled, $interest_discount_enabled, $to, $now);

        $assessments = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
            filter_years: $filter_years,
        );
        $amounts = $this->amountsFor($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $validBefore = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $account_statement = new AccountStatement([
            'property_id' => $property->id,
            'years' => array_map(fn (Assessment $a) => $a->fiscal_year, $assessments),
            'valid_before' => $validBefore,
            ...Arr::except($amounts, 'amount'),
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
        return $property->records()->where('fiscal_year', LocalDate::at($now)->year)->exists();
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
                ['year' => LocalDate::at($now)->year],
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
                'valid_until' => LocalDate::endOfDay(LocalDate::at($now)->year.'-12-31'),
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
            'main_owner' => $property->owners()->mainAsOf(LocalDate::at($clearanceCertificate->created_at)->year)->first(),
            'owners' => $this->activeOwnersForProperty($property),
            'processed_by_name' => $clearanceCertificate->creator?->name,
            'signer_name' => $documentSettings->clearance_signer_name,
            'signer_title' => $documentSettings->clearance_signer_title,
        ];
    }
}

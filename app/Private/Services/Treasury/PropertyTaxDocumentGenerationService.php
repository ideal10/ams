<?php

namespace App\Private\Services\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Private\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Private\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
            fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
            0.0,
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
     * Sum administrative_charge from all unique statutes covering the given assessments.
     *
     * @param  array<Assessment>  $assessments
     */
    protected function resolveAdministrativeCharge(array $assessments): float
    {
        return collect($assessments)
            ->map(fn (Assessment $a) => $a->statute)
            ->filter()
            ->unique('id')
            ->sum(fn (Statute $s) => (float) ($s->administrative_charge ?? 0));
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

    protected function assertDebtWithinRange(float $total, ?float $minimum_debt, ?float $maximum_debt): void
    {
        if ($minimum_debt !== null && $total < $minimum_debt) {
            throw new PropertyTaxDebtOutOfRangeException(
                "Deuda total ({$total}) inferior al mínimo requerido ({$minimum_debt})."
            );
        }

        if ($maximum_debt !== null && $total > $maximum_debt) {
            throw new PropertyTaxDebtOutOfRangeException(
                "Deuda total ({$total}) superior al máximo permitido ({$maximum_debt})."
            );
        }
    }

    /**
     * The most recent pending (unpaid, unexpired, not annulled) invoice whose
     * fiscal years overlap the given ones.
     *
     * @param  array<int>  $years
     */
    public function findPendingInvoiceOverlappingYears(Property $property, array $years, ?CarbonInterface $now = null): ?Invoice
    {
        $now ??= Carbon::now();

        return $property->invoices()
            ->whereNull('paid_at')
            ->where('due_date', '>', $now)
            ->latest()
            ->get()
            ->first(fn (Invoice $invoice) => array_intersect($years, $invoice->years ?? []) !== []);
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
                "A pending invoice (#{$pending->consecutive}) already covers one or more of the requested fiscal years",
                'org.treasury.property_tax.errors.pending_invoice_overlap',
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
            fn (float $carry, Assessment $a) => $carry + $a->total,
            0.0,
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_amount + $preview_admin_charge, $minimum_debt, $maximum_debt);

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
            fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
            0.0,
        );

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        if (! $skip_pending_overlap_check) {
            $this->assertNoPendingInvoiceOverlap($property, $years, $now);
        }

        $invoice = DB::transaction(function () use ($property, $amount, $adminCharge, $years, $dueDate) {
            $consecutive = Invoice::max('consecutive') + 1;
            $barcode = $this->barcode_service->generate($consecutive, $amount + $adminCharge, $dueDate);

            return Invoice::create([
                'property_id' => $property->id,
                'consecutive' => $consecutive,
                'amount' => $amount + $adminCharge,
                'administrative_charge' => $adminCharge ?: null,
                'years' => $years,
                'due_date' => $dueDate,
                'barcode_string' => $barcode['human'] ?? null,
                'barcode_bytes' => $barcode['raw'] ?? null,
                'ip' => request()?->ip(),
            ]);
        });

        $invoice->assessments()->attach($assessments);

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
     * Generate and persist a persuasive invoice for a property.
     *
     * Unlike generateInvoiceForProperty(), this:
     *  - Creates a PersuasiveInvoice record (separate table, separate consecutive series).
     *  - Does not check for regular-invoice overlaps — persuasive invoices are independent.
     *  - Accepts the consecutive number explicitly (managed by the generation job).
     *
     * @param  int  $consecutive  Consecutive number assigned by the mass generation job.
     *
     * @throws PropertyTaxDebtOutOfRangeException
     * @throws PropertyTaxCalculationException
     */
    public function generatePersuasiveInvoiceForProperty(
        Property $property,
        int $consecutive,
        PersuasiveInvoiceGeneration $batch,
        ?array $filter_years = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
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
            fn (float $carry, Assessment $a) => $carry + $a->total,
            0.0,
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_amount + $preview_admin_charge, $minimum_debt, $maximum_debt);

        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: true,
            incentive_discount_enabled: true,
            interest_discount_enabled: true,
            to: $to,
            now: $now,
        );

        $allAssessments = $calculation_result['assessments'];

        $assessments = $filter_years !== null
            ? array_values(array_filter(
                $allAssessments,
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $allAssessments;

        if (empty($assessments)) {
            throw new PropertyTaxDebtOutOfRangeException('El predio no tiene deuda pendiente.');
        }

        $prior_assessments = $filter_years !== null && $filter_years !== []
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
            fn (float $carry, Assessment $a) => $carry + $a->total,
            0.0,
        );

        $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $barcode = $this->barcode_service->generate($consecutive, $amount + $adminCharge, $dueDate);

        $prior_fiscal_years = array_map(fn (Assessment $a) => $a->fiscal_year, $prior_assessments);
        $prior_amount = $prior_assessments !== []
            ? array_reduce($prior_assessments, fn (float $carry, Assessment $a) => $carry + $a->total, 0.0)
            : null;

        $persuasiveInvoice = $batch->persuasiveInvoices()->create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => $amount + $adminCharge,
            'administrative_charge' => $adminCharge ?: null,
            'years' => $years,
            'due_date' => $dueDate,
            'barcode_string' => $barcode['human'] ?? null,
            'barcode_bytes' => $barcode['raw'] ?? null,
            'ip' => request()?->ip(),
            'prior_years_amount' => $prior_amount,
            'prior_years_from' => $prior_fiscal_years !== [] ? min($prior_fiscal_years) : null,
            'prior_years_to' => $prior_fiscal_years !== [] ? max($prior_fiscal_years) : null,
        ]);

        $persuasiveInvoice->assessments()->attach($assessments);

        return $persuasiveInvoice;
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
            fn (float $carry, Assessment $a) => $carry + $a->total,
            0.0,
        );
        $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
        $this->assertDebtWithinRange($preview_total + $preview_admin_charge, $minimum_debt, $maximum_debt);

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
            fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
            0.0,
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
            'administrative_charge' => $adminCharge ?: null,
        ]);

        return ['account_statement' => $account_statement, 'assessments' => $assessments];
    }

    public function generateAndPersistPersuasiveNoticeForProperty(
        Property $property,
        ?array $filter_years = null,
        ?CarbonInterface $notice_date = null,
        ?float $minimum_debt = null,
        ?float $maximum_debt = null,
        ?CarbonInterface $now = null,
    ): PersuasiveNotice {
        $now ??= Carbon::now();

        $calculation_result = $this->calculateAssessments(property: $property, now: $now);

        $available_years = array_map(fn (Assessment $a) => $a->fiscal_year, $calculation_result['assessments']);

        if ($filter_years !== null) {
            $this->assertNoticeYearsAreConsecutiveFromLatest($filter_years, $available_years);
        }

        $assessments = $filter_years !== null
            ? array_values(array_filter(
                $calculation_result['assessments'],
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $calculation_result['assessments'];

        // Older outstanding years were detailed in a previous notice: they are
        // summarized as a single "Años anteriores" aggregate on this one.
        $prior_assessments = $filter_years !== null
            ? array_values(array_filter(
                $calculation_result['assessments'],
                fn (Assessment $a) => $a->fiscal_year < min($filter_years),
            ))
            : [];
        $prior_years = array_map(fn (Assessment $a) => $a->fiscal_year, $prior_assessments);
        $prior_amount = array_reduce(
            $prior_assessments,
            fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
            0.0,
        );

        $adminCharge = $this->resolveAdministrativeCharge($assessments);

        $amount = array_reduce(
            $assessments,
            fn (float $carry, Assessment $assessment) => $carry + $assessment->total,
            0.0,
        );

        $this->assertDebtWithinRange($amount + $adminCharge, $minimum_debt, $maximum_debt);

        $notice = DB::transaction(fn () => PersuasiveNotice::create([
            'property_id' => $property->id,
            'consecutive' => PersuasiveNotice::max('consecutive') + 1,
            'amount' => $amount + $adminCharge,
            'administrative_charge' => $adminCharge ?: null,
            'years' => array_map(fn (Assessment $a) => $a->fiscal_year, $assessments),
            'prior_years_amount' => $prior_years !== [] ? $prior_amount : null,
            'prior_years_from' => $prior_years !== [] ? min($prior_years) : null,
            'prior_years_to' => $prior_years !== [] ? max($prior_years) : null,
            'notice_date' => $notice_date ?? $now,
            'ip' => request()?->ip(),
        ]));

        $notice->assessments()->attach($assessments);

        return $notice;
    }

    /**
     * Persuasive notices must cover consecutive fiscal years starting at the
     * latest year with outstanding debt; older debt is carried as the
     * "Años anteriores" aggregate instead of being re-detailed.
     *
     * @param  array<int>  $filter_years
     * @param  array<int>  $available_years
     *
     * @throws PropertyTaxInvalidNoticeYearsException
     */
    protected function assertNoticeYearsAreConsecutiveFromLatest(array $filter_years, array $available_years): void
    {
        $selected = array_values(array_unique(array_map('intval', $filter_years)));
        sort($selected);

        if ($selected === []) {
            throw new PropertyTaxInvalidNoticeYearsException(
                'No fiscal years were selected for the persuasive notice',
                'org.treasury.property_tax.errors.notice_years_empty',
            );
        }

        if ($selected !== range(min($selected), max($selected))) {
            throw new PropertyTaxInvalidNoticeYearsException(
                'Persuasive notice fiscal years must be consecutive',
                'org.treasury.property_tax.errors.notice_years_not_consecutive',
            );
        }

        if ($available_years !== [] && max($selected) !== max($available_years)) {
            throw new PropertyTaxInvalidNoticeYearsException(
                'Persuasive notice fiscal years must start from the latest year with outstanding debt',
                'org.treasury.property_tax.errors.notice_years_not_latest',
            );
        }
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
            $account_statement->consecutive = AccountStatement::max('consecutive') + 1;
            $account_statement->save();
            $account_statement->assessments()->attach($assessments);
        });

        return $account_statement;
    }
}

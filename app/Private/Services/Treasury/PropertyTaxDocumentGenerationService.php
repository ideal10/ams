<?php

namespace App\Private\Services\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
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

        $invoice = DB::transaction(fn () => Invoice::create([
            'property_id' => $property->id,
            'consecutive' => Invoice::max('consecutive') + 1,
            'amount' => $amount + $adminCharge,
            'administrative_charge' => $adminCharge ?: null,
            'years' => $years,
            'due_date' => $dueDate,
        ]));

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
        );

        return $invoice;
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

        $assessments = $filter_years !== null
            ? array_values(array_filter(
                $calculation_result['assessments'],
                fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
            ))
            : $calculation_result['assessments'];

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
            'notice_date' => $notice_date ?? $now,
            'ip' => request()?->ip(),
        ]));

        $notice->assessments()->attach($assessments);

        return $notice;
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

<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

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

    public function generateInvoiceForProperty(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): Invoice {
        $now ??= Carbon::now();
        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $assessments = $calculation_result['assessments'];
        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $dueDate = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        $invoice = Invoice::create([
            'amount' => $calculation_result['amount'] + $adminCharge,
            'administrative_charge' => $adminCharge ?: null,
            'years' => $calculation_result['years'],
            'due_date' => $dueDate,
        ]);

        $invoice->assessments()->attach($assessments);

        return $invoice;
    }

    public function generateAndPersistInvoiceForProperty(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): Invoice {
        $invoice = $this->generateInvoiceForProperty(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $invoice->save();

        return $invoice;
    }

    public function generateAccountStatementForProperty(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): AccountStatement {
        $now ??= Carbon::now();
        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $assessments = $calculation_result['assessments'];
        $adminCharge = $this->resolveAdministrativeCharge($assessments);
        $statute = $this->resolveLatestStatute($assessments);
        $validBefore = $statute
            ? $this->due_date_resolver->resolve($assessments, $statute, $now)
            : $now->copy()->addDays(30);

        return new AccountStatement([
            'years' => $calculation_result['years'],
            'valid_before' => $validBefore,
            'administrative_charge' => $adminCharge ?: null,
            'assessments' => $assessments,
        ]);
    }

    public function generateAndPersistAccountStatementForProperty(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): AccountStatement {
        $account_statement = $this->generateAccountStatementForProperty(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $account_statement->save();

        return $account_statement;
    }
}

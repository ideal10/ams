<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use Carbon\CarbonInterface;

/**
 * Property Tax Document Generation Service
 */
class PropertyTaxDocumentGenerationService
{
    public function __construct(
        protected PropertyTaxCalculationService $calculation_service,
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

    public function generateInvoiceForProperty(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): Invoice {
        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $invoice = Invoice::create([
            'amount' => $calculation_result['amount'],
            'years' => $calculation_result['years'],
            'due_date' => now()->addDays(30), // TODO: Implement real due date calculation
        ]);

        $invoice->assessments()->attach($calculation_result['assessments']);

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
        $calculation_result = $this->calculateAssessments(
            property: $property,
            interest_enabled: $interest_enabled,
            incentive_discount_enabled: $incentive_discount_enabled,
            interest_discount_enabled: $interest_discount_enabled,
            to: $to,
            now: $now,
        );

        $years = array_map(
            fn (Assessment $assessment) => $assessment->fiscal_year,
            $calculation_result['assessments'],
        );

        return new AccountStatement([
            'years' => $years,
            'valid_before' => now()->addDays(30), // TODO: Implement real due date calculation
            'assessments' => $calculation_result['assessments'],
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

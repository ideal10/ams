<?php

namespace App\Organization\Services\Treasury;

use App\Organization\Models\Treasury\PropertyRecord;
use App\Organization\Models\Treasury\PropertyTaxAssessment;

class PropertyTaxAssessmentCalculator
{
    protected bool $initialized = false;
    protected bool $calculated = false;
    protected PropertyTaxAssessment $result;
    /** @var array<\App\Organization\Services\Treasury\PropertyTaxAssessmentDetailCalculator> */
    protected array $detail_calculators = [];

    public function __construct(
        protected PropertyTaxAssessmentCalculatorSettings $settings,
    ) {
        $this->result = new PropertyTaxAssessment;
    }

    public static function fromRecord(
        PropertyRecord $record
    ): self {
        $settings = new PropertyTaxAssessmentCalculatorSettings($record);
        return new self($settings);
    }

    public function getResult(): PropertyTaxAssessment
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Calculator result not calculated yet. Make sure to call calculate() before getResult().');
        }

        return $this->result;
    }

    /**
     * Get the detail calculators for the assessment.
     *
     * @return array<\App\Organization\Services\Treasury\PropertyTaxAssessmentDetailCalculator>
     */
    public function getDetailCalculators(): array
    {
        return $this->detail_calculators;
    }

    /**
     * Create the detail calculators for the applicable rate settings.
     *
     * @return array<\App\Organization\Services\Treasury\PropertyTaxAssessmentDetailCalculator>
     */
    protected function createDetailCalculators(): void
    {
        foreach ($this->settings->getRateSettings() as $rate_setting) {
            $detail_calculator = new PropertyTaxAssessmentDetailCalculator(
                $rate_setting,
                $this->result,
                $this->settings
            );

            $this->detail_calculators[] = $detail_calculator;
        }
    }

    /**
     * Initialize the assessment calculator by resolving settings and creating
     * detail calculators.
     */
    public function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->settings->resolveSettings();

        $this->result->record = $this->settings->getRecord();
        $this->result->record_id = $this->result->record->id;
        $this->result->fiscal_year = $this->result->record->fiscal_year;

        $this->result->statute = $this->settings->getStatute();
        $this->result->statute_id = $this->result->statute->id;

        if ($this->settings->isInterestEnabled()) {
            $this->result->days_of_delay = $this->settings
                ->getInterestCalculator()?->getDaysOfDelay();
        }

        $this->result->incentive_discount = $this->settings
            ->getIncentiveDiscount();
        $this->result->incentive_discount_id = $this->result->incentive_discount?->id;
        $this->result->interest_discount = $this->settings
            ->getInterestDiscount();
        $this->result->interest_discount_id = $this->result->interest_discount?->id;

        $this->createDetailCalculators();

        $this->initialized = true;
    }

    /**
     * Calculate the total property tax assessment amount based on the
     * initialized settings and detail calculators.
     *
     * @throws \RuntimeException if the calculator has not been initialized.
     * (call `initialize()` before calling this method)
     */
    public function calculate(): void
    {
        if (! $this->initialized) {
            throw new \RuntimeException('Calculator not initialized. Call initialize() before calculate().');
        }

        foreach ($this->detail_calculators as $detail_calculator) {
            $detail_calculator->calculate();
            $detail_result = $detail_calculator->getResult();
            $this->result->details[] = $detail_result;

            $this->result->total_value += $detail_result->value;

            if ($detail_result->incentive_discount !== null) {
                $this->result->total_incentive_discount += $detail_result->incentive_discount;
            }

            if ($detail_result->interest !== null) {
                $this->result->total_interest += $detail_result->interest;
            }

            if ($detail_result->interest_discount !== null) {
                $this->result->total_interest_discount += $detail_result->interest_discount;
            }

            $this->result->total += $detail_result->total;
        }

        $this->calculated = true;
    }

    public function save(): void
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Calculator result not calculated yet. Make sure to call calculate() before save().');
        }

        $this->result->save();

        foreach ($this->detail_calculators as $detail_calculator) {
            $detail_calculator->save($this->result);
        }
    }
}

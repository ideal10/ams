<?php

namespace App\Organization\Services\Treasury;

use App\Organization\Models\Treasury\PropertyRecord;
use App\Organization\Models\Treasury\PropertyTaxAssessment;

class PropertyTaxAssessmentCalculator
{
    protected bool $initialized = false;
    protected ?PropertyTaxAssessment $result = null;
    /** @var array<\App\Organization\Services\Treasury\PropertyTaxAssessmentDetailCalculator> */
    protected array $detail_calculators = [];
    /** @var \App\Organization\Models\Treasury\PropertyTaxAssessmentDetail */
    protected array $detail_results = [];

    public function __construct(
        protected PropertyTaxAssessmentCalculatorSettings $settings,
    ) {}

    public static function fromRecord(
        PropertyRecord $record
    ): self {
        $settings = new PropertyTaxAssessmentCalculatorSettings($record);
        return new self($settings);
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
    public function calculate(): PropertyTaxAssessment
    {
        if (! $this->initialized) {
            throw new \RuntimeException('Calculator not initialized. Call initialize() before calculate().');
        }

        $result_assessment = new PropertyTaxAssessment;

        foreach ($this->detail_calculators as $detail_calculator) {
            $this->detail_results[] = $detail_result = $detail_calculator->calculate();
            $result_assessment->total_value += $detail_result->value;
            $result_assessment->total_interest += $detail_result->interest;
            $result_assessment->total_incentive_discount += $detail_result->incentive_discount;
            $result_assessment->total_interest_discount += $detail_result->interest_discount;
            $result_assessment->total += $detail_result->total;
        }

        $result_assessment->fiscal_year = $this->settings
            ->getRecord()->fiscal_year;
        $result_assessment->days_of_delay = $this->settings
            ->getInterestCalculator()?->getDaysOfDelay();

        return $result_assessment;
    }
}

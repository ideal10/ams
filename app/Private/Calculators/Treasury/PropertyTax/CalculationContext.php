<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;

readonly class CalculationContext
{
    /**
     * @param  array<int, RateSetting>  $rateSettings
     */
    public function __construct(
        public PropertyRecord $record,
        public Statute $statute,
        public array $rateSettings,
        public bool $interestEnabled,
        public bool $incentiveDiscountEnabled,
        public bool $interestDiscountEnabled,
        public ?IncentiveDiscount $incentiveDiscount,
        public ?InterestDiscount $interestDiscount,
        public ?LateInterestCalculator $interestCalculator,
        public CarbonInterface $now,
        public ?CarbonInterface $to,
    ) {}

    public function daysOfDelay(): ?float
    {
        if (! $this->interestEnabled) {
            return null;
        }

        return $this->interestCalculator?->getDaysOfDelay();
    }
}

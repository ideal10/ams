<?php

namespace App\Organization\Services\Treasury;

use Illuminate\Support\Carbon;
use App\Organization\Models\Treasury\PropertyRecord;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxStatute;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxIncentiveDiscount;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxInterestDiscount;

/**
 * Property Tax Assessment Calculator Settings
 *
 * (Remember to call `resolveSettings()` before using this service.)
 * This service class encapsulates the settings related to property tax assessment
 * calculations for a specific property record. Contains logic to retrieve the
 * settings the calculators will later use, using the implied `fiscal_year` from
 * the `PropertyRecord`. It allows setting various aspects, including statutes,
 * rate settings, and discounts.
 */
class PropertyTaxAssessmentCalculatorSettings
{
    protected ?PropertyTaxStatute $statute = null;
    protected ?LateInterestCalculator $interest_calculator = null;
    /** @var array<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting> */
    protected array $rate_settings = [];
    protected ?PropertyTaxIncentiveDiscount $incentive_discount = null;
    protected ?PropertyTaxInterestDiscount $interest_discount = null;

    public function __construct(
        protected PropertyRecord $record,
        protected bool $interest_enabled = true,
        protected bool $incentive_discount_enabled = true,
        protected bool $interest_discount_enabled = true,
        protected ?Carbon $to = null,
        protected ?Carbon $now = null
    ) {}

    public function getRecord(): PropertyRecord
    {
        return $this->record;
    }

    public function isInterestEnabled(): bool
    {
        return $this->interest_enabled;
    }

    public function isIncentiveDiscountEnabled(): bool
    {
        return $this->incentive_discount_enabled;
    }

    public function isInterestDiscountEnabled(): bool
    {
        return $this->interest_discount_enabled;
    }

    public function getStatute(): ?PropertyTaxStatute
    {
        return $this->statute;
    }

    public function getInterestCalculator(): ?LateInterestCalculator
    {
        return $this->interest_calculator;
    }

    /**
     * @return array<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting>
     */
    public function getRateSettings(): array
    {
        return $this->rate_settings;
    }

    public function getIncentiveDiscount(): ?PropertyTaxIncentiveDiscount
    {
        return $this->incentive_discount;
    }

    public function getInterestDiscount(): ?PropertyTaxInterestDiscount
    {
        return $this->interest_discount;
    }

    public function setStatute(PropertyTaxStatute $statute): self
    {
        $this->statute = $statute;
        return $this;
    }

    public function setInterestCalculator(LateInterestCalculator $calculator): self
    {
        $this->interest_calculator = $calculator;
        return $this;
    }

    public function setIncentiveDiscount(PropertyTaxIncentiveDiscount $discount): self
    {
        $this->incentive_discount = $discount;
        return $this;
    }

    public function setInterestDiscount(PropertyTaxInterestDiscount $discount): self
    {
        $this->interest_discount = $discount;
        return $this;
    }

    public function resolveStatute(): void
    {
        //
    }

    protected function resolveInterestStartDate(): Carbon
    {
        return (new Carbon)->setYear((int) $this->record->fiscal_year)->startOfYear();
    }

    public function resolveInterestCalculator(): void
    {
        try {
            $this->interest_calculator = LateInterestCalculator::fromDates(
                $this->resolveInterestStartDate(),
                $this->to,
                $this->now
            );
        } catch (\Exception $e) {
            // Handle exception if needed
            // An exception here usually means a suitable interest rate could
            // not be found
            $this->interest_calculator = null;
        }
    }

    /**
     * Apply the given rate setting to the assessment if applicable using its
     * rate filter callable.
     */
    protected function applyRateSettingIfApplicable(PropertyTaxRateSetting $rate_setting): void
    {
        $rate_filter_callable = $rate_setting->rate_filter?->type?->callable();

        if ($rate_filter_callable === null ||
            $rate_filter_callable($this->record, $rate_setting->rate_filter->values)
        ) {
            $this->rate_settings[] = $rate_setting;
        }
    }

    public function resolveRateSettings(): void
    {
        $rate_settings = PropertyTaxRateSetting::query()
            ->inYearRange($this->record->fiscal_year)
            ->orderBy('created_at')
            ->get();

        foreach ($rate_settings as $rate_setting) {
            $this->applyRateSettingIfApplicable($rate_setting);
        }
    }

    public function resolveIncentiveDiscount(): void
    {
        $this->incentive_discount = PropertyTaxIncentiveDiscount::query()
            ->inYearRange($this->record->fiscal_year)
            ->inMonthRange($this->now->month)
            ->first();
    }

    public function resolveInterestDiscount(): void
    {
        $this->interest_discount = PropertyTaxInterestDiscount::query()
            ->inYearRange($this->record->fiscal_year)
            ->first();
    }

    public function resolveSettings(): bool
    {
        $this->resolveStatute();
        $this->resolveInterestCalculator();
        $this->resolveRateSettings();
        //$this->resolveIncentiveDiscount();
        //$this->resolveInterestDiscount();

        return true;
    }
}

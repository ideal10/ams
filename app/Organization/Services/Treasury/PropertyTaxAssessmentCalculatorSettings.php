<?php

namespace App\Organization\Services\Treasury;

use App\Exceptions\FlashableRuntimeException;
use Illuminate\Support\Carbon;
use App\Organization\Models\Treasury\PropertyRecord;
use App\Organization\Models\Treasury\Settings\PropertyTaxStatute;
use App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\Settings\PropertyTaxIncentiveDiscount;
use App\Organization\Models\Treasury\Settings\PropertyTaxInterestDiscount;
use Illuminate\Support\Facades\Log;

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
    /** @var array<\App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting> */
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
    ) { }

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
     * @return array<\App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting>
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
        $is_current_fiscal_year = $this->now !== null &&
            $this->now->year == $this->record->fiscal_year;

        // Incentive discount is only enabled for the current fiscal year
        $this->incentive_discount_enabled = $is_current_fiscal_year;

        $this->statute = PropertyTaxStatute::query()
            ->inYearRange($this->record->fiscal_year) // Ensure the statute applies to the fiscal year
            ->when($is_current_fiscal_year, fn ($q) =>
                $q->inMonthRange($this->now->month) // Ensure the statute is applicable for the current month
            )
            ->orderByDesc('created_at')
            ->first();

        if ($this->statute === null) {
            throw new FlashableRuntimeException('No applicable statute found for the specified fiscal year.', 'exceptions.org.treasury.no_applicable_statute');
        }

        // Set interest enabled using start year and month from the statute
        if ($this->statute->interest_start_year !== null) {
            $this->interest_enabled =
                $this->record->fiscal_year >= $this->statute->interest_start_year;

            if (
                $this->interest_enabled &&
                $this->statute->interest_start_month !== null &&
                $is_current_fiscal_year
            ) {
                $this->interest_enabled =
                    $this->now->month >= $this->statute->interest_start_month;
            }
        }
    }

    protected function resolveInterestStartDate(): Carbon
    {
        $date = (new Carbon)->setYear((int) $this->record->fiscal_year)->startOfYear();

        if ($this->statute === null) {
            Log::warning('BUG! Interest start date resolved without a statute set.');
            return $date;
        }

        if ($this->statute->interest_start_month) {
            $date
                ->setMonth((int) $this->statute->interest_start_month)
                ->endOfMonth();
        }

        return $date;
    }

    protected function resolveDueDate() //: Carbon
    {
        //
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
            // not be found, so we set the calculator to null and continue
            $this->interest_calculator = null;
        }
    }

    /**
     * Apply the given rate setting to the assessment if applicable using its
     * rate filters callables.
     */
    protected function applyRateSettingIfApplicable(PropertyTaxRateSetting $rate_setting): void
    {
        /** @var \App\Organization\Models\Treasury\Settings\PropertyTaxRateFilter $rate_filter */
        foreach($rate_setting->filters as $rate_filter) {
            $filter_callable = $rate_filter->type->callable();

            if (! $filter_callable($rate_filter->values, $this->record)) {
                return;
            }
        }

        if (
            collect($this->rate_settings)
            ->where('type', $rate_setting->type)
            ->count() > 0
        ) {
            throw new \RuntimeException('Rate setting already applied.');
        }

        $this->rate_settings[] = $rate_setting;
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
            ->inMonthRange(($this->now ?? now())->month)
            ->first();

        if ($this->incentive_discount !== null) {
            // We found an incentive discount, disable interest and interest discount
            $this->interest_enabled = false;
            $this->interest_discount_enabled = false;
        }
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
        $this->resolveRateSettings();
        if ($this->incentive_discount_enabled) {
            $this->resolveIncentiveDiscount();
        }
        if ($this->interest_enabled) {
            $this->resolveInterestCalculator();
        }
        if ($this->interest_discount_enabled) {
            $this->resolveInterestDiscount();
        }

        return true;
    }
}

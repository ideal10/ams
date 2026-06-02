<?php

namespace App\Private\Services\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Support\Carbon;

// TODO: Reimplement `getDueDate()`

/**
 * Property Tax Assessment Calculator Settings
 *
 * This service class encapsulates the settings related to property tax assessment
 * calculations for a specific property record. Contains logic to retrieve the
 * settings the calculators will later use, using the implied `fiscal_year` from
 * the `PropertyRecord`. It allows setting various aspects, including statutes,
 * rate settings, and discounts.
 */
class PropertyTaxAssessmentCalculatorSettings
{
    protected ?Statute $statute = null;
    protected ?LateInterestCalculator $interest_calculator = null;
    /** @var array<RateSetting> */
    protected array $rate_settings = [];
    protected ?IncentiveDiscount $incentive_discount = null;
    protected ?InterestDiscount $interest_discount = null;
    protected Carbon $now;

    public function __construct(
        protected PropertyRecord $record,
        protected bool $interest_enabled = true,
        protected bool $incentive_discount_enabled = true,
        protected bool $interest_discount_enabled = true,
        protected ?Carbon $to = null,
        ?Carbon $now = null,
    ) {
        $this->now = $now ?? now();
    }

    // --- Getters ---

    public function getRecord(): PropertyRecord { return $this->record; }
    public function isInterestEnabled(): bool { return $this->interest_enabled; }
    public function isIncentiveDiscountEnabled(): bool { return $this->incentive_discount_enabled; }
    public function isInterestDiscountEnabled(): bool { return $this->interest_discount_enabled; }
    public function getStatute(): ?Statute { return $this->statute; }
    public function getInterestCalculator(): ?LateInterestCalculator { return $this->interest_calculator; }
    public function getRateSettings(): array { return $this->rate_settings; }
    public function getIncentiveDiscount(): ?IncentiveDiscount { return $this->incentive_discount; }
    public function getInterestDiscount(): ?InterestDiscount { return $this->interest_discount; }

    // --- Setters ---

    public function setStatute(Statute $statute): static { $this->statute = $statute; return $this; }
    public function setInterestCalculator(LateInterestCalculator $calculator): static { $this->interest_calculator = $calculator; return $this; }
    public function setIncentiveDiscount(IncentiveDiscount $discount): static { $this->incentive_discount = $discount; return $this; }
    public function setInterestDiscount(InterestDiscount $discount): static { $this->interest_discount = $discount; return $this; }

    // --- Resolution ---

    public function resolve(): void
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
    }

    public function resolveStatute(): void
    {
        $this->incentive_discount_enabled = $this->isCurrentFiscalYear();

        $this->statute = Statute::query()
            ->inYearRange($this->record->fiscal_year)
            ->when($this->isCurrentFiscalYear(), fn ($q) =>
                $q->inMonthRange($this->now->month)
            )
            ->orderByDesc('created_at')
            ->first();

        if ($this->statute === null) {
            throw new PropertyTaxCalculationException(
                'No applicable statute found for the specified fiscal year.',
                'exceptions.org.treasury.no_applicable_statute'
            );
        }

        if ($this->statute->interest_start_year !== null) {
            $this->interest_enabled =
                $this->record->fiscal_year >= $this->statute->interest_start_year;

            if (
                $this->interest_enabled &&
                $this->statute->interest_start_month !== null &&
                $this->isCurrentFiscalYear()
            ) {
                $this->interest_enabled =
                    $this->now->month >= $this->statute->interest_start_month;
            }
        }
    }

    public function resolveRateSettings(): void
    {
        $rate_settings = RateSetting::query()
            ->inYearRange($this->record->fiscal_year)
            ->orderBy('created_at')
            ->get();

        foreach ($rate_settings as $rate_setting) {
            $this->applyRateSettingIfApplicable($rate_setting);
        }
    }

    public function resolveIncentiveDiscount(): void
    {
        $this->incentive_discount = IncentiveDiscount::query()
            ->inYearRange($this->record->fiscal_year)
            ->inMonthRange($this->now->month)
            ->first();

        if ($this->incentive_discount !== null) {
            $this->interest_enabled = false;
            $this->interest_discount_enabled = false;
        }
    }

    public function resolveInterestCalculator(): void
    {
        try {
            $this->interest_calculator = LateInterestCalculator::fromDates(
                $this->getInterestStartDate(),
                $this->to,
                $this->now,
            );
        } catch (\Exception) {
            $this->interest_calculator = null;
        }
    }

    public function resolveInterestDiscount(): void
    {
        $this->interest_discount = InterestDiscount::query()
            ->inYearRange($this->record->fiscal_year)
            ->first();
    }

    // --- Helpers ---

    protected function isCurrentFiscalYear(): bool
    {
        return $this->now->year == $this->record->fiscal_year;
    }

    protected function getInterestStartDate(): Carbon
    {
        if ($this->statute === null) {
            throw new \LogicException('getInterestStartDate() called before statute was resolved.');
        }

        $date = (new Carbon)->setYear((int) $this->record->fiscal_year)->startOfYear();

        if ($this->statute->interest_start_month) {
            $date->setMonth((int) $this->statute->interest_start_month)->endOfMonth();
        }

        return $date;
    }

    protected function applyRateSettingIfApplicable(RateSetting $rate_setting): void
    {
        foreach ($rate_setting->filters as $rate_filter) {
            $callable = $rate_filter->type->callable();
            if (! $callable($rate_filter->values, $this->record)) {
                return;
            }
        }

        if (collect($this->rate_settings)->contains('type', $rate_setting->type)) {
            throw new \RuntimeException("Rate setting of type '{$rate_setting->type}' already applied.");
        }

        $this->rate_settings[] = $rate_setting;
    }
}

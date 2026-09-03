<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Money\Money;

class LateInterestCalculator
{
    public function __construct(
        protected CarbonInterface $from,
        protected CarbonInterface $to,
        protected InterestRate $interest_rate,
    ) {}

    /**
     * Create a LateInterestCalculator instance from specific dates.
     *
     * @param  CarbonInterface  $from  The start date for the interest calculation.
     * @param  CarbonInterface|null  $to  The end date for the interest calculation,
     *                                    defaults to the result of calling `now()`.
     * @param  CarbonInterface|null  $now  The current date, used to determine the
     *                                     applicable interest rate, defaults to the result of calling `now()`.
     */
    public static function fromDates(CarbonInterface $from, ?CarbonInterface $to = null, ?CarbonInterface $now = null): self
    {
        $date = $now ?? now();

        $interest_rate = InterestRate::query()
            ->forDate($date)
            ->first();

        if ($interest_rate === null) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.no_applicable_interest_rate',
                ['year' => $date->year, 'month' => $date->month]
            );
        }

        return new self(
            $from,
            $to ?? now(),
            $interest_rate
        );
    }

    /**
     * Get the calculated daily interest rate.
     */
    public function getDailyRate(): float
    {
        return $this->calculateDailyRate();
    }

    /**
     * Get the calculated number of days of delay.
     */
    public function getDaysOfDelay(): float
    {
        return $this->calculateDaysOfDelay();
    }

    /**
     * Calculate the daily interest rate based on the monthly interest rate
     * and the year it applies to.
     */
    public function calculateDailyRate(): float
    {
        $is_leap_year = ! ($this->interest_rate->applies_in_year % 4) && (
            $this->interest_rate->applies_in_year % 100 ||
            ! ($this->interest_rate->applies_in_year % 400)
        );
        $days_in_year = $is_leap_year ? 366.0 : 365.0;

        return $this->interest_rate->late_rate / $days_in_year;
    }

    public function calculateDaysOfDelay(): float
    {
        $days_of_delay = floor($this->from->diffInDays($this->to, absolute: false));

        return max(0.0, $days_of_delay);
    }

    /**
     * Calculate the late interest for a given value, using the specified dates.
     *
     * @param  Money  $value  The amount to calculate interest for.
     * @return Money The calculated late interest.
     */
    public function calculate(Money $value): Money
    {
        $interest = $value
            ->multiply((string) $this->getDailyRate(), Money::ROUND_HALF_UP)
            ->multiply((string) $this->getDaysOfDelay(), Money::ROUND_HALF_UP)
            ->divide(100, Money::ROUND_HALF_UP);

        return MoneyFactory::ceilToMajorUnit($interest);
    }
}

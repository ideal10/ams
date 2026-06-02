<?php

namespace App\Private\Services\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\InterestRate;
use Illuminate\Support\Carbon;

class LateInterestCalculator
{
    protected ?float $daily_rate = null;
    protected ?float $days_of_delay = null;

    public function __construct(
        protected Carbon $from,
        protected Carbon $to,
        protected InterestRate $interest_rate,
    ) {}

    /**
     * Create a LateInterestCalculator instance from specific dates.
     *
     * @param Carbon $from The start date for the interest calculation.
     * @param Carbon|null $to The end date for the interest calculation,
     * defaults to the result of calling `now()`.
     * @param Carbon|null $now The current date, used to determine the
     * applicable interest rate, defaults to the result of calling `now()`.
     */
    public static function fromDates(Carbon $from, ?Carbon $to = null, ?Carbon $now = null): self
    {
        $interest_rate = InterestRate::query()
            ->forDate($now ?? now())
            ->first();

        if ($interest_rate === null) {
            throw new PropertyTaxCalculationException(
                'No applicable interest rate found for the given date.',
                'exceptions.org.treasury.no_applicable_interest_rate'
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
        if ($this->daily_rate === null) {
            $this->daily_rate = $this->calculateDailyRate();
        }

        return $this->daily_rate;
    }

    /**
     * Get the calculated number of days of delay.
     */
    public function getDaysOfDelay(): float
    {
        if ($this->days_of_delay === null) {
            $this->calculateDaysOfDelay();
        }

        return $this->days_of_delay;
    }

    /**
     * Calculate the daily interest rate based on the monthly interest rate
     * and the year it applies to.
     */
    public function calculateDailyRate(): float
    {
        $is_leap_year = !($this->interest_rate->applies_in_year % 4) && (
            $this->interest_rate->applies_in_year % 100 ||
            !($this->interest_rate->applies_in_year % 400)
        );
        $days_in_year = $is_leap_year ? 366.0 : 365.0;

        return $this->interest_rate->late_rate / $days_in_year;
    }

    public function calculateDaysOfDelay(): void
    {
        $this->days_of_delay = floor($this->from->diffInDays($this->to));
        $this->days_of_delay = $this->days_of_delay > 0.0 ? $this->days_of_delay : 0.0;
    }

    /**
     * Calculate the late interest for a given value, using the specified dates.
     *
     * @param float $value The amount to calculate interest for.
     * @return float The calculated late interest.
     */
    public function calculate(float $value): float
    {
        return currency_round(
            ($value * $this->getDailyRate() * $this->getDaysOfDelay()) / 100.0
        );
    }
}

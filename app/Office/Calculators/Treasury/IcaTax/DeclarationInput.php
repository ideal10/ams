<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Money\Money;

/**
 * Everything typed into a declaration, plus the dates the engine needs. It is
 * stored as is on the declaration (`toArray()`), so the return can be
 * recalculated, and explained, exactly as it was.
 */
final readonly class DeclarationInput
{
    /**
     * @param  array<int, Money>  $amounts  typed lines (`FormLine::inputs()`), by line number
     * @param  list<ActivityInput>  $activities
     * @param  array<int, Money>  $manualAmounts  lines 20 to 24 in manual mode, by line number
     * @param  array<int, array{amount: Money, reason: string}>  $overrides  staff amounts over the calculated ones (`FormLine::overridable()`)
     * @param  array<int, array{amount: Money, reason: string}>  $sanctionOverrides  by sanction rule id
     * @param  list<array{rule_id: int, amount: Money, reason: string}>  $extraSanctions  sanctions staff add (rules of kind `other`)
     * @param  string|null  $discountPercentage  typed discount percentage (Financiero's `id36p`); null uses the calendar
     * @param  string|null  $interestPercentage  typed interest percentage (`id37p`), for `InterestMode::PERCENTAGE`
     * @param  CarbonInterface|null  $paidOn  the date discount and interest are worked out to; the filing date when null
     * @param  Money|null  $previousAmountToPay  line 35 of the version a correction replaces
     * @param  list<WithholdingInput>  $withholdings  the rows of a withholding or self-withholding return
     * @param  array<int, Money>  $prefilled  what AMS found for lines 27, 28, 29 and 32 when the draft was saved, by line number
     */
    public function __construct(
        public CalculationMode $calculationMode,
        public TaxpayerProfile $profile,
        public CarbonInterface $filedOn,
        public array $amounts = [],
        public array $activities = [],
        public int $financialUnits = 0,
        public array $manualAmounts = [],
        public array $overrides = [],
        public array $sanctionOverrides = [],
        public array $extraSanctions = [],
        public ?string $discountPercentage = null,
        public ?string $interestPercentage = null,
        public ?CarbonInterface $paidOn = null,
        public ?CarbonInterface $dueOn = null,
        public ?Money $previousAmountToPay = null,
        public array $withholdings = [],
        public array $prefilled = [],
    ) {
        foreach (array_keys($amounts) as $line) {
            if (! in_array(FormLine::tryFrom($line), FormLine::inputs(), true)) {
                throw new InvalidArgumentException("Line {$line} is not typed on the ICA form.");
            }
        }

        foreach (array_keys($overrides) as $line) {
            if (! in_array(FormLine::tryFrom($line), FormLine::overridable(), true)) {
                throw new InvalidArgumentException("Line {$line} cannot be set by hand.");
            }
        }
    }

    public function amount(FormLine $line): Money
    {
        return $this->amounts[$line->value] ?? MoneyFactory::zero();
    }

    public function paymentDate(): CarbonInterface
    {
        return $this->paidOn ?? $this->filedOn;
    }

    /**
     * The same input with other dates (a slip worked out to its expiry, a
     * draft recalculated on the day it is filed).
     */
    public function withDates(CarbonInterface $filedOn, ?CarbonInterface $paidOn, ?CarbonInterface $dueOn, ?Money $previousAmountToPay = null): self
    {
        return new self(
            $this->calculationMode, $this->profile, $filedOn, $this->amounts, $this->activities, $this->financialUnits,
            $this->manualAmounts, $this->overrides, $this->sanctionOverrides, $this->extraSanctions,
            $this->discountPercentage, $this->interestPercentage, $paidOn, $dueOn, $previousAmountToPay ?? $this->previousAmountToPay,
            $this->withholdings, $this->prefilled,
        );
    }

    /**
     * The same input with the amounts AMS found for lines 27, 28, 29 and 32:
     * a line left blank takes the amount found; a typed one is kept, and
     * staff see it differs (`editedPrefills()`).
     *
     * @param  array<int, Money>  $prefilled  by line number
     */
    public function withPrefill(array $prefilled): self
    {
        $amounts = $this->amounts;

        foreach ($prefilled as $line => $amount) {
            if (! array_key_exists($line, $amounts) && ! $amount->isZero()) {
                $amounts[$line] = $amount;
            }
        }

        return new self(
            $this->calculationMode, $this->profile, $this->filedOn, $amounts, $this->activities, $this->financialUnits,
            $this->manualAmounts, $this->overrides, $this->sanctionOverrides, $this->extraSanctions,
            $this->discountPercentage, $this->interestPercentage, $this->paidOn, $this->dueOn, $this->previousAmountToPay,
            $this->withholdings, $prefilled,
        );
    }

    /**
     * The prefilled lines whose declared amount differs from what AMS found.
     *
     * @return array<int, array{found: Money, declared: Money}>
     */
    public function editedPrefills(): array
    {
        $edited = [];

        foreach ($this->prefilled as $line => $found) {
            $declared = $this->amounts[$line] ?? MoneyFactory::zero();

            if (! $declared->equals($found)) {
                $edited[$line] = ['found' => $found, 'declared' => $declared];
            }
        }

        return $edited;
    }

    /**
     * What the rows of a withholding return add up to.
     */
    public function totalWithheld(): Money
    {
        return array_reduce($this->withholdings, fn (Money $carry, WithholdingInput $row): Money => $carry->add($row->withheld()), MoneyFactory::zero());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $money = fn (array $amounts): array => array_map(fn (Money $amount): string => MoneyFactory::toDecimalString($amount), $amounts);
        $overrides = fn (array $overrides): array => array_map(fn (array $override): array => [
            'amount' => MoneyFactory::toDecimalString($override['amount']),
            'reason' => $override['reason'],
        ], $overrides);

        return [
            'calculation_mode' => $this->calculationMode->value,
            'profile' => $this->profile->toArray(),
            'filed_on' => $this->filedOn->toDateString(),
            'amounts' => $money($this->amounts),
            'activities' => array_map(fn (ActivityInput $activity): array => $activity->toArray(), $this->activities),
            'financial_units' => $this->financialUnits,
            'manual_amounts' => $money($this->manualAmounts),
            'overrides' => $overrides($this->overrides),
            'sanction_overrides' => $overrides($this->sanctionOverrides),
            'extra_sanctions' => array_map(fn (array $sanction): array => [
                'rule_id' => $sanction['rule_id'],
                'amount' => MoneyFactory::toDecimalString($sanction['amount']),
                'reason' => $sanction['reason'],
            ], $this->extraSanctions),
            'discount_percentage' => $this->discountPercentage,
            'interest_percentage' => $this->interestPercentage,
            'paid_on' => $this->paidOn?->toDateString(),
            'due_on' => $this->dueOn?->toDateString(),
            'previous_amount_to_pay' => $this->previousAmountToPay === null ? null : MoneyFactory::toDecimalString($this->previousAmountToPay),
            'withholdings' => array_map(fn (WithholdingInput $row): array => $row->toArray(), $this->withholdings),
            'prefilled' => $money($this->prefilled),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  from `toArray()`
     */
    public static function fromArray(array $data): self
    {
        $money = fn (array $amounts): array => array_map(fn (mixed $amount): Money => MoneyFactory::fromDecimalString((string) $amount), $amounts);
        $overrides = fn (array $overrides): array => array_map(fn (array $override): array => [
            'amount' => MoneyFactory::fromDecimalString((string) $override['amount']),
            'reason' => (string) $override['reason'],
        ], $overrides);
        $date = fn (?string $date): ?CarbonInterface => $date === null ? null : CarbonImmutable::parse($date);

        return new self(
            CalculationMode::from($data['calculation_mode']),
            TaxpayerProfile::fromArray($data['profile']),
            CarbonImmutable::parse($data['filed_on']),
            $money($data['amounts'] ?? []),
            array_map(fn (array $activity): ActivityInput => ActivityInput::fromArray($activity), $data['activities'] ?? []),
            (int) ($data['financial_units'] ?? 0),
            $money($data['manual_amounts'] ?? []),
            $overrides($data['overrides'] ?? []),
            $overrides($data['sanction_overrides'] ?? []),
            array_map(fn (array $sanction): array => [
                'rule_id' => (int) $sanction['rule_id'],
                'amount' => MoneyFactory::fromDecimalString((string) $sanction['amount']),
                'reason' => (string) $sanction['reason'],
            ], $data['extra_sanctions'] ?? []),
            $data['discount_percentage'] ?? null,
            $data['interest_percentage'] ?? null,
            $date($data['paid_on'] ?? null),
            $date($data['due_on'] ?? null),
            isset($data['previous_amount_to_pay']) ? MoneyFactory::fromDecimalString((string) $data['previous_amount_to_pay']) : null,
            array_map(fn (array $row): WithholdingInput => WithholdingInput::fromArray($row), $data['withholdings'] ?? []),
            $money($data['prefilled'] ?? []),
        );
    }
}

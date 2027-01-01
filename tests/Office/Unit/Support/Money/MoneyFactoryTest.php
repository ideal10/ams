<?php

namespace Tests\Office\Unit\Support\Money;

use App\Office\Support\Money\MoneyFactory;
use Money\Money;
use Tests\TestCase;

class MoneyFactoryTest extends TestCase
{
    public function test_from_decimal_string_round_trips_through_to_decimal_string(): void
    {
        $money = MoneyFactory::fromDecimalString('1234.56');

        $this->assertSame('1234.56', MoneyFactory::toDecimalString($money));
    }

    public function test_to_pesos_label_is_what_a_person_reads(): void
    {
        $label = fn (string $amount): string => MoneyFactory::toPesosLabel(MoneyFactory::fromDecimalString($amount));

        $this->assertSame(['$ 17.538.998', '$ 0', '$ -1.000'], array_map($label, ['17538998.00', '0', '-1000']));
    }

    public function test_from_decimal_string_defaults_missing_fraction_to_zero_cents(): void
    {
        $money = MoneyFactory::fromDecimalString('1234');

        $this->assertSame('1234.00', MoneyFactory::toDecimalString($money));
    }

    public function test_from_decimal_string_handles_negative_amounts(): void
    {
        $money = MoneyFactory::fromDecimalString('-50.25');

        $this->assertSame('-50.25', MoneyFactory::toDecimalString($money));
        $this->assertTrue($money->isNegative());
    }

    public function test_zero_returns_a_zero_money_instance(): void
    {
        $zero = MoneyFactory::zero();

        $this->assertTrue($zero->isZero());
        $this->assertSame('COP', $zero->getCurrency()->getCode());
    }

    public function test_currency_defaults_to_configured_treasury_currency(): void
    {
        $this->assertSame(config('treasury.currency'), MoneyFactory::currency()->getCode());
    }

    public function test_ceil_to_major_unit_rounds_up_fractional_amounts(): void
    {
        $money = MoneyFactory::fromDecimalString('1234.01');

        $rounded = MoneyFactory::ceilToMajorUnit($money);

        $this->assertSame('1235.00', MoneyFactory::toDecimalString($rounded));
    }

    public function test_ceil_to_major_unit_leaves_whole_amounts_unchanged(): void
    {
        $money = MoneyFactory::fromDecimalString('1234.00');

        $rounded = MoneyFactory::ceilToMajorUnit($money);

        $this->assertTrue($rounded->equals(new Money(123400, MoneyFactory::currency())));
    }

    public function test_to_whole_unit_decimal_string_rounds_up_not_to_nearest(): void
    {
        // 1234.01 rounds up (ceiling) to 1235, not to nearest (which would stay 1234).
        $money = MoneyFactory::fromDecimalString('1234.01');

        $this->assertSame('1235', MoneyFactory::toWholeUnitDecimalString($money));
    }

    public function test_to_whole_unit_decimal_string_leaves_whole_amounts_unchanged(): void
    {
        $money = MoneyFactory::fromDecimalString('1234.00');

        $this->assertSame('1234', MoneyFactory::toWholeUnitDecimalString($money));
    }

    public function test_to_whole_unit_decimal_string_rounds_up_on_the_half_boundary(): void
    {
        // Distinguishes ceiling from half-up: both round .50 up, so this alone
        // wouldn't prove ceiling — paired with the .01 case above, it does.
        $money = MoneyFactory::fromDecimalString('1234.50');

        $this->assertSame('1235', MoneyFactory::toWholeUnitDecimalString($money));
    }

    public function test_to_whole_unit_cents_string_multiplies_whole_unit_by_a_hundred(): void
    {
        $money = MoneyFactory::fromDecimalString('1234.01');

        $this->assertSame('123500', MoneyFactory::toWholeUnitCentsString($money));
    }

    public function test_to_whole_unit_cents_string_handles_negative_amounts(): void
    {
        // Ceiling rounds toward positive infinity, so a negative amount's
        // fractional part is dropped rather than rounded further negative.
        $money = MoneyFactory::fromDecimalString('-1234.01');

        $this->assertSame('-123400', MoneyFactory::toWholeUnitCentsString($money));
    }
}

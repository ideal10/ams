<?php

namespace Tests\Private\Unit\Support\Money;

use App\Private\Support\Money\FixedSubunitCurrencies;
use Money\Currency;
use Money\Exception\UnknownCurrencyException;
use Tests\TestCase;

class FixedSubunitCurrenciesTest extends TestCase
{
    public function test_contains_returns_true_for_configured_currency(): void
    {
        $currencies = new FixedSubunitCurrencies;

        $this->assertTrue($currencies->contains(new Currency('COP')));
    }

    public function test_contains_returns_false_for_unconfigured_currency(): void
    {
        $currencies = new FixedSubunitCurrencies;

        $this->assertFalse($currencies->contains(new Currency('XYZ')));
    }

    public function test_subunit_for_returns_configured_subunit_count(): void
    {
        $currencies = new FixedSubunitCurrencies;

        $this->assertSame(2, $currencies->subunitFor(new Currency('COP')));
    }

    public function test_subunit_for_throws_for_unconfigured_currency(): void
    {
        $currencies = new FixedSubunitCurrencies;

        $this->expectException(UnknownCurrencyException::class);

        $currencies->subunitFor(new Currency('XYZ'));
    }

    public function test_iterates_over_configured_currencies(): void
    {
        $currencies = new FixedSubunitCurrencies;

        $codes = array_map(fn (Currency $currency) => $currency->getCode(), iterator_to_array($currencies));

        $this->assertSame(['COP'], $codes);
    }
}

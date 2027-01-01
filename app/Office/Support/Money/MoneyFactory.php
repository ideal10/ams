<?php

namespace App\Office\Support\Money;

use Money\Currency;
use Money\Formatter\DecimalMoneyFormatter;
use Money\Money;
use Money\Parser\DecimalMoneyParser;

/**
 * Central chokepoint for constructing and formatting `Money\Money` values
 * consistently across the app, using `FixedSubunitCurrencies` rather than
 * ISO 4217 subunit definitions.
 */
class MoneyFactory
{
    private static ?FixedSubunitCurrencies $currencies = null;

    public static function currency(?string $code = null): Currency
    {
        return new Currency($code ?? config('treasury.currency', 'COP'));
    }

    public static function fromDecimalString(string $amount, ?string $currencyCode = null): Money
    {
        return (new DecimalMoneyParser(self::currencies()))->parse($amount, self::currency($currencyCode));
    }

    public static function toDecimalString(Money $money): string
    {
        return (new DecimalMoneyFormatter(self::currencies()))->format($money);
    }

    /** As a person reads it on a screen, in whole pesos: "$ 1.250.000". */
    public static function toPesosLabel(Money $money): string
    {
        return '$ '.number_format((float) self::toDecimalString($money), 0, ',', '.');
    }

    public static function zero(?string $currencyCode = null): Money
    {
        return new Money(0, self::currency($currencyCode));
    }

    /**
     * Round a Money value up to the nearest whole currency unit, discarding
     * any fractional subunit amount (e.g. cents). Used to preserve the
     * historical `ceil()`-based late-interest rounding behavior.
     */
    public static function ceilToMajorUnit(Money $money): Money
    {
        $subunit = self::currencies()->subunitFor($money->getCurrency());

        return $money->roundToUnit($subunit, Money::ROUND_UP);
    }

    /**
     * Format a Money value as a whole-unit integer string (no decimal
     * point), rounding up via `ceilToMajorUnit()`. Used for external
     * human-facing/gateway display where v0.1 convention shows no cents
     * (e.g. PDF documents, Excel exports, eCollect's `TransValue`).
     */
    public static function toWholeUnitDecimalString(Money $money): string
    {
        return explode('.', self::toDecimalString(self::ceilToMajorUnit($money)), 2)[0];
    }

    /**
     * Format a Money value as a whole-unit "cents" integer string (the
     * whole-unit amount ×100), matching Wompi's `amount_in_cents`
     * convention. Deliberately independent of `FixedSubunitCurrencies`'
     * configured subunit count, even though they numerically coincide today.
     */
    public static function toWholeUnitCentsString(Money $money): string
    {
        return self::toWholeUnitDecimalString($money).'00';
    }

    /**
     * Whether a gateway-reported amount (whole currency units, e.g. eCollect's
     * `TransValue`) equals the expected amount rounded up to a whole unit, the
     * same rounding the amount was sent to the gateway with.
     */
    public static function equalsWholeUnits(Money $expected, string $reported): bool
    {
        return self::ceilToMajorUnit($expected)->equals(self::fromDecimalString($reported, $expected->getCurrency()->getCode()));
    }

    private static function currencies(): FixedSubunitCurrencies
    {
        return self::$currencies ??= new FixedSubunitCurrencies;
    }
}

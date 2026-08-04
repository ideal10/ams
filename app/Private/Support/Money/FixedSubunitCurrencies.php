<?php

namespace App\Private\Support\Money;

use ArrayIterator;
use Money\Currencies;
use Money\Currency;
use Money\Exception\UnknownCurrencyException;
use Traversable;

/**
 * A `Money\Currencies` implementation whose subunit precision is driven by
 * `config('treasury.currency_subunits')` rather than ISO 4217. This lets the
 * app treat currencies like COP (0-decimal per the ISO standard) as
 * 2-decimal, matching the existing `decimal(x, 2)` database columns.
 */
class FixedSubunitCurrencies implements Currencies
{
    /**
     * @var array<string, int>
     */
    private array $subunits;

    public function __construct()
    {
        $this->subunits = config('treasury.currency_subunits', []);
    }

    public function contains(Currency $currency): bool
    {
        return array_key_exists($currency->getCode(), $this->subunits);
    }

    public function subunitFor(Currency $currency): int
    {
        if (! $this->contains($currency)) {
            throw new UnknownCurrencyException("Currency {$currency->getCode()} is not configured in treasury.currency_subunits.");
        }

        return $this->subunits[$currency->getCode()];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator(array_map(
            fn (string $code): Currency => new Currency($code),
            array_keys($this->subunits)
        ));
    }
}

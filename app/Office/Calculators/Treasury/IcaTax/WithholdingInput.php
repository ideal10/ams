<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * One row of a withholding return: who was withheld from (on a
 * self-withholding return, the taxpayer's own operation), the base and rate
 * per mil when known, and the amount withheld. With a base and a rate and no
 * amount, the amount is the base times the rate, up to the whole peso.
 */
final readonly class WithholdingInput
{
    public function __construct(
        public string $identification,
        public string $name,
        public ?Money $amount = null,
        public ?Money $base = null,
        public ?string $ratePerMil = null,
    ) {}

    /**
     * The amount withheld, worked out from the base and rate when not typed.
     */
    public function withheld(): Money
    {
        if ($this->amount !== null) {
            return $this->amount;
        }

        if ($this->base === null || $this->ratePerMil === null) {
            return MoneyFactory::zero();
        }

        return LegacyRounding::toWholePeso(LegacyRounding::ratio($this->base, $this->ratePerMil, 1000));
    }

    /**
     * @return array{identification: string, name: string, amount: string|null, base: string|null, rate_per_mil: string|null}
     */
    public function toArray(): array
    {
        return [
            'identification' => $this->identification,
            'name' => $this->name,
            'amount' => $this->amount === null ? null : MoneyFactory::toDecimalString($this->amount),
            'base' => $this->base === null ? null : MoneyFactory::toDecimalString($this->base),
            'rate_per_mil' => $this->ratePerMil,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $money = fn (mixed $value): ?Money => $value === null || $value === '' ? null : MoneyFactory::fromDecimalString((string) $value);

        return new self(
            (string) $data['identification'],
            (string) ($data['name'] ?? ''),
            $money($data['amount'] ?? null),
            $money($data['base'] ?? null),
            isset($data['rate_per_mil']) && $data['rate_per_mil'] !== '' ? (string) $data['rate_per_mil'] : null,
        );
    }
}

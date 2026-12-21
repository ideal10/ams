<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * One declared activity: its CIIU code, the rate per mil in force for the
 * year, and the income declared for it.
 */
final readonly class ActivityInput
{
    public function __construct(
        public string $code,
        public string $name,
        public string $ratePerMil,
        public Money $income,
        public ?int $economicActivityId = null,
        public ?string $establishmentId = null,
    ) {}

    /**
     * @return array{code: string, name: string, rate_per_mil: string, income: string, economic_activity_id: int|null, establishment_id: string|null}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'rate_per_mil' => $this->ratePerMil,
            'income' => MoneyFactory::toDecimalString($this->income),
            'economic_activity_id' => $this->economicActivityId,
            'establishment_id' => $this->establishmentId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['code'],
            (string) ($data['name'] ?? $data['code']),
            (string) $data['rate_per_mil'],
            MoneyFactory::fromDecimalString((string) $data['income']),
            isset($data['economic_activity_id']) ? (int) $data['economic_activity_id'] : null,
            $data['establishment_id'] ?? null,
        );
    }
}

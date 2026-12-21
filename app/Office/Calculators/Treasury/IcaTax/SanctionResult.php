<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use Money\Money;

final readonly class SanctionResult
{
    /**
     * @param  array<string, mixed>  $explanation
     */
    public function __construct(
        public ?int $ruleId,
        public SanctionKind $kind,
        public ?string $financieroCode,
        public Money $calculated,
        public Money $amount,
        public array $explanation = [],
        public ?string $overrideReason = null,
    ) {}
}

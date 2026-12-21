<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use Money\Money;

/**
 * One line of the form as calculated, and as declared.
 */
final readonly class LineResult
{
    /**
     * @param  array<string, mixed>  $explanation  the inputs and rule the amount came from
     */
    public function __construct(
        public FormLine $line,
        public Money $calculated,
        public Money $amount,
        public array $explanation = [],
        public ?string $overrideReason = null,
        public ?int $conceptId = null,
    ) {}

    public function isOverride(): bool
    {
        return $this->overrideReason !== null;
    }
}

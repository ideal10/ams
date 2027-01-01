<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;

/**
 * A difference as a comparison finds it, before it is written.
 */
final readonly class FoundDifference
{
    /**
     * @param  string  $documentType  by its name in the contract
     * @param  array<string, mixed>|null  $ams  null when AMS has no such document
     * @param  array<string, mixed>|null  $financiero  null when Financiero has nothing
     * @param  bool  $repairsItself  whether AMS may repair it without asking anybody
     */
    public function __construct(
        public FinancieroDifferenceKind $kind,
        public string $documentType,
        public string $documentNumber,
        public ?array $ams,
        public ?array $financiero,
        public bool $repairsItself = false,
    ) {}
}

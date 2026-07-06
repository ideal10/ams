<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

final readonly class IgacR2Data
{
    public function __construct(
        public string $cadastral_code,
        public int $owner_total,
        public int $stratum,
    ) {}
}

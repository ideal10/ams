<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use Carbon\CarbonInterface;

final readonly class IgacResData
{
    public function __construct(
        public string $resolution_number,
        public string $filing_number,
        public string $procedure_type,
        public string $mutation_class,
        public string $cadastral_code,
        public string $property_type_code,
        public bool $cancels,
        public bool $inscribes,
        public int $record_type,
        public int $owner_order,
        public int $owner_total,
        public CarbonInterface $date,
        public ?IgacR1Data $payload,
    ) {}
}

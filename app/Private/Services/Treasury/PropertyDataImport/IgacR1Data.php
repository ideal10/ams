<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use Carbon\CarbonInterface;

final readonly class IgacR1Data
{
    public function __construct(
        public string $cadastral_code,
        public string $property_type_code,
        public int $owner_order,
        public int $owner_total,
        public string $owner_name,
        public string $document_type,
        public string $document,
        public string $address,
        public string $economic_destination_code,
        public float $hectares,
        public float $square_meters,
        public float $built_area,
        public float $appraisal_value,
        public CarbonInterface $date,
    ) {}
}

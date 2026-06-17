<?php

namespace App\Shared\Contracts;

use App\Shared\Enums\PiiMaskType;

interface HasPiiFields
{
    /**
     * Return a map of field names to their PII masking strategy.
     *
     * @return array<string, PiiMaskType>
     */
    public function piiFields(): array;
}

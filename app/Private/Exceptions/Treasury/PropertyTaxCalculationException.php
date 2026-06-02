<?php

namespace App\Private\Exceptions\Treasury;

use RuntimeException;

class PropertyTaxCalculationException extends RuntimeException
{
    public function __construct(
        string $message,
        protected ?string $translationKey = null,
    ) {
        parent::__construct($message);
    }

    public function translationKey(): ?string
    {
        return $this->translationKey;
    }
}

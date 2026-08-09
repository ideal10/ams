<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class TranslatableException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        protected string $translationKey,
        protected array $params = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(__($translationKey, $params), previous: $previous);
    }

    public function translationKey(): string
    {
        return $this->translationKey;
    }

    /**
     * @return array<string, mixed>
     */
    public function params(): array
    {
        return $this->params;
    }
}

<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;

/**
 * One error or warning found by PropertyMutationValidator.
 */
final readonly class PropertyMutationIssueData
{
    public const TRANSLATION_PREFIX = 'exceptions.private.treasury.property_mutation.issues.';

    /**
     * @param  array<string, string|int>  $params
     */
    public function __construct(
        public PropertyMutationIssueSeverity $severity,
        public string $code,
        public ?string $lineId = null,
        public array $params = [],
    ) {}

    public static function error(string $code, ?string $lineId = null, array $params = []): self
    {
        return new self(PropertyMutationIssueSeverity::ERROR, $code, $lineId, $params);
    }

    public static function warning(string $code, ?string $lineId = null, array $params = []): self
    {
        return new self(PropertyMutationIssueSeverity::WARNING, $code, $lineId, $params);
    }

    public function message(): string
    {
        return __(self::TRANSLATION_PREFIX.$this->code, $this->params);
    }

    /**
     * Identifies the issue regardless of when it was found, so apply can tell
     * whether the warnings the user acknowledged are still the current ones.
     */
    public function key(): string
    {
        return implode('|', [$this->severity->value, $this->lineId ?? '-', $this->code, $this->message()]);
    }
}

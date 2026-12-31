<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * AMS does not do what Financiero asks; nothing of the request is kept but the
 * refusal.
 */
class InboundRefusal extends RuntimeException implements ShouldntReport
{
    public function __construct(public readonly InboundAnswer $answer)
    {
        parent::__construct($answer->body['message']);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function because(string $code, ?string $message = null, array $extra = []): self
    {
        return new self(InboundAnswer::refused($code, $message, $extra));
    }
}

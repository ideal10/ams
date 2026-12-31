<?php

namespace App\Office\Services\Financiero\Bridge;

use RuntimeException;

/**
 * A message that was refused, by Financiero or by AMS before sending it. Its
 * text is the answer's, which staff may read.
 */
class BridgeException extends RuntimeException
{
    public function __construct(public readonly BridgeAnswer $answer)
    {
        parent::__construct($answer->message);
    }

    public static function refused(string $code, string $message): self
    {
        return new self(BridgeAnswer::refused($code, $message));
    }
}

<?php

namespace App\Office\Services\Financiero\Bridge;

use Illuminate\Support\Str;

/**
 * One message AMS sends to Financiero. Its public properties are its body,
 * in order and in snake case, so a new field is a new property.
 */
abstract readonly class BridgeMessage
{
    /** Its name in the contract, and its example file's. */
    public const string TYPE = '';

    /** Path under Financiero's `/api`. */
    public const string ENDPOINT = '';

    /** @var list<string> The outcomes that mean it is done. */
    public const array OUTCOMES = [];

    /** What Financiero must report in its health for it to be sent at all. */
    public const ?string CAPABILITY = null;

    /** Whether Financiero can say what it would book without booking it (`FinancieroDryRun`). */
    public const bool CAN_BE_SIMULATED = false;

    /**
     * The capability a message of a booking cycle needs.
     *
     * @param  bool  $mayBeBooked  whether an earlier try of it may have got through
     */
    public static function capability(int $bookingCycle, bool $mayBeBooked = false): ?string
    {
        return static::CAPABILITY;
    }

    /**
     * @return array<string, mixed>
     */
    public function body(): array
    {
        $body = [];

        foreach (get_object_vars($this) as $property => $value) {
            $body[Str::snake($property)] = $value;
        }

        // Financiero decides whether it needs to know who; AMS only leaves it out when nobody is on record.
        if (array_key_exists('user_document', $body) && blank($body['user_document'])) {
            unset($body['user_document']);
        }

        return $body;
    }
}

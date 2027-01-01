<?php

namespace App\Office\Services\Financiero;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\BridgeException;
use Generator;

/**
 * Reads, by pages, what Financiero holds of the bridge (`api/bridge-records`):
 * the copies of the invoices, what it booked and its cash receipts.
 */
class BridgeRecords
{
    public const string CAPABILITY = 'bridge_records';

    public const int PAGE = 500;

    public function __construct(private FinancieroApiClient $client) {}

    /**
     * @param  'invoices'|'bookings'|'receipts'  $kind
     * @return Generator<int, array{items: list<array<string, mixed>>, after: int, upTo: int|null}> each page holds every record whose number is above `after` and not above `upTo`; the last has no end
     *
     * @throws BridgeException when this Financiero cannot list them
     */
    public function pages(string $kind): Generator
    {
        if (! FinancieroBridgeState::current()->supports(self::CAPABILITY)) {
            throw BridgeException::refused('config.endpoint_missing', 'Financiero todavía no lo permite.');
        }

        $after = 0;

        do {
            $answer = $this->client->get('/bridge-records', ['kind' => $kind, 'after' => $after, 'limit' => self::PAGE]);

            if (! is_array($answer['items'] ?? null) || ! is_int($answer['next_after'] ?? null)) {
                throw BridgeException::refused('temporary.unreadable', 'Financiero respondió algo que no es la lista de sus registros.');
            }

            $isLast = count($answer['items']) < self::PAGE;

            yield ['items' => $answer['items'], 'after' => $after, 'upTo' => $isLast ? null : $answer['next_after']];

            $after = $answer['next_after'];
        } while (! $isLast);
    }
}

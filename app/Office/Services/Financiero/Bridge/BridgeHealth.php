<?php

namespace App\Office\Services\Financiero\Bridge;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\FinancieroApiClient;
use Throwable;

/**
 * Asks the entity's Financiero what it is: the contract it speaks and what it
 * can take. The answer is kept in `FinancieroBridgeState`, so nobody has to
 * say by hand which release each entity runs.
 */
class BridgeHealth
{
    /** Parts of the answer kept to show and to diagnose. */
    private const array KEPT = ['database', 'accounts', 'period', 'outbox'];

    public function __construct(private FinancieroApiClient $client) {}

    /**
     * The state, asking first when Financiero has never said what it is.
     */
    public function ensureKnown(): FinancieroBridgeState
    {
        $state = FinancieroBridgeState::current();
        $justAsked = $state->checked_at?->gt(now()->subMinute()) ?? false;

        return $state->contract === null && ! $justAsked ? $this->refresh() : $state;
    }

    /**
     * An answer that is not a health keeps what was known and records why.
     */
    public function refresh(): FinancieroBridgeState
    {
        $state = FinancieroBridgeState::current();

        try {
            $health = $this->client->get('/health');
            $contract = $health['contract'] ?? null;
            $known = match (true) {
                is_int($contract) && $contract >= Contract::VERSION => [
                    'contract' => $contract,
                    'capabilities' => array_values((array) ($health['capabilities'] ?? [])),
                    'health' => array_intersect_key($health, array_flip(self::KEPT)),
                ],
                $contract === null && ($health['status'] ?? null) === 'ok' => ['contract' => 0, 'capabilities' => [], 'health' => null],
                default => throw BridgeException::refused('temporary.unreadable', 'Financiero respondió algo que no es su estado.'),
            };

            $state->update([...$known, 'checked_at' => now(), 'check_error' => null]);
        } catch (Throwable $e) {
            $state->update(['checked_at' => now(), 'check_error' => $e->getMessage()]);
        }

        return $state;
    }
}

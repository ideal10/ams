<?php

namespace App\Office\Services\Financiero\Bridge;

use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use Closure;

/**
 * An invoice's copy on a Financiero from before the contract, which takes it
 * in two calls: its content, and then its state.
 */
final class OldInvoiceSync
{
    private const string CONTENT_ENDPOINT = '/property-tax-liquidations';

    private const string STATE_ENDPOINT = '/property-tax-liquidation-state';

    /**
     * A paid or annulled invoice whose content is refused still gets its
     * state, or the cash desk would go on collecting it; staff see the refusal.
     *
     * @param  Closure(string, array<string, mixed>): BridgeAnswer  $call  sends a body to an endpoint
     * @param  array<string, mixed>  $body  the body of an `InvoiceSync` or an `InvoiceSyncDeleted`
     */
    public static function send(Closure $call, array $body): BridgeAnswer
    {
        $state = fn (): BridgeAnswer => $call(self::STATE_ENDPOINT, ['consecutive' => $body['consecutive'], 'state' => $body['state']]);

        if ($body['deleted'] ?? false) {
            $answer = $state();

            // It never had the copy of an invoice that is gone from AMS too: nothing is left to annul.
            return $answer->code === 'data.document_missing' ? $answer->asDone('synced') : $answer;
        }

        $content = $call(self::CONTENT_ENDPOINT, $body);

        // Whatever does not fit an old Financiero came from a newer one, which takes both in one call, or from none.
        if ($content->contractInDoubt || $content->isTemporary() || $content->isConfig()) {
            return $content;
        }

        if ($content->isDone()) {
            return $state();
        }

        if ($body['state'] === FinancieroPropertyTaxLiquidation::STATE_OPEN) {
            return $content;
        }

        $answer = $state();

        // Not until the state is known to have arrived does the message end with the refusal.
        return $answer->isDone() || $answer->isData() ? $content : $answer;
    }
}

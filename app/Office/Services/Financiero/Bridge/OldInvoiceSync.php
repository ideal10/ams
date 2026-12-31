<?php

namespace App\Office\Services\Financiero\Bridge;

use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use Closure;

/**
 * An invoice's copy on a Financiero that does not take its state with its
 * content yet: it goes in two calls, the content and then the state. That is
 * any one from before the contract, and one that speaks it but does not report
 * `CAPABILITY`: that one writes every copy as open and answers `synced`.
 */
final class OldInvoiceSync
{
    /** What a Financiero that takes both in one call reports. */
    public const string CAPABILITY = 'invoice_state';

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

        if ($content->isDone()) {
            // Only one that takes both in one call counts revisions: it was updated since its health was last asked for.
            return isset($content->body['revision']) ? $content : $state();
        }

        if ($content->contractInDoubt || $content->isTemporary() || $content->isConfig()) {
            return $content;
        }

        if ($body['state'] === FinancieroPropertyTaxLiquidation::STATE_OPEN) {
            return $content;
        }

        $answer = $state();

        // Not until the state is known to have arrived does the message end with the refusal.
        return $answer->isDone() || $answer->isData() ? $content : $answer;
    }
}

<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroApiClient;

/**
 * Asks Financiero what it would book for a posting. Nothing changes, there or
 * here, so the posting may be one that does not exist yet.
 */
class FinancieroDryRun
{
    public function __construct(private FinancieroPostingHandlers $handlers, private FinancieroApiClient $client) {}

    /**
     * @return BridgeAnswer|null null when there is nothing left to book
     *
     * @throws BridgeException when it cannot be asked
     */
    public function of(FinancieroPosting $posting, ?OfficeUser $user = null): ?BridgeAnswer
    {
        $message = $this->handlers->for($posting)->message($posting, $user);

        return $message === null ? null : $this->client->simulate($message, $posting->idempotency_key);
    }

    /**
     * Why Financiero, or AMS before sending it, would refuse it. Null when
     * nobody would, and when Financiero cannot be asked beforehand: then it is
     * found out when it is sent.
     */
    public function refusal(FinancieroPosting $posting, ?OfficeUser $user = null): ?BridgeAnswer
    {
        try {
            $message = $this->handlers->for($posting)->message($posting, $user);

            if ($message === null || ! $this->client->canSimulate($message)) {
                return null;
            }

            $answer = $this->client->simulate($message, $posting->idempotency_key);
        } catch (BridgeException $e) {
            return $e->answer;
        }

        return $answer->isDone() ? null : $answer;
    }
}

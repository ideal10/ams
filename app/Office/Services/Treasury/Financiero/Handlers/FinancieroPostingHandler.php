<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * Builds the messages of one kind of posting (the vouchers of one kind of
 * payment or settlement, an invoice's copy, a payroll sheet's audit line).
 * `ProcessFinancieroPosting` sends them all.
 */
interface FinancieroPostingHandler
{
    public function supports(FinancieroPosting $posting): bool;

    /**
     * @param  OfficeUser|null  $triggeredBy  who asked for this retry; null when AMS sends it by itself
     * @return BridgeMessage|null null when there is nothing left to book
     *
     * @throws BridgeException when what it books can no longer be told
     */
    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage;

    /**
     * Mirrors the outcome on the postable's own columns, which screens and
     * reports still read while they move to the posting log.
     */
    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void;
}

<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use Throwable;

/**
 * Sends one kind of posting (the vouchers of one kind of payment or
 * settlement) to Financiero through its existing client.
 */
interface FinancieroPostingHandler
{
    public function supports(FinancieroPosting $posting): bool;

    /**
     * Sends the posting. Financiero is idempotent on the same keys, so sending
     * one already booked is safe.
     *
     * @param  OfficeUser|null  $triggeredBy  who asked for this retry; null when AMS sends it by itself
     * @return array<string, mixed>|null what Financiero answered, or null when there is nothing left to book
     *
     * @throws Throwable when Financiero could not be reached or refused it
     */
    public function send(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?array;

    /**
     * Mirrors the outcome on the postable's own columns, which screens and
     * reports still read while they move to the posting log.
     *
     * @param  array<string, mixed>|null  $response
     */
    public function recordOutcome(FinancieroPosting $posting, ?array $response, ?Throwable $error): void;
}

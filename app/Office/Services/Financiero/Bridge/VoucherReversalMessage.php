<?php

namespace App\Office\Services\Financiero\Bridge;

/**
 * Undoes a document's voucher, up to its booking cycle.
 */
abstract readonly class VoucherReversalMessage extends BridgeMessage
{
    public const array OUTCOMES = ['reversed', 'nothing_to_reverse'];
}

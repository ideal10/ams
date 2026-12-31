<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * Asks Financiero to send AMS what it still owes it (cash receipts and their
 * annulments), since nothing there runs by itself. It books nothing, so it has
 * no row in the log.
 */
final readonly class OutboxFlush extends BridgeMessage
{
    public const string TYPE = 'outbox_flush';

    public const string ENDPOINT = '/ams-outbox-flush';

    public const array OUTCOMES = ['flushed'];

    public const ?string CAPABILITY = 'outbox';
}

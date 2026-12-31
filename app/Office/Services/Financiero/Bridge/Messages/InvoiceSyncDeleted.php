<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * An invoice deleted in AMS: Financiero's copy is annulled.
 */
final readonly class InvoiceSyncDeleted extends BridgeMessage
{
    public const string TYPE = 'invoice_sync_deleted';

    public const string ENDPOINT = '/property-tax-liquidations';

    public const array OUTCOMES = ['synced', 'superseded'];

    public function __construct(
        public string $documentType,
        public ?string $documentId,
        public int $consecutive,
        public int $revision,
        public string $state = 'N',
        public bool $deleted = true,
    ) {}
}

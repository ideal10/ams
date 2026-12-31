<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * The copy Financiero keeps of an invoice, state included.
 */
final readonly class InvoiceSync extends BridgeMessage
{
    public const string TYPE = 'invoice_sync';

    public const string ENDPOINT = '/property-tax-liquidations';

    public const array OUTCOMES = ['synced', 'superseded'];

    /**
     * @param  string  $documentType  `invoice` or `authorized_invoice`
     * @param  string  $state  `S` open, `P` paid, `N` annulled
     * @param  list<array<string, int|string|null>>  $years
     */
    public function __construct(
        public string $documentType,
        public ?string $documentId,
        public int $consecutive,
        public int $revision,
        public string $state,
        public ?string $cadastralCode,
        public ?string $payerIdentification,
        public ?int $ownerOrder,
        public ?int $ownerTotal,
        public string $issuedAt,
        public ?string $dueDate,
        public string $concept,
        public string $propertyTaxRate,
        public string $total,
        public string $user,
        public array $years,
    ) {}
}

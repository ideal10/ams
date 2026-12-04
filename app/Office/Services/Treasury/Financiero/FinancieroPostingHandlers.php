<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\Handlers\AgreementPaymentVoucherHandler;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use App\Office\Services\Treasury\Financiero\Handlers\FinancieroPostingHandler;
use App\Office\Services\Treasury\Financiero\Handlers\SettlementVoucherHandler;
use LogicException;

/**
 * Picks the handler that sends a posting.
 */
class FinancieroPostingHandlers
{
    /** @var list<FinancieroPostingHandler> */
    private array $handlers;

    public function __construct(
        AgreementPaymentVoucherHandler $agreementPayments,
        ElectronicPaymentVoucherHandler $electronicPayments,
        SettlementVoucherHandler $settlements,
    ) {
        $this->handlers = [$agreementPayments, $electronicPayments, $settlements];
    }

    public function for(FinancieroPosting $posting): FinancieroPostingHandler
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($posting)) {
                return $handler;
            }
        }

        throw new LogicException("No Financiero posting handler sends {$posting->operation->value} for [{$posting->postable_type}].");
    }
}

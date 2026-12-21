<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Treasury\Financiero\Handlers\AgreementPaymentVoucherHandler;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use App\Office\Services\Treasury\Financiero\Handlers\FinancieroPostingHandler;
use App\Office\Services\Treasury\Financiero\Handlers\IcaTaxPostingHandler;
use App\Office\Services\Treasury\Financiero\Handlers\InvoiceSyncHandler;
use App\Office\Services\Treasury\Financiero\Handlers\PayrollSheetAuditHandler;
use App\Office\Services\Treasury\Financiero\Handlers\SettlementVoucherHandler;

/**
 * Picks the handler that builds a posting's message.
 */
class FinancieroPostingHandlers
{
    /** @var list<FinancieroPostingHandler> */
    private array $handlers;

    public function __construct(
        AgreementPaymentVoucherHandler $agreementPayments,
        ElectronicPaymentVoucherHandler $electronicPayments,
        SettlementVoucherHandler $settlements,
        InvoiceSyncHandler $invoices,
        PayrollSheetAuditHandler $payrollSheets,
        IcaTaxPostingHandler $icaTax,
    ) {
        $this->handlers = [$agreementPayments, $electronicPayments, $settlements, $invoices, $payrollSheets, $icaTax];
    }

    public function for(FinancieroPosting $posting): FinancieroPostingHandler
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($posting)) {
                return $handler;
            }
        }

        throw BridgeException::refused('data.unclassified', "AMS no sabe enviar este registro a Financiero ({$posting->type}).");
    }
}

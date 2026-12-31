<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;

/**
 * The audit line of a payroll sheet uploaded or voided. It tells what happened
 * then (who, from where and when), so it was written down whole when recorded.
 */
class PayrollSheetAuditHandler implements FinancieroPostingHandler
{
    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->operation === FinancieroPostingOperation::AUDIT;
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): BridgeMessage
    {
        return new PayrollSheetAudit(
            accion: $posting->payload['accion'],
            payrollSheetId: $posting->payload['payroll_sheet_id'],
            username: $posting->payload['username'],
            ip: $posting->payload['ip'],
            occurredAt: $posting->payload['occurred_at'],
        );
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void {}
}

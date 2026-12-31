<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * The audit line of a payroll sheet created or voided.
 */
final readonly class PayrollSheetAudit extends BridgeMessage
{
    public const string TYPE = 'payroll_sheet_audit';

    public const string ENDPOINT = '/payroll-sheet-audit';

    public const array OUTCOMES = ['recorded'];

    /**
     * @param  string  $accion  `Create` or `Void`
     */
    public function __construct(
        public string $accion,
        public int $payrollSheetId,
        public string $username,
        public string $ip,
        public string $occurredAt,
    ) {}
}

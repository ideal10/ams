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

    public const string CREATE = 'Create';

    public const string VOID = 'Void';

    /**
     * @param  self::CREATE|self::VOID  $accion
     */
    public function __construct(
        public string $accion,
        public int $payrollSheetId,
        public string $username,
        public string $ip,
        public string $occurredAt,
    ) {}

    /**
     * A Financiero from before the contract adds a line on every call, so one
     * that may already be there waits for a Financiero that would notice.
     */
    public static function capability(int $bookingCycle, bool $mayBeBooked = false): ?string
    {
        return $mayBeBooked ? 'booking_cycles' : parent::capability($bookingCycle, $mayBeBooked);
    }
}

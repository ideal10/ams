<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;

/**
 * The days the auditors have in the year against the ones the plan needs.
 */
final readonly class PlanCapacity
{
    private function __construct(
        public int $total,
        public int $deducted,
        public int $available,
        public int $needed,
        public int $balance,
    ) {}

    public static function of(AuditPlan $plan): self
    {
        $total = $plan->business_days * $plan->auditors;
        $deducted = array_sum($plan->deductions) * $plan->auditors;
        $needed = (int) $plan->activities->filter(fn (AuditPlanActivity $activity): bool => $activity->kind->takesAuditDays() && ! $activity->isCancelled())->sum('auditor_days');

        return new self($total, $deducted, $total - $deducted, $needed, $total - $deducted - $needed);
    }
}

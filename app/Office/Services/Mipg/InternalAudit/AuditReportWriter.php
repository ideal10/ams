<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditReport;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;

/**
 * Writes the report of an audit and issues it, which the head of internal
 * control does. An issued one never changes: a correction is a new version
 * for everybody who received the first.
 *
 * @phpstan-type Report array{strengths: string, result: string, conclusion: string, benefit: string, summaries: array<string, string>, without_plan_reason: string, recipients: string}
 */
class AuditReportWriter
{
    private const array STEPS = [AuditStatus::Communication, AuditStatus::Issued, AuditStatus::Closed];

    public function __construct(private AuditLock $lock, private InternalAuditAccess $access) {}

    /**
     * @param  Report  $data
     *
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, array $data): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($data): void {
            $report = $audit->reports()->whereNull('issued_at')->lockForUpdate()->first();

            if ($report === null && $audit->status !== AuditStatus::Communication) {
                throw new InternalAuditException('report.issued');
            }

            $findings = $audit->findings()->pluck('id')->all();
            ($report ?? new AuditReport(['internal_audit_id' => $audit->id, 'version' => 1, 'created_by' => $this->access->userId]))
                ->fill([...$data, 'summaries' => array_intersect_key(array_filter($data['summaries']), array_flip($findings))])->save();
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function issue(InternalAudit $audit): void
    {
        $this->lock->head($audit, self::STEPS, function (InternalAudit $audit): void {
            $report = $audit->reports()->whereNull('issued_at')->lockForUpdate()->first() ?? throw new InternalAuditException('report.nothing_to_issue');
            $plan = $audit->improvementPlan;
            $confirmed = $this->assertIssuable($audit, $report, $plan === null || $plan->status === ImprovementPlanStatus::Draft);
            $report->fill(['issued_by' => $this->access->userId, 'issued_at' => now()]);
            $report->fill(['snapshot' => AuditReportContent::current($report)])->save();

            if ($audit->status !== AuditStatus::Communication) {
                return;
            }

            // Without findings nothing is left to follow.
            $audit->update(['status' => $confirmed === 0 || $plan?->status === ImprovementPlanStatus::Closed ? AuditStatus::Closed : AuditStatus::Issued]);
            $today = ArchiveClock::today();
            $audit->activity->update(['done_on' => $today, 'result' => "Informe de la auditoría {$audit->number}"]);
            $audit->unit->update(['last_audited_on' => $today]);
        });
    }

    /**
     * Begins the version that corrects the issued one.
     *
     * @throws InternalAuditException
     */
    public function correct(InternalAudit $audit, string $reason): void
    {
        $this->lock->head($audit, [AuditStatus::Issued, AuditStatus::Closed], function (InternalAudit $audit) use ($reason): void {
            $last = $audit->reports()->lockForUpdate()->get()->last();

            if ($last === null || $last->issued_at === null) {
                throw new InternalAuditException('report.already_correcting');
            }

            AuditReport::create([
                ...$last->only(['internal_audit_id', 'strengths', 'result', 'conclusion', 'benefit', 'summaries', 'without_plan_reason', 'recipients']),
                'version' => $last->version + 1, 'correction_reason' => $reason, 'created_by' => $this->access->userId,
            ]);
        });
    }

    /**
     * @return int how many findings it has
     *
     * @throws InternalAuditException
     */
    private function assertIssuable(InternalAudit $audit, AuditReport $report, bool $isWithoutPlan): int
    {
        $findings = $audit->findings()->get();

        if ($findings->whereIn('status', [FindingStatus::Draft, FindingStatus::Communicated])->isNotEmpty()) {
            throw new InternalAuditException('report.undecided_findings');
        }

        if ($report->result === '' || blank($report->conclusion) || $report->recipients === '') {
            throw new InternalAuditException('report.incomplete');
        }

        $confirmed = $findings->where('status', FindingStatus::Confirmed);
        $without = $confirmed->reject(fn (AuditFinding $finding): bool => filled($report->summaries[$finding->id] ?? ''));

        if ($without->isNotEmpty()) {
            throw new InternalAuditException('report.without_summary', ['numbers' => $without->pluck('number')->implode(', ')]);
        }

        if ($confirmed->isNotEmpty() && $isWithoutPlan && $report->without_plan_reason === '') {
            throw new InternalAuditException('report.without_plan');
        }

        return $confirmed->count();
    }
}

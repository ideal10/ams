<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingCriticality;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Illuminate\Http\UploadedFile;

/**
 * Takes a finding from its draft to the decision of internal control, with
 * the answer of who is audited in between: the preliminary meeting that
 * replaced the preliminary report.
 *
 * @phpstan-type Finding array{test: string|null, title: string, criterion: string, condition: string, cause: string, effect: string, recommendation: string, probability: int, impact: int, is_materialized: bool}
 */
class FindingWriter
{
    private const array STEPS = [AuditStatus::Execution, AuditStatus::Communication];

    public function __construct(private AuditLock $lock, private InternalAuditAccess $access, private InternalAuditFiles $files) {}

    /**
     * @param  Finding  $data
     *
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, ?string $findingId, array $data): AuditFinding
    {
        return $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($findingId, $data): AuditFinding {
            $finding = $findingId === null
                ? new AuditFinding(['internal_audit_id' => $audit->id, 'number' => (int) $audit->findings()->max('number') + 1, 'created_by' => $this->access->userId])
                : $this->draft($audit, $findingId);
            $test = $data['test'] === null ? null : $audit->tests()->findOrFail($data['test']);

            $finding->fill([
                ...array_diff_key($data, ['test' => true]), 'internal_audit_test_id' => $test?->id,
                'criticality' => FindingCriticality::of($data['probability'], $data['impact'], $data['is_materialized']),
            ])->save();

            return $finding;
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function delete(InternalAudit $audit, string $findingId): void
    {
        $this->lock->team($audit, self::STEPS, fn (InternalAudit $audit) => $this->draft($audit, $findingId)->delete());
    }

    /**
     * Presents the findings to who is audited, once the tests are done. One
     * written later is presented with another call.
     *
     * @param  string  $answersUntil  Y-m-d, the last day to answer them
     *
     * @throws InternalAuditException
     */
    public function communicate(InternalAudit $audit, string $meetingOn, string $answersUntil): void
    {
        $this->lock->head($audit, self::STEPS, function (InternalAudit $audit) use ($meetingOn, $answersUntil): void {
            $this->assertTestsDone($audit);
            $drafts = $audit->findings()->where('status', FindingStatus::Draft)->lockForUpdate()->get();

            if ($drafts->isEmpty() && $audit->status === AuditStatus::Communication) {
                throw new InternalAuditException('finding.nothing_to_communicate');
            }

            if ($answersUntil < ArchiveClock::today() || $answersUntil < $meetingOn) {
                throw new InternalAuditException('finding.answers_day');
            }

            $drafts->each(fn (AuditFinding $finding) => $finding->update(['status' => FindingStatus::Communicated]));
            $audit->update(['status' => AuditStatus::Communication, 'preliminary_on' => $meetingOn, 'answers_until' => $answersUntil]);
        });
    }

    /**
     * Who is audited agrees with a finding, or argues against it.
     *
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function respond(InternalAudit $audit, string $findingId, bool $isAccepted, string $response, array $uploads): void
    {
        $steps = [AuditStatus::Communication];
        $this->lock->auditee($audit, $steps, fn (InternalAudit $audit): AuditFinding => $this->communicated($audit, $findingId));
        $this->files->storing($uploads, fn (array $stored) => $this->lock->auditee($audit, $steps, function (InternalAudit $audit) use ($findingId, $isAccepted, $response, $stored): void {
            $finding = $this->communicated($audit, $findingId);

            if (! $isAccepted && $response === '') {
                throw new InternalAuditException('finding.without_argument');
            }

            $finding->update(['is_accepted' => $isAccepted, 'response' => $response === '' ? null : $response, 'responded_by' => $this->access->userId, 'responded_at' => now()]);
            $this->files->keep($finding, $stored);
        }));
    }

    /**
     * Confirms a finding or withdraws it. It can be decided again until the
     * report is issued.
     *
     * @throws InternalAuditException
     */
    public function decide(InternalAudit $audit, string $findingId, bool $isConfirmed, string $reason): void
    {
        $this->lock->team($audit, [AuditStatus::Communication], function (InternalAudit $audit) use ($findingId, $isConfirmed, $reason): void {
            $finding = $audit->findings()->lockForUpdate()->findOrFail($findingId);

            if ($finding->status === FindingStatus::Draft) {
                throw new InternalAuditException('finding.not_communicated');
            }

            if ($isConfirmed && $finding->responded_at === null && $audit->answers_until?->toDateString() >= ArchiveClock::today()) {
                throw new InternalAuditException('finding.waiting_answer', ['day' => $audit->answers_until?->format('d/m/Y')]);
            }

            if (! $isConfirmed && $finding->actions()->exists()) {
                throw new InternalAuditException('finding.with_actions');
            }

            // Against what they argued, or against what was found, it says why.
            if ($reason === '' && (! $isConfirmed || $finding->is_accepted === false)) {
                throw new InternalAuditException('finding.without_reason');
            }

            $finding->update([
                'status' => $isConfirmed ? FindingStatus::Confirmed : FindingStatus::Withdrawn, 'decision_reason' => $reason, 'decided_by' => $this->access->userId, 'decided_at' => now(),
            ]);
        });
    }

    /**
     * Every test is finished and reviewed, and each one that failed has its
     * finding. The head who audits alone has nobody to review theirs.
     *
     * @throws InternalAuditException
     */
    private function assertTestsDone(InternalAudit $audit): void
    {
        $isAlone = $audit->members()->where('office_user_id', '!=', $this->access->userId)->doesntExist();
        $tests = $audit->tests()->get();
        $numbers = fn (callable $filter): string => $tests->filter($filter)->pluck('number')->implode(', ');
        $pending = $numbers(fn (AuditTest $test): bool => $test->finished_at === null || ($test->reviewed_at === null && ! ($isAlone && $test->finished_by === $this->access->userId)));

        if ($pending !== '') {
            throw new InternalAuditException('finding.tests_pending', ['numbers' => $pending]);
        }

        $withFinding = $audit->findings()->whereNotNull('internal_audit_test_id')->pluck('internal_audit_test_id')->all();
        $failed = $numbers(fn (AuditTest $test): bool => $test->result === TestResult::Exception && ! in_array($test->id, $withFinding, true));

        if ($failed !== '') {
            throw new InternalAuditException('finding.tests_without_finding', ['numbers' => $failed]);
        }
    }

    /**
     * @throws InternalAuditException
     */
    private function draft(InternalAudit $audit, string $findingId): AuditFinding
    {
        $finding = $audit->findings()->lockForUpdate()->findOrFail($findingId);

        return $finding->status === FindingStatus::Draft ? $finding : throw new InternalAuditException('finding.already_communicated');
    }

    /**
     * @throws InternalAuditException
     */
    private function communicated(InternalAudit $audit, string $findingId): AuditFinding
    {
        $finding = $audit->findings()->where('status', '!=', FindingStatus::Draft)->lockForUpdate()->findOrFail($findingId);

        return $finding->status === FindingStatus::Communicated ? $finding : throw new InternalAuditException('finding.decided');
    }
}

<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\Sampling;
use App\Office\Enums\Mipg\InternalAudit\TestKind;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;

/**
 * Writes the work programme. The team makes it; once approved, only the head
 * of internal control changes it, which is their approval of the change.
 *
 * @phpstan-type Test array{risk: string|null, kind: string, name: string, criterion: string, procedure: string, sampling: string, population: string, sample: string, sampling_reason: string, assigned_to: string, due_on: string|null}
 */
class AuditTestWriter
{
    public function __construct(private AuditLock $lock, private InternalAuditAccess $access) {}

    /**
     * @param  Test  $data
     *
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, ?string $testId, array $data): AuditTest
    {
        return $this->lock->team($audit, [AuditStatus::Planning, AuditStatus::Execution], function (InternalAudit $audit) use ($testId, $data): AuditTest {
            $this->assertMayChange($audit);
            $test = $testId === null ? new AuditTest(['internal_audit_id' => $audit->id, 'number' => (int) $audit->tests()->max('number') + 1]) : $audit->tests()->lockForUpdate()->findOrFail($testId);
            $risk = $data['risk'] === null ? null : $audit->risks()->findOrFail($data['risk']);
            $kind = TestKind::from($data['kind']);

            if ($test->finished_at !== null) {
                throw new InternalAuditException('test.finished');
            }

            // A control that is badly designed is not worth testing.
            if ($kind === TestKind::Operation && ($risk === null || $risk->design_rating < $audit->control_threshold)) {
                throw new InternalAuditException('test.weak_control', ['threshold' => $audit->control_threshold]);
            }

            if (Sampling::from($data['sampling']) !== Sampling::All && in_array('', [$data['population'], $data['sample'], $data['sampling_reason']], true)) {
                throw new InternalAuditException('test.unexplained_sample');
            }

            if ($audit->members()->where('office_user_id', $data['assigned_to'])->doesntExist()) {
                throw new InternalAuditException('test.not_in_team');
            }

            $test->fill([...array_diff_key($data, ['risk' => true]), 'internal_audit_risk_id' => $risk?->id])->save();

            return $test;
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function delete(InternalAudit $audit, string $testId): void
    {
        $this->lock->team($audit, [AuditStatus::Planning, AuditStatus::Execution], function (InternalAudit $audit) use ($testId): void {
            $this->assertMayChange($audit);
            $test = $audit->tests()->lockForUpdate()->findOrFail($testId);

            if ($test->result !== TestResult::Pending || $test->documents()->exists()) {
                throw new InternalAuditException('test.started');
            }

            $test->delete();
        });
    }

    /**
     * @throws InternalAuditException
     */
    private function assertMayChange(InternalAudit $audit): void
    {
        if ($audit->status !== AuditStatus::Planning) {
            $this->access->assertDirects();
        }
    }
}

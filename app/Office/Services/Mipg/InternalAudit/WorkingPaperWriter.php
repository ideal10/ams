<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use Illuminate\Http\UploadedFile;

/**
 * Writes what a test found, with its evidence. Somebody other than who
 * finished it reviews it, and then it does not change.
 */
class WorkingPaperWriter
{
    private const array STEPS = [AuditStatus::Execution];

    public function __construct(private AuditLock $lock, private InternalAuditAccess $access, private InternalAuditFiles $files) {}

    /**
     * @param  array{result: string, sources: string, details: string, conclusion: string}  $data
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, string $testId, array $data, array $uploads): void
    {
        $this->lock->team($audit, self::STEPS, fn (InternalAudit $audit): AuditTest => $this->open($audit, $testId));
        $this->files->storing($uploads, fn (array $stored) => $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($testId, $data, $stored): void {
            $test = $this->open($audit, $testId);
            $test->update($data);
            $this->files->keep($test, $stored);
        }));
    }

    /**
     * @throws InternalAuditException
     */
    public function finish(InternalAudit $audit, string $testId): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($testId): void {
            $test = $this->open($audit, $testId);

            if ($test->result === TestResult::Pending || $test->sources === '' || blank($test->details) || blank($test->conclusion)) {
                throw new InternalAuditException('test.incomplete');
            }

            $test->update(['finished_by' => $this->access->userId, 'finished_at' => now(), 'review_note' => '']);
        });
    }

    /**
     * Approves the working paper, or sends it back saying what is missing.
     *
     * @param  string  $note  '' to approve it
     *
     * @throws InternalAuditException
     */
    public function review(InternalAudit $audit, string $testId, string $note): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($testId, $note): void {
            $test = $audit->tests()->lockForUpdate()->findOrFail($testId);

            if ($test->finished_at === null) {
                throw new InternalAuditException('test.not_finished');
            }

            if ($note !== '') {
                // One already reviewed is only opened again by the head.
                if ($test->reviewed_at !== null) {
                    $this->access->assertDirects();
                }

                $test->update(['finished_by' => null, 'finished_at' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => $note]);

                return;
            }

            if ($test->finished_by === $this->access->userId) {
                throw new InternalAuditException('test.own_review');
            }

            $test->update(['reviewed_by' => $this->access->userId, 'reviewed_at' => now()]);
        });
    }

    /**
     * @throws InternalAuditException
     */
    private function open(InternalAudit $audit, string $testId): AuditTest
    {
        $test = $audit->tests()->lockForUpdate()->findOrFail($testId);

        if ($test->finished_at !== null) {
            throw new InternalAuditException('test.finished');
        }

        if ($audit->members()->where('office_user_id', $this->access->userId)->whereNull('declared_at')->exists()) {
            throw new InternalAuditException('audit.own_undeclared');
        }

        return $test;
    }
}

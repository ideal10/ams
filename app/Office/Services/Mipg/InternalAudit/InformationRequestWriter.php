<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\RequestStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Illuminate\Http\UploadedFile;

/**
 * Asks for information and receives it: the team asks and takes or returns
 * what who is audited hands over.
 */
class InformationRequestWriter
{
    private const array STEPS = [AuditStatus::Planning, AuditStatus::Execution];

    public function __construct(private AuditLock $lock, private InternalAuditAccess $access, private InternalAuditFiles $files) {}

    /**
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, ?string $requestId, string $description, string $dueOn): InformationRequest
    {
        return $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($requestId, $description, $dueOn): InformationRequest {
            // Before, who is audited does not see the audit.
            if ($audit->commitment_signed_at === null && $audit->status === AuditStatus::Planning) {
                throw new InternalAuditException('audit.without_commitment');
            }

            $request = $requestId === null
                ? new InformationRequest(['internal_audit_id' => $audit->id, 'number' => (int) $audit->requests()->max('number') + 1, 'requested_by' => $this->access->userId])
                : $this->find($audit, $requestId);

            if (! $request->status->isPending()) {
                throw new InternalAuditException('request.answered');
            }

            if ($request->due_on?->toDateString() !== $dueOn && $dueOn < ArchiveClock::today()) {
                throw new InternalAuditException('request.past_day');
            }

            $request->fill(['description' => $description, 'due_on' => $dueOn])->save();

            return $request;
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function delete(InternalAudit $audit, string $requestId): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($requestId): void {
            $request = $this->find($audit, $requestId);

            if ($request->status !== RequestStatus::Open) {
                throw new InternalAuditException('request.answered');
            }

            $request->delete();
        });
    }

    /**
     * Who is audited hands it over.
     *
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function answer(InternalAudit $audit, string $requestId, string $answer, array $uploads): void
    {
        // Nothing is stored for a request that will refuse it.
        $this->lock->auditee($audit, self::STEPS, fn (InternalAudit $audit): InformationRequest => $this->pending($audit, $requestId));
        $this->files->storing($uploads, fn (array $stored) => $this->lock->auditee($audit, self::STEPS, function (InternalAudit $audit) use ($requestId, $answer, $stored): void {
            $request = $this->pending($audit, $requestId);

            if ($answer === '' && $stored === []) {
                throw new InternalAuditException('request.empty');
            }

            $request->update(['status' => RequestStatus::Answered, 'answer' => $answer === '' ? null : $answer, 'answered_by' => $this->access->userId, 'answered_at' => now()]);
            $this->files->keep($request, $stored);
        }));
    }

    /**
     * Takes what was handed over, or returns it saying what is missing.
     *
     * @param  string  $returnReason  '' to take it
     *
     * @throws InternalAuditException
     */
    public function review(InternalAudit $audit, string $requestId, string $returnReason): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($requestId, $returnReason): void {
            $request = $this->find($audit, $requestId);

            if ($request->status !== RequestStatus::Answered) {
                throw new InternalAuditException('request.not_answered');
            }

            $request->update(['status' => $returnReason === '' ? RequestStatus::Accepted : RequestStatus::Returned, 'return_reason' => $returnReason]);
        });
    }

    private function find(InternalAudit $audit, string $requestId): InformationRequest
    {
        return $audit->requests()->lockForUpdate()->findOrFail($requestId);
    }

    /**
     * @throws InternalAuditException
     */
    private function pending(InternalAudit $audit, string $requestId): InformationRequest
    {
        $request = $this->find($audit, $requestId);

        return $request->status->isPending() ? $request : throw new InternalAuditException('request.answered');
    }
}

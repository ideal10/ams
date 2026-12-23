<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Runs a write of an audit in a transaction, with the audit locked, when it
 * is in the right step and the user may do it.
 */
final readonly class AuditLock
{
    public function __construct(private InternalAuditAccess $access) {}

    /**
     * For who works on the audit: its team and the head.
     *
     * @template T
     *
     * @param  list<AuditStatus>  $statuses
     * @param  Closure(InternalAudit): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    public function team(InternalAudit $audit, array $statuses, Closure $write): mixed
    {
        return $this->run($audit, $statuses, function (InternalAudit $audit) use ($write): mixed {
            if (! $this->access->worksOn($audit)) {
                throw new InternalAuditException('only_team');
            }

            return $write($audit);
        });
    }

    /**
     * @template T
     *
     * @param  list<AuditStatus>  $statuses
     * @param  Closure(InternalAudit): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    public function head(InternalAudit $audit, array $statuses, Closure $write): mixed
    {
        $this->access->assertDirects();

        return $this->run($audit, $statuses, $write);
    }

    /**
     * For who answers for the unit.
     *
     * @template T
     *
     * @param  list<AuditStatus>  $statuses
     * @param  Closure(InternalAudit): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    public function auditee(InternalAudit $audit, array $statuses, Closure $write): mixed
    {
        return $this->run($audit, $statuses, function (InternalAudit $audit) use ($write): mixed {
            if (! $this->access->answersFor($audit)) {
                throw new InternalAuditException('only_auditee');
            }

            return $write($audit);
        });
    }

    /**
     * @template T
     *
     * @param  list<AuditStatus>  $statuses
     * @param  Closure(InternalAudit): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    private function run(InternalAudit $audit, array $statuses, Closure $write): mixed
    {
        return DB::transaction(function () use ($audit, $statuses, $write): mixed {
            $locked = InternalAudit::query()->lockForUpdate()->findOrFail($audit->id);

            if (! in_array($locked->status, $statuses, true)) {
                throw new InternalAuditException('audit.wrong_step', ['status' => mb_strtolower($locked->status->label())]);
            }

            return $write($locked);
        });
    }
}

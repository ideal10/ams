<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ActionStatus;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\ActionProgress;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Follows the actions of an approved plan: its unit reports them and internal
 * control, and nobody else, verifies them. The last one closes the plan.
 */
class ImprovementActionWriter
{
    public function __construct(private InternalAuditAccess $access, private InternalAuditFiles $files) {}

    /**
     * @param  int  $percent  100 to report it as done
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function report(ImprovementPlan $plan, string $actionId, string $day, int $percent, string $description, array $uploads): void
    {
        $check = function (ImprovementAction $action, ImprovementPlan $plan) use ($day): void {
            $this->assertExecutes($plan, $action);

            if ($day > ArchiveClock::today()) {
                throw new InternalAuditException('future_day');
            }
        };

        // Nothing is stored for an action that will refuse it.
        $this->locked($plan, $actionId, ActionStatus::Open, $check);
        $this->files->storing($uploads, fn (array $stored) => $this->locked($plan, $actionId, ActionStatus::Open, function (ImprovementAction $action, ImprovementPlan $plan) use ($check, $day, $percent, $description, $stored): void {
            $check($action, $plan);

            if ($percent === 100 && $stored === [] && ! $action->progress()->whereHas('documents')->exists()) {
                throw new InternalAuditException('improvement.without_evidence');
            }

            $progress = ActionProgress::create(['improvement_action_id' => $action->id, 'date' => $day, 'percent' => $percent, 'description' => $description, 'created_by' => $this->access->userId]);
            $this->files->keep($progress, $stored);

            if ($percent === 100) {
                $action->update(['status' => ActionStatus::Reported, 'done_on' => $day]);
            }
        }));
    }

    /**
     * Internal control says whether the action worked.
     *
     * @param  string  $doneOn  Y-m-d, the day it was really done
     *
     * @throws InternalAuditException
     */
    public function verify(ImprovementPlan $plan, string $actionId, string $doneOn, int $goalPercent, bool $isRecurrent, string $verification): void
    {
        $this->assertAudits();
        $this->locked($plan, $actionId, ActionStatus::Reported, function (ImprovementAction $action, ImprovementPlan $plan) use ($doneOn, $goalPercent, $isRecurrent, $verification): void {
            if ($doneOn > ArchiveClock::today()) {
                throw new InternalAuditException('future_day');
            }

            $isOnTime = $doneOn <= $action->ends_on->toDateString();
            $action->update([
                'status' => ImprovementRules::status($goalPercent, $isOnTime, $isRecurrent), 'done_on' => $doneOn, 'goal_percent' => $goalPercent, 'is_recurrent' => $isRecurrent,
                'effectiveness' => ImprovementRules::effectiveness($goalPercent, $isOnTime, $isRecurrent), 'verification' => $verification, 'verified_by' => $this->access->userId, 'verified_at' => now(),
            ]);

            if ($plan->actions()->whereIn('status', [ActionStatus::Open, ActionStatus::Reported])->doesntExist()) {
                $plan->update(['status' => ImprovementPlanStatus::Closed]);
                // An audit ends with the last action it caused.
                $plan->audit?->status === AuditStatus::Issued ? $plan->audit->update(['status' => AuditStatus::Closed]) : null;
            }
        });
    }

    /**
     * What was reported does not show it was done: it is open again.
     *
     * @throws InternalAuditException
     */
    public function sendBack(ImprovementPlan $plan, string $actionId, string $reason): void
    {
        $this->assertAudits();
        $this->locked($plan, $actionId, ActionStatus::Reported, fn (ImprovementAction $action) => $action->update(['status' => ActionStatus::Open, 'done_on' => null, 'verification' => $reason]));
    }

    /**
     * Its unit asks the committee, only once, for another date or another action.
     *
     * @throws InternalAuditException
     */
    public function requestChange(ImprovementPlan $plan, string $actionId, string $endsOn, string $newAction, string $reason): void
    {
        $this->locked($plan, $actionId, ActionStatus::Open, function (ImprovementAction $action, ImprovementPlan $plan) use ($endsOn, $newAction, $reason): void {
            $this->assertExecutes($plan, $action);

            if (in_array($action->change_status, ['requested', 'approved'], true)) {
                throw new InternalAuditException('improvement.changed_once');
            }

            ImprovementRules::assertChange(ArchiveClock::today(), $plan->formulated_on->toDateString(), $action->ends_on->toDateString(), $endsOn);
            $action->update(['change_status' => 'requested', 'change_ends_on' => $endsOn, 'change_action' => $newAction, 'change_reason' => $reason]);
        });
    }

    /**
     * Writes what the committee decided of the change.
     *
     * @throws InternalAuditException
     */
    public function decideChange(ImprovementPlan $plan, string $actionId, bool $isApproved, string $record): void
    {
        $this->access->assertDirects();
        $this->locked($plan, $actionId, ActionStatus::Open, function (ImprovementAction $action) use ($isApproved, $record): void {
            if ($action->change_status !== 'requested') {
                throw new InternalAuditException('improvement.no_change');
            }

            $action->update([
                'change_status' => $isApproved ? 'approved' : 'rejected', 'change_record' => $record,
                ...($isApproved ? ['original_ends_on' => $action->ends_on->toDateString(), 'ends_on' => $action->change_ends_on->toDateString(), 'action' => $action->change_action ?: $action->action] : []),
            ]);
        });
    }

    /** Whether the user carries out the action: who answers for it or for the plan. */
    public static function executes(InternalAuditAccess $access, ImprovementPlan $plan, ImprovementAction $action): bool
    {
        return ($access->responds && $access->isAny($action->responsible_identification)) || ImprovementPlanWriter::formulates($access, $plan);
    }

    /**
     * @throws InternalAuditException
     */
    private function assertExecutes(ImprovementPlan $plan, ImprovementAction $action): void
    {
        if (! self::executes($this->access, $plan, $action)) {
            throw new InternalAuditException('improvement.only_unit');
        }
    }

    /**
     * @throws InternalAuditException
     */
    private function assertAudits(): void
    {
        if (! $this->access->directs && ! $this->access->audits) {
            throw new InternalAuditException('only_internal_control');
        }
    }

    /**
     * @param  Closure(ImprovementAction, ImprovementPlan): mixed  $write
     *
     * @throws InternalAuditException
     */
    private function locked(ImprovementPlan $plan, string $actionId, ActionStatus $status, Closure $write): void
    {
        DB::transaction(function () use ($plan, $actionId, $status, $write): void {
            // The audit first, as whoever writes both does.
            $plan->internal_audit_id === null ? null : InternalAudit::query()->whereKey($plan->internal_audit_id)->lockForUpdate()->first();
            $plan = ImprovementPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $action = $plan->actions()->lockForUpdate()->findOrFail($actionId);

            if ($plan->status !== ImprovementPlanStatus::Approved || $action->status !== $status) {
                throw new InternalAuditException('improvement.action_step', ['status' => mb_strtolower($plan->status === ImprovementPlanStatus::Approved ? $action->status->label() : $plan->status->label())]);
            }

            $write($action, $plan);
        });
    }
}

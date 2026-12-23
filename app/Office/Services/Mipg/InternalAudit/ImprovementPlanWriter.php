<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Exceptions\TranslatableException;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementSource;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\OrganizationNames;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes an improvement plan to its approval. The unit formulates it; internal
 * control gives an opinion and never approves it (Ley 87 de 1993, art. 12):
 * the committee does, and here only its record is written.
 *
 * @phpstan-type Header array{source: string, source_reference: string, unit_name: string, responsible: string, delegate: string, formulated_on: string}
 * @phpstan-type Action array{finding: string|null, finding_code: string, finding_description: string, risk: string, cause: string, kind: string, action: string, goal: string, indicator: string, responsible: string, starts_on: string, ends_on: string, long_term_reason: string}
 */
class ImprovementPlanWriter
{
    public function __construct(private InternalAuditAccess $access, private AuditLock $lock, private OrganizationNames $names) {}

    /**
     * Who is audited begins the plan of their audit, before its final report.
     *
     * @throws InternalAuditException
     */
    public function openForAudit(InternalAudit $audit): ImprovementPlan
    {
        return $this->lock->auditee($audit, [AuditStatus::Communication], function (InternalAudit $audit): ImprovementPlan {
            if ($audit->improvementPlan()->exists()) {
                throw new InternalAuditException('improvement.already_open');
            }

            if ($audit->findings()->where('status', FindingStatus::Confirmed)->doesntExist() || $audit->findings()->where('status', FindingStatus::Communicated)->exists()) {
                throw new InternalAuditException('improvement.findings_undecided');
            }

            return $this->create([
                'source' => ImprovementSource::InternalAudit, 'internal_audit_id' => $audit->id, 'source_reference' => "Auditoría {$audit->number}", 'unit_name' => $audit->unit_name,
                'responsible_identification' => $audit->auditee_identification, 'responsible_name' => $audit->auditee_name, 'delegate_identification' => $audit->delegate_identification, 'delegate_name' => $audit->delegate_name,
                'formulated_on' => ArchiveClock::today(),
            ]);
        });
    }

    /**
     * Internal control writes the plan of another source, such as the
     * comptroller, or corrects its header while it is formulated.
     *
     * @param  Header  $data
     *
     * @throws TranslatableException
     */
    public function save(?ImprovementPlan $plan, array $data): ImprovementPlan
    {
        $this->assertAudits();

        return DB::transaction(function () use ($plan, $data): ImprovementPlan {
            $plan = $plan === null ? null : $this->locked($plan, ImprovementPlanStatus::Draft);

            if ($data['source'] === ImprovementSource::InternalAudit->value || $plan?->source === ImprovementSource::InternalAudit) {
                throw new InternalAuditException('improvement.audit_source');
            }

            if ($data['formulated_on'] > ArchiveClock::today()) {
                throw new InternalAuditException('future_day');
            }

            $values = [
                ...array_diff_key($data, ['responsible' => true, 'delegate' => true]),
                'responsible_identification' => $data['responsible'], 'responsible_name' => $this->names->person($data['responsible'], $plan->responsible_identification ?? '', $plan->responsible_name ?? ''),
                'delegate_identification' => $data['delegate'], 'delegate_name' => $this->names->person($data['delegate'], $plan->delegate_identification ?? '', $plan->delegate_name ?? ''),
            ];

            if ($plan === null) {
                return $this->create($values);
            }

            $plan->update($values);

            return $plan;
        });
    }

    /**
     * @param  Action  $data
     *
     * @throws TranslatableException
     */
    public function saveAction(ImprovementPlan $plan, ?string $actionId, array $data): ImprovementAction
    {
        return $this->formulating($plan, function (ImprovementPlan $plan) use ($actionId, $data): ImprovementAction {
            $action = $actionId === null ? new ImprovementAction(['improvement_plan_id' => $plan->id, 'number' => (int) $plan->actions()->max('number') + 1]) : $plan->actions()->lockForUpdate()->findOrFail($actionId);
            ImprovementRules::assertTerm($data['starts_on'], $data['ends_on'], $data['long_term_reason']);
            $finding = null;

            if ($plan->internal_audit_id !== null) {
                $finding = $this->confirmed($plan)->firstWhere('id', $data['finding']) ?? throw new InternalAuditException('improvement.finding');
            } elseif ($data['finding_description'] === '') {
                throw new InternalAuditException('improvement.finding');
            }

            $action->fill([
                ...array_diff_key($data, ['finding' => true, 'responsible' => true]),
                'internal_audit_finding_id' => $finding?->id,
                'finding_code' => $finding === null ? $data['finding_code'] : "H{$finding->number}", 'finding_description' => $finding === null ? $data['finding_description'] : $finding->title,
                'responsible_identification' => $data['responsible'], 'responsible_name' => $this->names->person($data['responsible'], (string) $action->responsible_identification, (string) $action->responsible_name),
            ])->save();

            return $action;
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function deleteAction(ImprovementPlan $plan, string $actionId): void
    {
        $this->formulating($plan, fn (ImprovementPlan $plan) => $plan->actions()->lockForUpdate()->findOrFail($actionId)->delete());
    }

    /**
     * Sends it to internal control and the committee, with an action for each finding.
     *
     * @throws InternalAuditException
     */
    public function submit(ImprovementPlan $plan): void
    {
        $this->formulating($plan, function (ImprovementPlan $plan): void {
            $actions = $plan->actions()->get();
            $without = $this->confirmed($plan)->reject(fn (AuditFinding $finding): bool => $actions->contains('internal_audit_finding_id', $finding->id));

            if ($actions->isEmpty() || $without->isNotEmpty()) {
                throw new InternalAuditException($without->isEmpty() ? 'improvement.without_actions' : 'improvement.findings_without_action', ['numbers' => $without->pluck('number')->implode(', ')]);
            }

            $plan->update(['status' => ImprovementPlanStatus::Submitted, 'return_reason' => '', 'opinion' => null, 'opinion_by' => null, 'opinion_at' => null]);
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function giveOpinion(ImprovementPlan $plan, string $opinion): void
    {
        $this->assertAudits();
        DB::transaction(fn () => $this->locked($plan, ImprovementPlanStatus::Submitted)->update(['opinion' => $opinion, 'opinion_by' => $this->access->userId, 'opinion_at' => now()]));
    }

    /**
     * Returns it for its unit to change what the committee asked.
     *
     * @throws InternalAuditException
     */
    public function sendBack(ImprovementPlan $plan, string $reason): void
    {
        $this->access->assertDirects();
        DB::transaction(fn () => $this->locked($plan, ImprovementPlanStatus::Submitted)->update(['status' => ImprovementPlanStatus::Draft, 'return_reason' => $reason]));
    }

    /**
     * Writes the approval of the committee.
     *
     * @throws InternalAuditException
     */
    public function approve(ImprovementPlan $plan, string $record, string $day): void
    {
        $this->access->assertDirects();
        DB::transaction(function () use ($plan, $record, $day): void {
            $plan = $this->locked($plan, ImprovementPlanStatus::Submitted);

            if ($day > ArchiveClock::today()) {
                throw new InternalAuditException('future_day');
            }

            if (blank($plan->opinion)) {
                throw new InternalAuditException('improvement.without_opinion');
            }

            $plan->update(['status' => ImprovementPlanStatus::Approved, 'approval_record' => $record, 'approved_on' => $day]);
        });
    }

    /** Whether the user writes the plan: its unit, or internal control when it did not come from its own audit. */
    public static function formulates(InternalAuditAccess $access, ImprovementPlan $plan): bool
    {
        return ($access->responds && $access->isAny($plan->responsible_identification, $plan->delegate_identification))
            || ($plan->source !== ImprovementSource::InternalAudit && ($access->directs || $access->audits));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function create(array $values): ImprovementPlan
    {
        $year = (int) substr(ArchiveClock::today(), 0, 4);
        $sequence = (int) ImprovementPlan::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;

        return ImprovementPlan::create([...$values, 'year' => $year, 'sequence' => $sequence, 'number' => sprintf('PM-%d-%03d', $year, $sequence), 'created_by' => $this->access->userId]);
    }

    /**
     * @return Collection<int, AuditFinding>
     */
    private function confirmed(ImprovementPlan $plan): Collection
    {
        return $plan->internal_audit_id === null ? collect() : AuditFinding::query()->where('internal_audit_id', $plan->internal_audit_id)->where('status', FindingStatus::Confirmed)->orderBy('number')->get()->toBase();
    }

    /**
     * @template T
     *
     * @param  Closure(ImprovementPlan): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    private function formulating(ImprovementPlan $plan, Closure $write): mixed
    {
        return DB::transaction(function () use ($plan, $write): mixed {
            $plan = $this->locked($plan, ImprovementPlanStatus::Draft);

            if (! self::formulates($this->access, $plan)) {
                throw new InternalAuditException('improvement.only_unit');
            }

            return $write($plan);
        });
    }

    /**
     * @throws InternalAuditException
     */
    private function locked(ImprovementPlan $plan, ImprovementPlanStatus $status): ImprovementPlan
    {
        $plan = ImprovementPlan::query()->lockForUpdate()->findOrFail($plan->id);

        return $plan->status === $status ? $plan : throw new InternalAuditException('improvement.wrong_step', ['status' => mb_strtolower($plan->status->label())]);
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
}

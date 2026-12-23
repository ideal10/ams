<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Exceptions\TranslatableException;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Mipg\InternalAudit\ActivityKind;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditMember;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\OrganizationNames;
use Illuminate\Support\Facades\DB;

/**
 * Takes an audit from the plan to its execution: who does it, what it covers,
 * the letters and the approval of its work programme.
 *
 * @phpstan-type Planning array{title: string, auditee: string, delegate: string, objective: string, scope: string, criteria: string, understanding: string, period_from: string|null, period_until: string|null, starts_on: string, ends_on: string, opening_on: string|null, control_threshold: int}
 */
class InternalAuditWriter
{
    public function __construct(private InternalAuditAccess $access, private AuditLock $lock, private OrganizationNames $names) {}

    /**
     * Opens the audit of an activity of an approved plan.
     *
     * @param  list<string>  $team  ids of the users, the first one leads it
     *
     * @throws InternalAuditException
     */
    public function open(string $activityId, array $team): InternalAudit
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($activityId, $team): InternalAudit {
            $activity = AuditPlanActivity::query()->with(['plan', 'unit.process'])->lockForUpdate()->findOrFail($activityId);

            if ($activity->kind !== ActivityKind::Audit || ! $activity->plan->isApproved() || $activity->isCancelled() || $activity->hasAudit()) {
                throw new InternalAuditException('audit.not_plannable');
            }

            $year = $activity->plan->year;
            $sequence = (int) InternalAudit::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;
            $unit = $activity->unit->identity();
            $audit = InternalAudit::create([
                'year' => $year, 'sequence' => $sequence, 'number' => sprintf('%d-%03d', $year, $sequence), 'internal_audit_plan_activity_id' => $activity->id, 'internal_audit_unit_id' => $activity->internal_audit_unit_id,
                'title' => $activity->name, 'unit_name' => $unit['name'], 'dependency_name' => $unit['dependency_name'], 'auditee_identification' => $unit['owner_identification'], 'auditee_name' => $unit['owner_name'],
                'starts_on' => $activity->starts_on->toDateString(), 'ends_on' => $activity->ends_on->toDateString(), 'created_by' => $this->access->userId,
            ]);
            $this->assign($audit, $team);

            return $audit;
        });
    }

    /**
     * @param  Planning  $data
     *
     * @throws TranslatableException
     */
    public function plan(InternalAudit $audit, array $data): void
    {
        $this->lock->team($audit, [AuditStatus::Planning], function (InternalAudit $audit) use ($data): void {
            if ($data['ends_on'] < $data['starts_on'] || ($data['period_from'] !== null && $data['period_until'] !== null && $data['period_until'] < $data['period_from'])) {
                throw new InternalAuditException('audit.dates');
            }

            if ($data['auditee'] !== '' && $data['auditee'] === $data['delegate']) {
                throw new InternalAuditException('audit.same_delegate');
            }

            $audit->fill([
                ...array_diff_key($data, ['auditee' => true, 'delegate' => true]),
                'auditee_identification' => $data['auditee'], 'auditee_name' => $this->names->person($data['auditee'], $audit->auditee_identification, $audit->auditee_name),
                'delegate_identification' => $data['delegate'], 'delegate_name' => $this->names->person($data['delegate'], $audit->delegate_identification, $audit->delegate_name),
            ]);

            // The letters say these things: changed, they are signed again.
            if ($audit->isDirty(['title', 'auditee_identification', 'objective', 'scope', 'criteria', 'period_from', 'period_until', 'starts_on', 'ends_on'])) {
                $audit->fill(['commitment_signed_by' => null, 'commitment_signed_at' => null, 'representation_signed_by' => null, 'representation_signed_at' => null]);
            }

            $audit->save();
        });
    }

    /**
     * Changes the team. Who has work in the audit stays in it.
     *
     * @param  list<string>  $team  ids of the users, the first one leads it
     *
     * @throws InternalAuditException
     */
    public function setTeam(InternalAudit $audit, array $team): void
    {
        $this->lock->head($audit, [AuditStatus::Planning, AuditStatus::Execution, AuditStatus::Communication], function (InternalAudit $audit) use ($team): void {
            if ($audit->tests()->whereNotIn('assigned_to', $team)->exists()) {
                throw new InternalAuditException('audit.member_with_work');
            }

            $this->assign($audit, $team);
        });
    }

    /**
     * An auditor says whether something compromises their independence.
     *
     * @param  string  $conflict  '' for none
     *
     * @throws InternalAuditException
     */
    public function declare(InternalAudit $audit, string $conflict): void
    {
        $this->lock->team($audit, [AuditStatus::Planning, AuditStatus::Execution, AuditStatus::Communication], function (InternalAudit $audit) use ($conflict): void {
            $member = $audit->members()->where('office_user_id', $this->access->userId)->first() ?? throw new InternalAuditException('audit.not_a_member');
            $member->update(['declared_at' => now(), 'conflict' => $conflict]);
        });
    }

    /**
     * The commitment letter: internal control accepts what it will do.
     *
     * @throws InternalAuditException
     */
    public function signCommitment(InternalAudit $audit): void
    {
        $this->lock->head($audit, [AuditStatus::Planning], function (InternalAudit $audit): void {
            $this->assertDescribed($audit);
            $audit->update(['commitment_signed_by' => $this->access->userId, 'commitment_signed_at' => now()]);
        });
    }

    /**
     * The representation letter: who is audited answers for what they hand over.
     *
     * @throws InternalAuditException
     */
    public function signRepresentation(InternalAudit $audit): void
    {
        $this->lock->auditee($audit, [AuditStatus::Planning, AuditStatus::Execution], function (InternalAudit $audit): void {
            if (! $this->access->isAny($audit->auditee_identification)) {
                throw new InternalAuditException('audit.delegate_does_not_sign');
            }

            $this->assertDescribed($audit);
            $audit->update(['representation_signed_by' => $this->access->userId, 'representation_signed_at' => now()]);
        });
    }

    /**
     * What could not be examined. The legal representative and the committee
     * must know it, and the report says it.
     *
     * @throws InternalAuditException
     */
    public function limitScope(InternalAudit $audit, string $limitation): void
    {
        $this->lock->team($audit, [AuditStatus::Planning, AuditStatus::Execution, AuditStatus::Communication], fn (InternalAudit $audit) => $audit->update(['scope_limitation' => $limitation === '' ? null : $limitation]));
    }

    /**
     * Approves the work programme, and the execution begins.
     *
     * @throws InternalAuditException
     */
    public function approveProgramme(InternalAudit $audit): void
    {
        $this->lock->head($audit, [AuditStatus::Planning], function (InternalAudit $audit): void {
            $this->assertDescribed($audit);

            if ($audit->tests()->doesntExist()) {
                throw new InternalAuditException('audit.without_tests');
            }

            if ($audit->members()->whereNull('declared_at')->exists()) {
                throw new InternalAuditException('audit.undeclared_conflicts');
            }

            if ($audit->commitment_signed_at === null) {
                throw new InternalAuditException('audit.without_commitment');
            }

            if ($audit->representation_signed_at === null && blank($audit->scope_limitation)) {
                throw new InternalAuditException('audit.without_representation');
            }

            $audit->update(['status' => AuditStatus::Execution, 'programme_approved_by' => $this->access->userId, 'programme_approved_at' => now()]);
        });
    }

    /**
     * Gives it up. Its activity can be audited again.
     *
     * @throws InternalAuditException
     */
    public function annul(InternalAudit $audit, string $reason): void
    {
        $this->lock->head($audit, [AuditStatus::Planning, AuditStatus::Execution, AuditStatus::Communication], function (InternalAudit $audit) use ($reason): void {
            if ($audit->improvementPlan()->exists()) {
                throw new InternalAuditException('audit.with_plan');
            }

            $audit->update(['status' => AuditStatus::Annulled, 'annulment_reason' => $reason]);
        });
    }

    /**
     * Those who may be in a team: whoever has the permission to audit.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function auditors(): array
    {
        return OfficeUser::permission(Permission::InternalAuditAudit->value)->orderBy('name')->get()->map(fn (OfficeUser $user): array => ['id' => $user->id, 'name' => $user->name])->all();
    }

    /**
     * @param  list<string>  $team
     *
     * @throws InternalAuditException
     */
    private function assign(InternalAudit $audit, array $team): void
    {
        $team = array_values(array_unique($team));
        $known = $audit->members()->lockForUpdate()->get()->keyBy('office_user_id');
        $allowed = [...array_column(self::auditors(), 'id'), ...$known->keys()->all()];

        if ($team === [] || array_diff($team, $allowed) !== []) {
            throw new InternalAuditException('audit.team');
        }

        // Nobody audits what they answer for.
        if (OfficeUser::query()->whereIn('id', $team)->where('identification_number', $audit->auditee_identification)->where('identification_number', '!=', '')->exists()) {
            throw new InternalAuditException('audit.auditee_in_team');
        }

        foreach ($team as $position => $userId) {
            ($known[$userId] ?? new AuditMember(['internal_audit_id' => $audit->id, 'office_user_id' => $userId]))->fill(['is_lead' => $position === 0])->save();
        }

        $known->except($team)->each(fn (AuditMember $member) => $member->delete());
    }

    /**
     * @throws InternalAuditException
     */
    private function assertDescribed(InternalAudit $audit): void
    {
        if (blank($audit->objective) || blank($audit->scope) || blank($audit->criteria) || $audit->auditee_identification === '') {
            throw new InternalAuditException('audit.undescribed');
        }
    }
}

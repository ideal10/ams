<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ActivityKind;
use App\Office\Enums\Mipg\InternalAudit\PlanStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\AuditPlanRating;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Writes the annual audit plans. Only the head of internal control does it.
 * Once the committee approved a plan its priorities and its capacity do not
 * change, and each change of an activity says why and waits for the
 * committee; the activity may begin meanwhile.
 *
 * @phpstan-type Criterion array{key: string, name: string, weight: int}
 * @phpstan-type Activity array{kind: string, unit: int|null, name: string, responsible: string, starts_on: string, ends_on: string, auditor_days: int, reason: string}
 */
class AuditPlanWriter
{
    public function __construct(private InternalAuditAccess $access) {}

    /**
     * Starts the plan of a year with the criteria and the days of the last one.
     *
     * @throws InternalAuditException
     */
    public function create(int $year): AuditPlan
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($year): AuditPlan {
            $plans = AuditPlan::query()->orderByDesc('year')->lockForUpdate()->get();

            if ($plans->contains('year', $year)) {
                throw new InternalAuditException('plan.repeated', ['year' => $year]);
            }

            $last = $plans->first();

            return AuditPlan::create([
                'year' => $year, 'objective' => $last->objective ?? PlanDefaults::OBJECTIVE, 'scope' => $last->scope ?? PlanDefaults::SCOPE, 'criteria' => $last->criteria ?? PlanDefaults::CRITERIA,
                'auditors' => $last->auditors ?? 1, 'business_days' => PlanDefaults::businessDays($year), 'deductions' => $last->deductions ?? array_map(fn (array $deduction): int => $deduction[1], PlanDefaults::DEDUCTIONS),
            ]);
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function describe(AuditPlan $plan, string $objective, string $scope): void
    {
        $this->draft($plan, fn (AuditPlan $plan) => $plan->update(['objective' => $objective, 'scope' => $scope]));
    }

    /**
     * Saves the criteria and how each unit is rated.
     *
     * @param  list<Criterion>  $criteria
     * @param  array<string, array<string, int|null>>  $scores  unit id => criterion key => 1 to 5
     *
     * @throws InternalAuditException
     */
    public function prioritize(AuditPlan $plan, array $criteria, array $scores): void
    {
        $this->draft($plan, function (AuditPlan $plan) use ($criteria, $scores): void {
            if (array_sum(array_column($criteria, 'weight')) !== 100) {
                throw new InternalAuditException('plan.weights');
            }

            if (count(array_unique(array_column($criteria, 'key'))) !== count($criteria)) {
                throw new InternalAuditException('plan.repeated_criteria');
            }

            $plan->fill(['criteria' => $criteria]);
            $changes = $this->rate($plan, $scores);

            if ($changes !== []) {
                $plan->addAuditChanges(['ratings' => ['old' => array_map(fn (array $change): ?string => $change[0], $changes), 'new' => array_map(fn (array $change): ?string => $change[1], $changes)]]);
            }

            $plan->save();
            $plan->flushAuditChanges();
        });
    }

    /**
     * @param  array<string, int>  $deductions  by the keys of PlanDefaults::DEDUCTIONS
     *
     * @throws InternalAuditException
     */
    public function setCapacity(AuditPlan $plan, int $auditors, int $businessDays, array $deductions, string $deficitNote): void
    {
        $this->draft($plan, fn (AuditPlan $plan) => $plan->update([
            'auditors' => $auditors, 'business_days' => $businessDays, 'deficit_note' => $deficitNote,
            'deductions' => array_replace(array_fill_keys(array_keys(PlanDefaults::DEDUCTIONS), 0), array_intersect_key($deductions, PlanDefaults::DEDUCTIONS)),
        ]));
    }

    /**
     * Adds an activity, or changes the one given.
     *
     * @param  Activity  $data
     *
     * @throws InternalAuditException
     */
    public function saveActivity(AuditPlan $plan, ?AuditPlanActivity $activity, array $data): AuditPlanActivity
    {
        return $this->locked($plan, function (AuditPlan $plan) use ($activity, $data): AuditPlanActivity {
            $activity = $activity === null
                ? new AuditPlanActivity(['internal_audit_plan_id' => $plan->id, 'number' => (int) $plan->activities()->max('number') + 1])
                : $this->activity($plan, $activity);
            $kind = ActivityKind::from($data['kind']);
            $unit = $data['unit'] === null ? null : AuditUnit::query()->with('process')->where('number', $data['unit'])->first();

            if ($kind === ActivityKind::Audit && $unit === null) {
                throw new InternalAuditException('plan.audit_without_unit');
            }

            if ($unit !== null && $unit->id !== $activity->internal_audit_unit_id && ! $unit->isAuditable()) {
                throw new InternalAuditException('plan.inactive_unit');
            }

            if ($data['ends_on'] < $data['starts_on'] || (int) substr($data['starts_on'], 0, 4) !== $plan->year) {
                throw new InternalAuditException('plan.activity_dates', ['year' => $plan->year]);
            }

            $this->assertOpen($activity);

            if ($activity->exists && ($kind !== $activity->kind || $unit?->id !== $activity->internal_audit_unit_id) && $activity->hasAudit()) {
                throw new InternalAuditException('plan.activity_has_audit');
            }

            $activity->fill([
                'kind' => $kind, 'internal_audit_unit_id' => $unit?->id, 'name' => $data['name'] !== '' ? $data['name'] : $kind->label().' a '.$unit?->identity()['name'],
                'responsible' => $data['responsible'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'auditor_days' => $data['auditor_days'],
            ]);

            if ($activity->isDirty()) {
                $this->explain($plan, $activity, $data['reason']);
            }

            $activity->save();

            return $activity;
        });
    }

    /**
     * Takes an activity out: from a draft it is deleted, and in an approved
     * plan it stays cancelled.
     *
     * @throws InternalAuditException
     */
    public function removeActivity(AuditPlan $plan, AuditPlanActivity $activity, string $reason): void
    {
        $this->locked($plan, function (AuditPlan $plan) use ($activity, $reason): void {
            $activity = $this->activity($plan, $activity);
            $this->assertOpen($activity);

            if ($activity->hasAudit()) {
                throw new InternalAuditException('plan.activity_has_audit');
            }

            if (! $plan->isApproved()) {
                $activity->delete();

                return;
            }

            $this->explain($plan, $activity, $reason);
            $activity->update(['cancelled_reason' => $reason]);
        });
    }

    /**
     * Records that an activity that is not an audit was done.
     *
     * @param  string  $day  Y-m-d
     *
     * @throws InternalAuditException
     */
    public function finishActivity(AuditPlan $plan, AuditPlanActivity $activity, string $day, string $result): void
    {
        $this->locked($plan, function (AuditPlan $plan) use ($activity, $day, $result): void {
            $activity = $this->activity($plan, $activity);

            if (! $plan->isApproved()) {
                throw new InternalAuditException('plan.not_approved');
            }

            if ($activity->kind === ActivityKind::Audit) {
                throw new InternalAuditException('plan.audit_has_record');
            }

            if ($activity->isCancelled()) {
                throw new InternalAuditException('plan.activity_closed');
            }

            if ($day > ArchiveClock::today() || $day < $activity->starts_on->toDateString()) {
                throw new InternalAuditException('plan.done_day');
            }

            $activity->update(['done_on' => $day, 'result' => $result]);
        });
    }

    /**
     * The record of the committee that approves the plan. The units are kept
     * as they are that day.
     *
     * @param  string  $day  Y-m-d, of the record
     *
     * @throws InternalAuditException
     */
    public function approve(AuditPlan $plan, string $record, string $day): void
    {
        $this->draft($plan, function (AuditPlan $plan) use ($record, $day): void {
            if ($day > ArchiveClock::today()) {
                throw new InternalAuditException('future_day');
            }

            if ($plan->activities()->doesntExist()) {
                throw new InternalAuditException('plan.empty');
            }

            if (PlanCapacity::of($plan)->balance < 0 && $plan->deficit_note === '') {
                throw new InternalAuditException('plan.unexplained_deficit');
            }

            $this->rate($plan, $plan->ratings->mapWithKeys(fn (AuditPlanRating $rating): array => [$rating->internal_audit_unit_id => $rating->scores])->all());
            $plan->update(['status' => PlanStatus::Approved, 'approval_record' => $record, 'approved_on' => $day]);
        });
    }

    /**
     * The record of the committee that approves the changes made since.
     *
     * @param  string  $day  Y-m-d, of the record
     *
     * @throws InternalAuditException
     */
    public function approveChanges(AuditPlan $plan, string $record, string $day): void
    {
        $this->locked($plan, function (AuditPlan $plan) use ($record, $day): void {
            if ($day > ArchiveClock::today() || ($plan->approved_on !== null && $day < $plan->approved_on->toDateString())) {
                throw new InternalAuditException('plan.change_day');
            }

            $pending = $plan->activities()->where('is_change_pending', true)->lockForUpdate()->get();

            if ($pending->isEmpty()) {
                throw new InternalAuditException('plan.no_changes');
            }

            $pending->each(fn (AuditPlanActivity $activity) => $activity->update(['is_change_pending' => false, 'change_record' => $record, 'change_approved_on' => $day]));
        });
    }

    /**
     * Rates every unit that can be audited, and forgets the ones that no longer can.
     *
     * @param  array<string, array<string, int|null>>  $scores
     * @return array<string, array{0: string|null, 1: string|null}> unit name => its criticality before and after, of the ones that changed
     */
    private function rate(AuditPlan $plan, array $scores): array
    {
        $known = $plan->ratings()->lockForUpdate()->get()->keyBy('internal_audit_unit_id');
        $units = AuditUnit::query()->with('process')->orderBy('number')->get()->filter(fn (AuditUnit $unit): bool => $unit->isAuditable());
        $weights = array_column($plan->criteria, 'weight', 'key');
        $changes = [];

        foreach ($units as $unit) {
            $rating = $known[$unit->id] ?? new AuditPlanRating(['internal_audit_plan_id' => $plan->id, 'internal_audit_unit_id' => $unit->id]);
            $given = array_map(intval(...), array_filter(array_intersect_key($scores[$unit->id] ?? $rating->scores ?? [], $weights)));
            $before = $rating->criticality;
            $rating->fill([
                'unit_name' => $unit->identity()['name'], 'legal_basis' => $unit->legal_basis, 'last_audited_on' => $unit->last_audited_on?->toDateString(), 'scores' => $given,
                'criticality' => count($given) < count($weights) ? null : array_sum(array_map(fn (string $key): int => $given[$key] * $weights[$key], array_keys($weights))) / 100,
            ])->save();

            if ($rating->criticality !== $before) {
                $changes[$rating->unit_name] = [$before, $rating->criticality];
            }
        }

        $plan->ratings()->whereNotIn('internal_audit_unit_id', $units->modelKeys())->delete();
        $plan->unsetRelation('ratings');

        return $changes;
    }

    /**
     * A change of an approved plan says why and waits for the committee.
     *
     * @throws InternalAuditException
     */
    private function explain(AuditPlan $plan, AuditPlanActivity $activity, string $reason): void
    {
        if (! $plan->isApproved()) {
            return;
        }

        if (trim($reason) === '') {
            throw new InternalAuditException('plan.unexplained_change');
        }

        $activity->fill(['change_reason' => $reason, 'is_change_pending' => true, 'change_record' => '', 'change_approved_on' => null]);
    }

    /**
     * @throws InternalAuditException
     */
    private function assertOpen(AuditPlanActivity $activity): void
    {
        if ($activity->isCancelled() || $activity->done_on !== null) {
            throw new InternalAuditException('plan.activity_closed');
        }
    }

    private function activity(AuditPlan $plan, AuditPlanActivity $activity): AuditPlanActivity
    {
        /** @var AuditPlanActivity $locked */
        $locked = $plan->activities()->lockForUpdate()->findOrFail($activity->id);

        return $locked;
    }

    /**
     * @param  Closure(AuditPlan): mixed  $write
     *
     * @throws InternalAuditException
     */
    private function draft(AuditPlan $plan, Closure $write): void
    {
        $this->locked($plan, function (AuditPlan $plan) use ($write): void {
            if ($plan->isApproved()) {
                throw new InternalAuditException('plan.approved');
            }

            $write($plan);
        });
    }

    /**
     * @template T
     *
     * @param  Closure(AuditPlan): T  $write
     * @return T
     *
     * @throws InternalAuditException
     */
    private function locked(AuditPlan $plan, Closure $write): mixed
    {
        $this->access->assertDirects();

        return DB::transaction(fn (): mixed => $write(AuditPlan::query()->lockForUpdate()->findOrFail($plan->id)));
    }
}

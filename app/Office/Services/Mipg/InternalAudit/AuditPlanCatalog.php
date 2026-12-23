<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\Criticality;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\AuditPlanRating;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Illuminate\Support\Collection;

/**
 * The annual audit plans.
 */
class AuditPlanCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return AuditPlan::query()->with('activities')->orderByDesc('year')->get()->map(fn (AuditPlan $plan): array => [
            ...self::row($plan),
            'activities_count' => $plan->activities->reject(fn (AuditPlanActivity $activity): bool => $activity->isCancelled())->count(),
            'finished_count' => $plan->activities->whereNotNull('done_on')->count(),
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(AuditPlan $plan): array
    {
        $plan->load(['activities.unit.process', 'ratings.unit']);
        $ratings = $this->ratings($plan);
        $covered = $plan->activities->reject(fn (AuditPlanActivity $activity): bool => $activity->isCancelled())->pluck('internal_audit_unit_id')->filter()->unique()->all();
        $ratings = array_map(fn (array $rating): array => [...$rating, 'is_planned' => in_array($rating['unit_id'], $covered, true)], $ratings);

        return [
            ...self::row($plan),
            ...$plan->only(['objective', 'scope', 'criteria', 'auditors', 'business_days', 'deductions', 'deficit_note']),
            'ratings' => $ratings,
            'activities' => $plan->activities->map(self::activity(...))->values()->all(),
            'capacity' => get_object_vars(PlanCapacity::of($plan)),
            'warnings' => $this->warnings($plan, $ratings),
        ];
    }

    /**
     * How each unit was rated: the ones of an approved plan as they were, and
     * those of a draft with the universe of today.
     *
     * @return list<array<string, mixed>>
     */
    private function ratings(AuditPlan $plan): array
    {
        $ratings = $plan->ratings;

        if (! $plan->isApproved()) {
            $known = $ratings->keyBy('internal_audit_unit_id');
            $ratings = AuditUnit::query()->with('process')->get()->filter(fn (AuditUnit $unit): bool => $unit->isAuditable())
                ->map(fn (AuditUnit $unit): AuditPlanRating => (new AuditPlanRating)->forceFill([
                    'internal_audit_unit_id' => $unit->id, 'unit_name' => $unit->identity()['name'], 'legal_basis' => $unit->legal_basis, 'last_audited_on' => $unit->last_audited_on?->toDateString(),
                    'scores' => $known[$unit->id]->scores ?? [], 'criticality' => $known[$unit->id]->criticality ?? null,
                ])->setRelation('unit', $unit));
        }

        // First what a rule orders, then the most critical.
        return Collection::make($ratings)->sortBy([
            fn (AuditPlanRating $a, AuditPlanRating $b): int => [$b->legal_basis !== '', (float) ($b->criticality ?? -1), $a->unit->number] <=> [$a->legal_basis !== '', (float) ($a->criticality ?? -1), $b->unit->number],
        ])->map(function (AuditPlanRating $rating) use ($plan): array {
            $level = $rating->criticality === null ? null : Criticality::of((float) $rating->criticality);
            $last = $rating->last_audited_on?->year;

            return [
                'unit_id' => $rating->internal_audit_unit_id, 'unit' => $rating->unit->number, 'name' => $rating->unit_name, 'legal_basis' => $rating->legal_basis,
                'last_audited_on' => $rating->last_audited_on?->toDateString(), 'scores' => (object) $rating->scores, 'criticality' => $rating->criticality,
                'level' => $level?->value, 'level_label' => $level?->label() ?? '', 'years' => $level?->years(),
                // Whether it is its turn this year.
                'is_due' => $rating->legal_basis !== '' || ($level !== null && ($last === null || $last + $level->years() <= $plan->year)),
            ];
        })->values()->all();
    }

    /**
     * What the plan is short of. None of it stops the approval.
     *
     * @param  list<array<string, mixed>>  $ratings
     * @return list<string>
     */
    private function warnings(AuditPlan $plan, array $ratings): array
    {
        $names = fn (callable $filter): string => implode(', ', array_column(array_filter($ratings, $filter), 'name'));
        $ordered = $names(fn (array $rating): bool => $rating['legal_basis'] !== '' && ! $rating['is_planned']);
        $due = $names(fn (array $rating): bool => $rating['legal_basis'] === '' && $rating['is_due'] && ! $rating['is_planned']);
        $capacity = PlanCapacity::of($plan);
        $limit = "{$plan->year}-01-31";
        $isLate = $plan->isApproved() ? $plan->approved_on->toDateString() > $limit : ArchiveClock::today() > $limit;

        return array_values(array_filter([
            $isLate ? ($plan->isApproved() ? 'Se aprobó después del 31 de enero.' : 'El plan se debía aprobar a más tardar el 31 de enero.') : '',
            $ordered !== '' ? "Una norma obliga a auditar y no están en el plan: {$ordered}." : '',
            $due !== '' ? "Les toca este año por su criticidad y no están en el plan: {$due}." : '',
            $capacity->balance < 0 ? 'Faltan '.abs($capacity->balance).' días de auditor para cumplir el plan.' : '',
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public static function activity(AuditPlanActivity $activity): array
    {
        $today = ArchiveClock::today();
        [$state, $label] = match (true) {
            $activity->isCancelled() => ['cancelled', 'Cancelada'],
            $activity->done_on !== null => ['done', 'Cumplida'],
            $activity->ends_on->toDateString() < $today => ['overdue', 'Vencida'],
            $activity->starts_on->toDateString() <= $today => ['running', 'En curso'],
            default => ['planned', 'Programada'],
        };

        return [
            ...$activity->only(['id', 'number', 'name', 'responsible', 'auditor_days', 'result', 'cancelled_reason', 'change_reason', 'is_change_pending', 'change_record']),
            'kind' => $activity->kind->value, 'kind_label' => $activity->kind->label(), 'unit' => $activity->unit?->number, 'unit_name' => $activity->unit?->identity()['name'] ?? '',
            'starts_on' => $activity->starts_on->toDateString(), 'ends_on' => $activity->ends_on->toDateString(), 'done_on' => $activity->done_on?->toDateString(),
            'change_approved_on' => $activity->change_approved_on?->toDateString(), 'state' => $state, 'state_label' => $label,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(AuditPlan $plan): array
    {
        return [
            ...$plan->only(['id', 'year', 'approval_record']), 'status' => $plan->status->value, 'status_label' => $plan->status->label(), 'approved_on' => $plan->approved_on?->toDateString(),
            'pending_changes' => $plan->activities->where('is_change_pending', true)->count(),
        ];
    }
}

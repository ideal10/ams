<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ActivityKind;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\PlanStatus;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditMember;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\AuditRisk;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * The audits as internal control sees them, and as who is audited does.
 */
class InternalAuditCatalog
{
    private const int PER_PAGE = 50;

    public function __construct(private InternalAuditAccess $access) {}

    /**
     * @param  array{search: string, status: string, year: string, mine: string}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(array $filters, int $page): array
    {
        $status = AuditStatus::tryFrom($filters['status']);
        $audits = InternalAudit::query()->with('members.user')
            ->when($filters['search'] !== '', fn (Builder $found): Builder => $found->where(fn (Builder $any): Builder => $any->whereAny(['number', 'title', 'unit_name', 'auditee_name'], 'like', '%'.addcslashes($filters['search'], '%_\\').'%')))
            ->when($status, fn (Builder $found): Builder => $found->where('status', $status))
            ->when($filters['year'] !== '', fn (Builder $found): Builder => $found->where('year', (int) $filters['year']))
            ->when($filters['mine'] !== '', fn (Builder $found): Builder => $found->whereHas('members', fn (Builder $members): Builder => $members->where('office_user_id', $this->access->userId)))
            ->orderByDesc('year')->orderByDesc('sequence')->paginate(self::PER_PAGE, page: max(1, $page));

        return ['rows' => $audits->getCollection()->map(self::row(...))->values()->all(), 'total' => $audits->total(), 'page' => $audits->currentPage(), 'pages' => $audits->lastPage()];
    }

    /**
     * The audits of the approved plans that nobody opened yet.
     *
     * @return list<array{id: string, year: int, name: string, unit_name: string, owner_name: string, starts_on: string, ends_on: string}>
     */
    public function plannable(): array
    {
        return AuditPlanActivity::query()->with(['plan', 'unit.process'])->where('kind', ActivityKind::Audit)->where('cancelled_reason', '')
            ->whereHas('plan', fn (Builder $plan): Builder => $plan->where('status', PlanStatus::Approved))
            ->whereDoesntHave('audits', fn (Builder $audits): Builder => $audits->where('status', '!=', AuditStatus::Annulled))
            ->orderBy('starts_on')->get()->map(fn (AuditPlanActivity $activity): array => [
                'id' => $activity->id, 'year' => $activity->plan->year, 'name' => $activity->name, 'unit_name' => $activity->unit->identity()['name'], 'owner_name' => $activity->unit->identity()['owner_name'],
                'starts_on' => $activity->starts_on->toDateString(), 'ends_on' => $activity->ends_on->toDateString(),
            ])->all();
    }

    /**
     * Everything of an audit, for internal control.
     *
     * @return array<string, mixed>
     */
    public function detail(InternalAudit $audit): array
    {
        $audit->load(['members.user', 'risks', 'tests.risk', 'tests.assignee', 'tests.finisher', 'tests.reviewer', 'tests.documents.uploader', 'requests.requester', 'requests.answerer', 'requests.documents.uploader', 'documents.uploader', 'findings.test', 'findings.responder', 'findings.decider', 'findings.documents.uploader', 'reports.issuer', 'commitmentSigner', 'representationSigner', 'programmeApprover']);

        return [
            ...self::summary($audit),
            ...$audit->only(['delegate_identification', 'delegate_name', 'understanding', 'control_threshold', 'annulment_reason']),
            'programme_approved_by' => $audit->programmeApprover->name ?? '',
            'programme_approved_at' => ArchiveClock::moment($audit->programme_approved_at),
            'members' => $audit->members->map(fn (AuditMember $member): array => [
                'id' => $member->office_user_id, 'name' => $member->user->name, 'is_lead' => $member->is_lead, 'declared_at' => ArchiveClock::moment($member->declared_at), 'conflict' => $member->conflict,
            ])->all(),
            'risks' => $audit->risks->map(fn (AuditRisk $risk): array => [
                ...$risk->only(['id', 'number', 'description', 'probability', 'impact', 'control', 'design_rating']), 'design' => (object) ($risk->design ?? []),
                'is_testable' => $risk->control !== '' && $risk->design_rating >= $audit->control_threshold,
            ])->all(),
            'tests' => $audit->tests->map(self::test(...))->all(),
            'requests' => $audit->requests->map(self::request(...))->all(),
            'findings' => $audit->findings->map(self::finding(...))->all(),
            'reports' => $audit->reports->map(AuditReportContent::row(...))->all(),
            'documents' => $audit->documents->map(InternalAuditFiles::row(...))->all(),
        ];
    }

    /**
     * What both sides see of an audit: its planning and its letters.
     *
     * @return array<string, mixed>
     */
    public static function summary(InternalAudit $audit): array
    {
        return [
            ...self::row($audit),
            ...$audit->only(['auditee_identification', 'objective', 'scope', 'criteria', 'scope_limitation']),
            'period_from' => $audit->period_from?->toDateString(),
            'period_until' => $audit->period_until?->toDateString(),
            'opening_on' => $audit->opening_on?->toDateString(),
            'improvement_plan' => $audit->improvementPlan?->number,
            'improvement_plan_status' => $audit->improvementPlan?->status->label(),
            'preliminary_on' => $audit->preliminary_on?->toDateString(),
            'answers_until' => $audit->answers_until?->toDateString(),
            'commitment_signed_by' => $audit->commitmentSigner->name ?? '',
            'commitment_signed_at' => ArchiveClock::moment($audit->commitment_signed_at),
            'representation_signed_by' => $audit->representationSigner->name ?? '',
            'representation_signed_at' => ArchiveClock::moment($audit->representation_signed_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(InternalAudit $audit): array
    {
        return [
            ...$audit->only(['id', 'number', 'title', 'unit_name', 'dependency_name', 'auditee_name']),
            'status' => $audit->status->value,
            'status_label' => $audit->status->label(),
            'starts_on' => $audit->starts_on->toDateString(),
            'ends_on' => $audit->ends_on->toDateString(),
            'is_late' => $audit->status->isActive() && $audit->ends_on->toDateString() < ArchiveClock::today(),
            'team' => $audit->members->map(fn (AuditMember $member): string => $member->user->name)->implode(', '),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function test(AuditTest $test): array
    {
        return [
            ...$test->only(['id', 'number', 'name', 'criterion', 'procedure', 'population', 'sample', 'sampling_reason', 'assigned_to', 'sources', 'details', 'conclusion', 'review_note']),
            'risk' => $test->internal_audit_risk_id, 'risk_number' => $test->risk?->number,
            'kind' => $test->kind->value, 'kind_label' => $test->kind->label(), 'sampling' => $test->sampling->value, 'sampling_label' => $test->sampling->label(),
            'assignee' => $test->assignee->name, 'due_on' => $test->due_on?->toDateString(), 'result' => $test->result->value, 'result_label' => $test->result->label(),
            'finished_by' => $test->finisher->name ?? '', 'finished_at' => ArchiveClock::moment($test->finished_at), 'reviewed_by' => $test->reviewer->name ?? '', 'reviewed_at' => ArchiveClock::moment($test->reviewed_at),
            'documents' => $test->documents->map(InternalAuditFiles::row(...))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function finding(AuditFinding $finding): array
    {
        return [
            ...$finding->only(['id', 'number', 'title', 'criterion', 'condition', 'cause', 'effect', 'recommendation', 'probability', 'impact', 'is_materialized', 'response', 'is_accepted', 'decision_reason']),
            'test' => $finding->internal_audit_test_id, 'test_number' => $finding->test?->number, 'status' => $finding->status->value, 'status_label' => $finding->status->label(),
            'criticality' => $finding->criticality->value, 'criticality_label' => $finding->criticality->label(),
            'responded_by' => $finding->responder->name ?? '', 'responded_at' => ArchiveClock::moment($finding->responded_at), 'decided_by' => $finding->decider->name ?? '', 'decided_at' => ArchiveClock::moment($finding->decided_at),
            'documents' => $finding->documents->map(InternalAuditFiles::row(...))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function request(InformationRequest $request): array
    {
        return [
            ...$request->only(['id', 'number', 'description', 'answer', 'return_reason']),
            'due_on' => $request->due_on->toDateString(), 'status' => $request->status->value, 'status_label' => $request->status->label(), 'is_pending' => $request->status->isPending(),
            'is_late' => $request->status->isPending() && $request->due_on->toDateString() < ArchiveClock::today(),
            'requested_by' => $request->requester->name, 'answered_by' => $request->answerer->name ?? '', 'answered_at' => ArchiveClock::moment($request->answered_at),
            'documents' => $request->documents->map(InternalAuditFiles::row(...))->all(),
        ];
    }
}

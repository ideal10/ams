<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ActionStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementSource;
use App\Office\Models\Mipg\InternalAudit\ActionProgress;
use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The improvement plans: all of them for internal control, and for who is
 * audited those they or their actions answer for.
 */
class ImprovementPlanCatalog
{
    public const array ALERTS = ['overdue' => 'Vencidas', 'this_month' => 'Vencen este mes', 'next_month' => 'Vencen el próximo mes', 'to_verify' => 'Por verificar', 'ineffective' => 'Inefectivas'];

    public function __construct(private InternalAuditAccess $access) {}

    /**
     * @param  array{search: string, source: string, status: string, alert: string}  $filters
     * @return list<array<string, mixed>>
     */
    public function search(array $filters): array
    {
        $source = ImprovementSource::tryFrom($filters['source']);
        $status = ImprovementPlanStatus::tryFrom($filters['status']);

        return $this->rows(ImprovementPlan::query()
            ->when($filters['search'] !== '', fn (Builder $found): Builder => $found->whereAny(['number', 'source_reference', 'unit_name', 'responsible_name'], 'like', '%'.addcslashes($filters['search'], '%_\\').'%'))
            ->when($source, fn (Builder $found): Builder => $found->where('source', $source))
            ->when($status, fn (Builder $found): Builder => $found->where('status', $status))
            ->when(isset(self::ALERTS[$filters['alert']]), fn (Builder $found): Builder => $found->whereHas('actions', fn (Builder $actions): Builder => self::alert($actions, $filters['alert']))));
    }

    /**
     * @return array<string, int> alert => how many actions
     */
    public function alerts(): array
    {
        return array_map(fn (string $alert): int => self::alert(ImprovementAction::query(), $alert)->count(), array_combine(array_keys(self::ALERTS), array_keys(self::ALERTS)));
    }

    /**
     * The plans the person signed in answers for.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(): array
    {
        return $this->rows($this->own());
    }

    /**
     * @param  bool  $isMine  as who is audited, so what is not theirs answers 404
     */
    public function find(string $number, bool $isMine): ImprovementPlan
    {
        return ($isMine ? $this->own() : ImprovementPlan::query())->where('number', $number)->firstOrFail();
    }

    /** The evidence of an action of the plan. */
    public function document(ImprovementPlan $plan, string $documentId): AuditDocument
    {
        $document = AuditDocument::query()->with('subject')->findOrFail($documentId);
        abort_unless($document->subject instanceof ActionProgress && $document->subject->action->improvement_plan_id === $plan->id, 404);

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ImprovementPlan $plan): array
    {
        $plan->load(['audit', 'opinionAuthor', 'actions.verifier', 'actions.progress.author', 'actions.progress.documents.uploader']);
        $findings = $plan->internal_audit_id === null ? collect() : AuditFinding::query()->where('internal_audit_id', $plan->internal_audit_id)->where('status', FindingStatus::Confirmed)->orderBy('number')->get();

        return [
            ...self::row($plan),
            ...$plan->only(['responsible_identification', 'delegate_identification', 'delegate_name', 'return_reason', 'opinion', 'approval_record']),
            'audit' => $plan->audit?->number,
            'formulated_on' => $plan->formulated_on->toDateString(),
            'approved_on' => $plan->approved_on?->toDateString(),
            'opinion_by' => $plan->opinionAuthor->name ?? '',
            'opinion_at' => ArchiveClock::moment($plan->opinion_at),
            'can_formulate' => $plan->status === ImprovementPlanStatus::Draft && ImprovementPlanWriter::formulates($this->access, $plan),
            'findings' => $findings->map(fn (AuditFinding $finding): array => [
                ...$finding->only(['id', 'number', 'title', 'cause', 'recommendation']), 'criticality_label' => $finding->criticality->label(), 'has_action' => $plan->actions->contains('internal_audit_finding_id', $finding->id),
            ])->all(),
            'actions' => $plan->actions->map(fn (ImprovementAction $action): array => [
                ...self::action($action), 'can_execute' => $plan->status === ImprovementPlanStatus::Approved && $action->status === ActionStatus::Open && ImprovementActionWriter::executes($this->access, $plan, $action),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function action(ImprovementAction $action): array
    {
        $isOverdue = $action->status === ActionStatus::Open && $action->ends_on->toDateString() < ArchiveClock::today();

        return [
            ...$action->only(['id', 'number', 'finding_code', 'finding_description', 'risk', 'cause', 'action', 'goal', 'indicator', 'responsible_identification', 'responsible_name', 'long_term_reason', 'change_status', 'change_action',
                'change_reason', 'change_record', 'goal_percent', 'is_recurrent', 'effectiveness', 'verification']),
            'finding' => $action->internal_audit_finding_id, 'kind' => $action->kind->value, 'kind_label' => $action->kind->label(),
            'status' => $isOverdue ? 'overdue' : $action->status->value, 'status_label' => $isOverdue ? 'Vencida' : $action->status->label(),
            ...array_map(fn ($day): ?string => $day?->toDateString(), ['starts_on' => $action->starts_on, 'ends_on' => $action->ends_on, 'done_on' => $action->done_on, 'change_ends_on' => $action->change_ends_on, 'original_ends_on' => $action->original_ends_on]),
            'percent' => $action->progress->last()->percent ?? 0,
            'verified_by' => $action->verifier->name ?? '', 'verified_at' => ArchiveClock::moment($action->verified_at),
            'progress' => $action->progress->map(fn (ActionProgress $progress): array => [
                ...$progress->only(['id', 'percent', 'description']), 'date' => $progress->date->toDateString(), 'author' => $progress->author->name, 'created_at' => ArchiveClock::moment($progress->created_at),
                'documents' => $progress->documents->map(InternalAuditFiles::row(...))->all(),
            ])->all(),
        ];
    }

    /**
     * @param  Builder<ImprovementPlan>  $plans
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $plans): array
    {
        return $plans->withCount(['actions', 'actions as verified_count' => fn (Builder $actions): Builder => $actions->whereNotNull('verified_at'), 'actions as overdue_count' => fn (Builder $actions): Builder => self::alert($actions, 'overdue')])
            ->orderByDesc('year')->orderByDesc('sequence')->get()->map(self::row(...))->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(ImprovementPlan $plan): array
    {
        return [
            ...$plan->only(['id', 'number', 'source_reference', 'unit_name', 'responsible_name']), 'source' => $plan->source->value, 'source_label' => $plan->source->label(), 'status' => $plan->status->value, 'status_label' => $plan->status->label(),
            'actions_count' => (int) $plan->getAttribute('actions_count'), 'verified_count' => (int) $plan->getAttribute('verified_count'), 'overdue_count' => (int) $plan->getAttribute('overdue_count'),
        ];
    }

    /**
     * @param  Builder<ImprovementAction>  $actions
     * @return Builder<ImprovementAction>
     */
    private static function alert(Builder $actions, string $alert): Builder
    {
        $today = CarbonImmutable::parse(ArchiveClock::today());
        $actions->whereHas('plan', fn (Builder $plan): Builder => $plan->whereIn('status', [ImprovementPlanStatus::Approved, ImprovementPlanStatus::Closed]));

        return match ($alert) {
            'overdue' => $actions->where('status', ActionStatus::Open)->where('ends_on', '<', $today->toDateString()),
            'this_month' => $actions->where('status', ActionStatus::Open)->whereBetween('ends_on', [$today->toDateString(), $today->endOfMonth()->toDateString()]),
            'next_month' => $actions->where('status', ActionStatus::Open)->whereBetween('ends_on', [$today->startOfMonth()->addMonth()->toDateString(), $today->startOfMonth()->addMonth()->endOfMonth()->toDateString()]),
            'to_verify' => $actions->where('status', ActionStatus::Reported),
            default => $actions->where('status', ActionStatus::Ineffective),
        };
    }

    /**
     * @return Builder<ImprovementPlan>
     */
    private function own(): Builder
    {
        $document = $this->access->document;

        return ImprovementPlan::query()->when($this->access->responds && $document !== '',
            fn (Builder $own): Builder => $own->where(fn (Builder $any): Builder => $any->where('responsible_identification', $document)->orWhere('delegate_identification', $document)
                // Who only carries out an action sees the plan once it is approved.
                ->orWhere(fn (Builder $executed): Builder => $executed->whereIn('status', [ImprovementPlanStatus::Approved, ImprovementPlanStatus::Closed])->whereHas('actions', fn (Builder $actions): Builder => $actions->where('responsible_identification', $document)))),
            fn (Builder $none): Builder => $none->whereRaw('1 = 0'));
    }
}

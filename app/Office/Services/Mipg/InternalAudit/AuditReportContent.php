<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\FindingCriticality;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Enums\Mipg\InternalAudit\ReportResult;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditReport;
use App\Office\Models\Mipg\InternalAudit\AuditRisk;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\MipgPdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * What a report says (table 25 of the guide of Función Pública, v5): as the
 * audit is now while it is a draft, and as it was once issued.
 */
final class AuditReportContent
{
    /**
     * @return array<string, mixed>
     */
    public static function of(AuditReport $report): array
    {
        return $report->snapshot ?? self::current($report);
    }

    /**
     * @return array<string, mixed>
     */
    public static function current(AuditReport $report): array
    {
        $audit = InternalAudit::query()->with(['members.user', 'risks', 'findings', 'commitmentSigner', 'representationSigner', 'improvementPlan.actions.progress', 'improvementPlan.actions.verifier'])->findOrFail($report->internal_audit_id);
        $findings = $audit->findings->where('status', FindingStatus::Confirmed);
        $plan = $audit->improvementPlan;

        return [
            'audit' => array_intersect_key(InternalAuditCatalog::summary($audit), array_flip(['number', 'title', 'unit_name', 'dependency_name', 'auditee_name', 'team', 'objective', 'scope', 'criteria', 'scope_limitation', 'period_from', 'period_until', 'starts_on', 'preliminary_on'])),
            'risks' => $audit->risks->map(fn (AuditRisk $risk): array => [
                ...$risk->only(['number', 'description', 'control', 'design_rating']), 'level' => FindingCriticality::of($risk->probability, $risk->impact, false)->label(),
            ])->values()->all(),
            'findings' => $findings->map(fn (AuditFinding $finding): array => [
                ...$finding->only(['number', 'title', 'criterion', 'condition', 'cause', 'effect', 'recommendation']), 'criticality' => $finding->criticality->label(), 'summary' => $report->summaries[$finding->id] ?? '',
                'response' => (string) $finding->response,
            ])->values()->all(),
            ...$report->only(['version', 'strengths', 'conclusion', 'benefit', 'without_plan_reason', 'recipients', 'correction_reason']),
            'result' => ReportResult::tryFrom($report->result)?->label() ?? '',
            'plan' => $plan === null ? null : ['number' => $plan->number, 'status_label' => $plan->status->label(), 'actions' => $plan->actions->map(fn (ImprovementAction $action): array => array_diff_key(ImprovementPlanCatalog::action($action), ['progress' => true]))->all()],
            'issued_by' => $report->issuer->name ?? '',
            'issued_on' => $report->issued_at === null ? null : substr(ArchiveClock::moment($report->issued_at), 0, 10),
        ];
    }

    public static function pdf(AuditReport $report, bool $isDetailed): PdfBuilder
    {
        $content = self::of($report);

        return MipgPdf::make('internal-audit.report', ['report' => $content, 'isDetailed' => $isDetailed], sprintf('informe_%s_%s_v%d.pdf', $isDetailed ? 'detallado' : 'ejecutivo', $content['audit']['number'], $report->version));
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(AuditReport $report): array
    {
        return [
            ...$report->only(['id', 'version', 'strengths', 'result', 'conclusion', 'benefit', 'without_plan_reason', 'recipients', 'correction_reason']), 'summaries' => (object) ($report->summaries ?? []),
            'issued_by' => $report->issuer->name ?? '', 'issued_at' => ArchiveClock::moment($report->issued_at) ?: null,
        ];
    }
}

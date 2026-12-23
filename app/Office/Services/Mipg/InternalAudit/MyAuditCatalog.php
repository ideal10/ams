<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditReport;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * What who is audited sees: the audits of the units they answer for, since
 * internal control signs the commitment letter. Never the working papers, the
 * risks nor what is still a draft.
 */
class MyAuditCatalog
{
    public function __construct(private InternalAuditAccess $access) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->query()->with(['members.user', 'requests', 'findings', 'improvementPlan'])->orderByDesc('year')->orderByDesc('sequence')->get()->map(fn (InternalAudit $audit): array => [
            ...InternalAuditCatalog::row($audit), 'pending' => $this->pending($audit),
        ])->all();
    }

    /** A document they handed over, or somebody else of their unit. */
    public function document(InternalAudit $audit, string $documentId): AuditDocument
    {
        $document = InternalAuditFiles::of($audit, $documentId);
        $subject = $document->subject;
        abort_unless($subject instanceof InformationRequest || ($subject instanceof AuditFinding && $subject->status !== FindingStatus::Draft), 404);

        return $document;
    }

    public function find(string $number): InternalAudit
    {
        return $this->query()->where('number', $number)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(InternalAudit $audit): array
    {
        $audit->load(['members.user', 'commitmentSigner', 'representationSigner', 'requests.requester', 'requests.answerer', 'requests.documents.uploader', 'findings.responder', 'findings.decider', 'findings.documents.uploader', 'reports']);

        $isOpen = self::isOpen($audit);

        return [
            ...InternalAuditCatalog::summary($audit), 'pending' => $this->pending($audit), 'reports' => $audit->reports->whereNotNull('issued_at')->map(fn (AuditReport $report): array => ['version' => $report->version, 'issued_at' => ArchiveClock::moment($report->issued_at), 'correction_reason' => $report->correction_reason])->values()->all(),
            'can_sign' => $isOpen && $audit->representation_signed_at === null && $this->access->isAny($audit->auditee_identification),
            'requests' => $audit->requests->map(InternalAuditCatalog::request(...))->all(), 'can_answer' => $isOpen,
            'findings' => $audit->findings->where('status', '!=', FindingStatus::Draft)->map(self::finding(...))->values()->all(), 'can_respond' => $audit->status === AuditStatus::Communication, 'needs_plan' => self::needsPlan($audit),
        ];
    }

    /**
     * What the audit waits for from them.
     *
     * @return list<string>
     */
    private function pending(InternalAudit $audit): array
    {
        if ($audit->status === AuditStatus::Communication) {
            $findings = $audit->findings->filter(fn (AuditFinding $finding): bool => $finding->status === FindingStatus::Communicated && $finding->responded_at === null)->count();

            return array_values(array_filter([
                $findings === 0 ? '' : ($findings === 1 ? 'Responder un hallazgo' : "Responder {$findings} hallazgos"),
                self::needsPlan($audit) ? 'Formular el plan de mejoramiento' : '',
            ]));
        }

        if (! self::isOpen($audit)) {
            return [];
        }

        $requests = $audit->requests->filter(fn (InformationRequest $request): bool => $request->status->isPending())->count();

        return array_values(array_filter([
            $audit->representation_signed_at === null ? 'Firmar la carta de representación' : '',
            $requests === 0 ? '' : ($requests === 1 ? 'Entregar la información de una solicitud' : "Entregar la información de {$requests} solicitudes"),
        ]));
    }

    /**
     * Without the test it came from.
     *
     * @return array<string, mixed>
     */
    private static function finding(AuditFinding $finding): array
    {
        return array_diff_key(InternalAuditCatalog::finding($finding), ['test' => true, 'test_number' => true]);
    }

    /** Whether the findings are decided, some confirmed, and nobody began the plan. */
    private static function needsPlan(InternalAudit $audit): bool
    {
        return $audit->status === AuditStatus::Communication && $audit->improvementPlan === null
            && $audit->findings->contains('status', FindingStatus::Confirmed) && ! $audit->findings->contains('status', FindingStatus::Communicated);
    }

    /** Whether the audit still receives letters and information. */
    private static function isOpen(InternalAudit $audit): bool
    {
        return in_array($audit->status, [AuditStatus::Planning, AuditStatus::Execution], true);
    }

    /**
     * @return Builder<InternalAudit>
     */
    private function query(): Builder
    {
        return InternalAudit::query()
            ->when($this->access->responds && $this->access->document !== '',
                fn (Builder $own): Builder => $own->where(fn (Builder $any): Builder => $any->where('auditee_identification', $this->access->document)->orWhere('delegate_identification', $this->access->document)),
                fn (Builder $none): Builder => $none->whereRaw('1 = 0'))
            ->where('status', '!=', AuditStatus::Annulled)
            ->where(fn (Builder $known): Builder => $known->where('status', '!=', AuditStatus::Planning)->orWhereNotNull('commitment_signed_at'));
    }
}

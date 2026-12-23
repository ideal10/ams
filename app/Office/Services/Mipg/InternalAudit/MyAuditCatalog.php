<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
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
        return $this->query()->with(['members.user', 'requests'])->orderByDesc('year')->orderByDesc('sequence')->get()->map(fn (InternalAudit $audit): array => [
            ...InternalAuditCatalog::row($audit), 'pending' => $this->pending($audit),
        ])->all();
    }

    /** A document they handed over, or somebody else of their unit. */
    public function document(InternalAudit $audit, string $documentId): AuditDocument
    {
        $document = InternalAuditFiles::of($audit, $documentId);
        abort_unless($document->subject instanceof InformationRequest, 404);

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
        $audit->load(['members.user', 'commitmentSigner', 'representationSigner', 'requests.requester', 'requests.answerer', 'requests.documents.uploader']);

        $isOpen = self::isOpen($audit);

        return [
            ...InternalAuditCatalog::summary($audit), 'pending' => $this->pending($audit), 'can_sign' => $isOpen && $audit->representation_signed_at === null && $this->access->isAny($audit->auditee_identification),
            'requests' => $audit->requests->map(InternalAuditCatalog::request(...))->all(), 'can_answer' => $isOpen,
        ];
    }

    /**
     * What the audit waits for from them.
     *
     * @return list<string>
     */
    private function pending(InternalAudit $audit): array
    {
        if (! self::isOpen($audit)) {
            return [];
        }

        $requests = $audit->requests->filter(fn (InformationRequest $request): bool => $request->status->isPending())->count();

        return array_values(array_filter([
            $audit->representation_signed_at === null ? 'Firmar la carta de representación' : '',
            $requests === 0 ? '' : ($requests === 1 ? 'Entregar la información de una solicitud' : "Entregar la información de {$requests} solicitudes"),
        ]));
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

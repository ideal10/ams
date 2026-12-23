<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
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
        return $this->query()->with('members.user')->orderByDesc('year')->orderByDesc('sequence')->get()->map(fn (InternalAudit $audit): array => [
            ...InternalAuditCatalog::row($audit), 'pending' => $this->pending($audit),
        ])->all();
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
        $audit->load(['members.user', 'commitmentSigner', 'representationSigner']);

        return [...InternalAuditCatalog::summary($audit), 'pending' => $this->pending($audit), 'can_sign' => $this->access->isAny($audit->auditee_identification)];
    }

    /**
     * What the audit waits for from them.
     *
     * @return list<string>
     */
    private function pending(InternalAudit $audit): array
    {
        $isOpen = in_array($audit->status, [AuditStatus::Planning, AuditStatus::Execution], true);

        return array_values(array_filter([$isOpen && $audit->representation_signed_at === null ? 'Firmar la carta de representación' : '']));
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

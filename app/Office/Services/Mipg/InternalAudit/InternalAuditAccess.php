<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Authorization\Permission;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;

/**
 * What a user is in the internal audit:
 *
 * - the head of internal control (`direct`) does everything;
 * - an auditor (`audit`) sees everything and works on the audits of their team;
 * - who consults (`view`) sees everything and changes nothing;
 * - who is audited (`respond`) only sees what they answer for, by their
 *   identification number, and never the working papers nor a draft.
 */
final readonly class InternalAuditAccess
{
    /**
     * @param  string  $document  the user's identification number, '' when it has none
     */
    public function __construct(
        public string $userId,
        public string $document,
        public bool $directs,
        public bool $audits,
        public bool $views,
        public bool $responds,
    ) {}

    public static function of(OfficeUser $user): self
    {
        return new self(
            $user->id,
            trim((string) $user->identification_number),
            $user->can(Permission::InternalAuditDirect->value),
            $user->can(Permission::InternalAuditAudit->value),
            $user->can(Permission::InternalAuditView->value),
            $user->can(Permission::InternalAuditRespond->value),
        );
    }

    /**
     * Why Mis Auditorías is empty for whom has no document, '' when it is not that.
     */
    public function notice(): string
    {
        return $this->document === ''
            ? 'Su usuario no tiene número de documento, así que no se sabe de qué responde. Pida que se lo escriban en Administración › Usuarios.'
            : '';
    }

    /** Whether any of the people is the user. */
    public function isAny(?string ...$documents): bool
    {
        return $this->document !== '' && in_array($this->document, $documents, true);
    }

    /** Whether the user changes the audit: the head, and the auditors of its team. */
    public function worksOn(InternalAudit $audit): bool
    {
        return $this->directs || ($this->audits && $audit->members()->where('office_user_id', $this->userId)->exists());
    }

    /** Whether the user is who answers for the audited unit, or whom they delegated. */
    public function answersFor(InternalAudit $audit): bool
    {
        return $this->responds && $this->isAny($audit->auditee_identification, $audit->delegate_identification);
    }

    /**
     * @throws InternalAuditException
     */
    public function assertDirects(): void
    {
        if (! $this->directs) {
            throw new InternalAuditException('only_head');
        }
    }
}

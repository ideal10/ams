<?php

namespace App\Office\Enums\Authorization;

enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case Treasurer = 'treasurer';
    case BillingClerk = 'billing_clerk';
    case Auditor = 'auditor';
    case HumanResources = 'human_resources';
    case ArchiveKeeper = 'archive_keeper';
    case QualityManager = 'quality_manager';
    case InternalAuditHead = 'internal_audit_head';
    case InternalAuditor = 'internal_auditor';
    case Auditee = 'auditee';

    public function label(): string
    {
        return __('office.authorization.roles.'.$this->value);
    }

    /**
     * Protected roles cannot be edited or deleted from the UI.
     */
    public function isProtected(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * Default permissions seeded when the role is first created. The
     * super admin passes every check through `Gate::before`, so it is left
     * with none attached.
     *
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [],
            self::Treasurer => array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => in_array($permission->module(), ['treasury', 'audit'], true),
            )),
            self::BillingClerk => [
                Permission::TreasuryAccess,
                Permission::PropertiesView, Permission::PropertiesDownload,
                Permission::InvoicesView, Permission::InvoicesCreate, Permission::InvoicesDownload,
                Permission::AccountStatementsView, Permission::AccountStatementsCreate, Permission::AccountStatementsDownload,
                Permission::ClearanceCertificatesView, Permission::ClearanceCertificatesCreate, Permission::ClearanceCertificatesDownload,
                Permission::AuthorizedInvoicesView, Permission::AuthorizedInvoicesDownload,
                Permission::PersuasiveInvoicesView, Permission::PersuasiveInvoicesDownload,
                Permission::AssessmentsView, Permission::AssessmentsCreate,
                Permission::NotificationsView,
                Permission::ElectronicPaymentsView,
            ],
            self::Auditor => [...Permission::readOnly(), Permission::ActivityLogView],
            self::HumanResources => [
                Permission::PayrollSheetsView, Permission::PayrollSheetsCreate, Permission::PayrollSheetsDelete,
            ],
            // Those of document management, not of whatever else MIPG gets.
            self::ArchiveKeeper => array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => $permission->module() === 'mipg' && in_array($permission->resource(), [
                    'retention_schedules', 'archive_locations', 'archive_files', 'central_archive', 'document_inventory',
                    'archive_loans', 'archive_transfers', 'archive_eliminations', 'archive',
                ], true),
            )),
            self::QualityManager => [
                Permission::ProcessesView, Permission::ProcessesManage, Permission::QualityDocumentsView, Permission::QualityDocumentsManage,
            ],
            self::InternalAuditHead => [
                Permission::ProcessesView, Permission::ProcessesManage,
                Permission::InternalAuditDirect, Permission::InternalAuditAudit, Permission::InternalAuditView,
            ],
            self::InternalAuditor => [Permission::ProcessesView, Permission::InternalAuditAudit, Permission::InternalAuditView],
            self::Auditee => [Permission::InternalAuditRespond],
        };
    }
}

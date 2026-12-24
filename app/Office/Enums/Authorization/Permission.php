<?php

namespace App\Office\Enums\Authorization;

/**
 * Permission catalog for the Private guard. The code is the source of truth:
 * `PermissionCatalogSynchronizer` mirrors these cases into the tenant
 * `permissions` table. Naming: `{module}.{resource}.{action}`.
 */
enum Permission: string
{
    case TreasuryAccess = 'treasury.module.access';

    case FiscalUnitsView = 'treasury.fiscal_units.view';
    case FiscalUnitsManage = 'treasury.fiscal_units.manage';
    case InterestRatesView = 'treasury.interest_rates.view';
    case InterestRatesManage = 'treasury.interest_rates.manage';
    case PropertyTypesView = 'treasury.property_types.view';
    case PropertyTypesManage = 'treasury.property_types.manage';

    case PropertiesView = 'treasury.properties.view';
    case PropertiesUpdate = 'treasury.properties.update';
    case PropertiesDownload = 'treasury.properties.download';

    case PropertyDataImportsView = 'treasury.property_data_imports.view';
    case PropertyDataImportsCreate = 'treasury.property_data_imports.create';
    case PropertyDataImportsDownload = 'treasury.property_data_imports.download';

    case PropertyMutationsView = 'treasury.property_mutations.view';
    case PropertyMutationsCreate = 'treasury.property_mutations.create';
    case PropertyMutationsApply = 'treasury.property_mutations.apply';
    case PropertyMutationsAnnul = 'treasury.property_mutations.annul';
    case PropertyMutationsDownload = 'treasury.property_mutations.download';

    case InvoicesView = 'treasury.invoices.view';
    case InvoicesCreate = 'treasury.invoices.create';
    case InvoicesDelete = 'treasury.invoices.delete';
    case InvoicesDownload = 'treasury.invoices.download';

    case AccountStatementsView = 'treasury.account_statements.view';
    case AccountStatementsCreate = 'treasury.account_statements.create';
    case AccountStatementsDownload = 'treasury.account_statements.download';

    case ClearanceCertificatesView = 'treasury.clearance_certificates.view';
    case ClearanceCertificatesCreate = 'treasury.clearance_certificates.create';
    case ClearanceCertificatesDelete = 'treasury.clearance_certificates.delete';
    case ClearanceCertificatesDownload = 'treasury.clearance_certificates.download';

    case AgreementsView = 'treasury.agreements.view';
    case AgreementsCreate = 'treasury.agreements.create';
    case AgreementsAnnul = 'treasury.agreements.annul';
    case AgreementsDownload = 'treasury.agreements.download';
    case AgreementsRegisterPayment = 'treasury.agreements.register_payment';
    case AgreementsReversePayment = 'treasury.agreements.reverse_payment';

    case ElectronicPaymentsView = 'treasury.electronic_payments.view';

    case AgreementInstallmentPaymentsView = 'treasury.agreement_installment_payments.view';

    case FinancieroPostingsView = 'treasury.financiero_postings.view';
    case FinancieroPostingsRetry = 'treasury.financiero_postings.retry';
    case FinancieroPostingsResolve = 'treasury.financiero_postings.resolve';

    case TaxpayerAccountsView = 'treasury.taxpayer_accounts.view';

    case IcaTaxSettingsView = 'treasury.ica_tax_settings.view';
    case IcaTaxSettingsManage = 'treasury.ica_tax_settings.manage';
    case IcaTaxpayersView = 'treasury.ica_taxpayers.view';
    case IcaTaxpayersManage = 'treasury.ica_taxpayers.manage';
    case IcaDeclarationsView = 'treasury.ica_declarations.view';
    case IcaDeclarationsCreate = 'treasury.ica_declarations.create';
    case IcaDeclarationsFile = 'treasury.ica_declarations.file';
    case IcaDeclarationsAnnul = 'treasury.ica_declarations.annul';
    case IcaPaymentSlipsCreate = 'treasury.ica_payment_slips.create';
    case IcaPaymentSlipsRegisterPayment = 'treasury.ica_payment_slips.register_payment';
    case IcaSimpleTransfersView = 'treasury.ica_simple_transfers.view';
    case IcaSimpleTransfersManage = 'treasury.ica_simple_transfers.manage';
    case IcaPortalView = 'treasury.ica_portal.view';
    case IcaPortalManage = 'treasury.ica_portal.manage';
    case IcaReportsView = 'treasury.ica_reports.view';

    case AuthorizedInvoicesView = 'treasury.authorized_invoices.view';
    case AuthorizedInvoicesCreate = 'treasury.authorized_invoices.create';
    case AuthorizedInvoicesDelete = 'treasury.authorized_invoices.delete';
    case AuthorizedInvoicesDownload = 'treasury.authorized_invoices.download';

    case ForgivenessView = 'treasury.forgiveness.view';
    case ForgivenessCreate = 'treasury.forgiveness.create';
    case ForgivenessDelete = 'treasury.forgiveness.delete';
    case ForgivenessDownload = 'treasury.forgiveness.download';

    case ExemptionsView = 'treasury.exemptions.view';
    case ExemptionsCreate = 'treasury.exemptions.create';
    case ExemptionsDelete = 'treasury.exemptions.delete';
    case ExemptionsDownload = 'treasury.exemptions.download';

    case PersuasiveInvoicesView = 'treasury.persuasive_invoices.view';
    case PersuasiveInvoicesCreate = 'treasury.persuasive_invoices.create';
    case PersuasiveInvoicesDelete = 'treasury.persuasive_invoices.delete';
    case PersuasiveInvoicesDownload = 'treasury.persuasive_invoices.download';

    case PersuasiveInvoiceGenerationsView = 'treasury.persuasive_invoice_generations.view';
    case PersuasiveInvoiceGenerationsCreate = 'treasury.persuasive_invoice_generations.create';
    case PersuasiveInvoiceGenerationsDelete = 'treasury.persuasive_invoice_generations.delete';
    case PersuasiveInvoiceGenerationsDownload = 'treasury.persuasive_invoice_generations.download';
    case PersuasiveInvoiceGenerationsRegenerate = 'treasury.persuasive_invoice_generations.regenerate';

    case MassAccountStatementGenerationsView = 'treasury.mass_account_statement_generations.view';
    case MassAccountStatementGenerationsCreate = 'treasury.mass_account_statement_generations.create';
    case MassAccountStatementGenerationsDownload = 'treasury.mass_account_statement_generations.download';

    case NotificationsView = 'treasury.notifications.view';

    case AssessmentsView = 'treasury.assessments.view';
    case AssessmentsCreate = 'treasury.assessments.create';

    case StatutesView = 'treasury.statutes.view';
    case StatutesManage = 'treasury.statutes.manage';
    case ConceptsView = 'treasury.concepts.view';
    case ConceptsManage = 'treasury.concepts.manage';
    case ConceptRateFiltersView = 'treasury.concept_rate_filters.view';
    case ConceptRateFiltersManage = 'treasury.concept_rate_filters.manage';
    case ConceptCapsView = 'treasury.concept_caps.view';
    case ConceptCapsManage = 'treasury.concept_caps.manage';
    case IncentiveDiscountsView = 'treasury.incentive_discounts.view';
    case IncentiveDiscountsManage = 'treasury.incentive_discounts.manage';
    case InterestDiscountsView = 'treasury.interest_discounts.view';
    case InterestDiscountsManage = 'treasury.interest_discounts.manage';
    case EconomicDestinationsView = 'treasury.economic_destinations.view';
    case EconomicDestinationsManage = 'treasury.economic_destinations.manage';
    case PersuasiveInvoiceTemplateView = 'treasury.persuasive_invoice_template.view';
    case PersuasiveInvoiceTemplateManage = 'treasury.persuasive_invoice_template.manage';
    case PropertyTaxDocumentSettingsView = 'treasury.property_tax_document_settings.view';
    case PropertyTaxDocumentSettingsManage = 'treasury.property_tax_document_settings.manage';

    case PayrollSheetsView = 'human_resources.payroll_sheets.view';
    case PayrollSheetsCreate = 'human_resources.payroll_sheets.create';
    case PayrollSheetsDelete = 'human_resources.payroll_sheets.delete';

    case RetentionSchedulesView = 'mipg.retention_schedules.view';
    case RetentionSchedulesCreate = 'mipg.retention_schedules.create';
    case RetentionSchedulesManage = 'mipg.retention_schedules.manage';
    case ArchiveLocationsView = 'mipg.archive_locations.view';
    case ArchiveLocationsCreate = 'mipg.archive_locations.create';
    case ArchiveLocationsManage = 'mipg.archive_locations.manage';
    case ArchiveFilesView = 'mipg.archive_files.view';
    case ArchiveFilesCreate = 'mipg.archive_files.create';
    case ArchiveFilesManage = 'mipg.archive_files.manage';
    case CentralArchiveView = 'mipg.central_archive.view';
    case DocumentInventoryView = 'mipg.document_inventory.view';
    case ArchiveLoansView = 'mipg.archive_loans.view';
    case ArchiveLoansCreate = 'mipg.archive_loans.create';
    case ArchiveLoansManage = 'mipg.archive_loans.manage';
    case ArchiveTransfersView = 'mipg.archive_transfers.view';
    case ArchiveTransfersCreate = 'mipg.archive_transfers.create';
    case ArchiveTransfersManage = 'mipg.archive_transfers.manage';
    case ArchiveEliminationsView = 'mipg.archive_eliminations.view';
    case ArchiveEliminationsCreate = 'mipg.archive_eliminations.create';
    case ArchiveEliminationsManage = 'mipg.archive_eliminations.manage';
    /** The archive keeper: sees every file and answers for the central archive. */
    case ArchiveKeep = 'mipg.archive.keep';
    case ProcessesView = 'mipg.processes.view';
    case ProcessesManage = 'mipg.processes.manage';
    case QualityDocumentsView = 'mipg.quality_documents.view';
    case QualityDocumentsManage = 'mipg.quality_documents.manage';
    /** The head of internal control: approves, issues and closes. */
    case InternalAuditDirect = 'mipg.internal_audit.direct';
    /** An auditor: works on the audits of their team. */
    case InternalAuditAudit = 'mipg.internal_audit.audit';
    case InternalAuditView = 'mipg.internal_audit.view';
    /** Who is audited: answers for what is theirs, in Mis Auditorías. */
    case InternalAuditRespond = 'mipg.internal_audit.respond';

    case RolesView = 'authorization.roles.view';
    case RolesManage = 'authorization.roles.manage';
    case UsersView = 'authorization.users.view';
    case UsersAssignRoles = 'authorization.users.assign_roles';
    case EntitySettingsView = 'authorization.entity_settings.view';
    case EntitySettingsManage = 'authorization.entity_settings.manage';

    case ActivityLogView = 'audit.activity_log.view';

    public function module(): string
    {
        return explode('.', $this->value)[0];
    }

    public function resource(): string
    {
        return explode('.', $this->value)[1];
    }

    public function action(): string
    {
        return explode('.', $this->value)[2];
    }

    public function label(): string
    {
        return __('office.authorization.actions.'.$this->action()).' '.
            mb_strtolower(__('office.authorization.resources.'.$this->resource()));
    }

    /**
     * Permissions grouped by module, then resource, for the role matrix.
     *
     * @return array<string, array<string, list<self>>>
     */
    public static function grouped(): array
    {
        $grouped = [];

        foreach (self::cases() as $permission) {
            $grouped[$permission->module()][$permission->resource()][] = $permission;
        }

        return $grouped;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }

    /**
     * Every `.view` permission plus downloads, shared by read-oriented roles.
     *
     * @return list<self>
     */
    public static function readOnly(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $permission): bool => in_array($permission->action(), ['view', 'access', 'download'], true)
                && $permission->module() !== 'authorization',
        ));
    }
}

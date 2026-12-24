<?php

namespace App\Office\Authorization;

use App\Office\Enums\Authorization\Permission;
use Illuminate\Support\Facades\Route;

/**
 * Single, auditable map from Private route names to the permission needed to
 * reach them. `AuthorizeRoutePermission` denies any named route that is not
 * listed here, so new routes cannot ship unprotected. The map is generated
 * per resource and intersected with the registered routes, so actions a
 * resource does not expose are simply ignored.
 */
class RoutePermissionMap
{
    private const TREASURY = 'office.treasury.';

    private const DOCUMENTS = 'office.mipg.document_management.';

    private const INTERNAL_AUDIT = 'office.mipg.internal_audit.';

    private const AUDIT = 'office.audit.';

    /**
     * Routes any authenticated staff member may reach.
     */
    public const OPEN_ROUTES = ['office.root'];

    /**
     * Module landing pages. They have no permission of their own: a module's
     * index opens for anyone who can reach one of its links (see
     * `NavigationBuilder::canOpenModuleIndex()`).
     */
    public const MODULE_INDEX_ROUTES = [
        'office.treasury.index',
        'office.human_resources.index',
        'office.mipg.index',
        'office.administration.index',
    ];

    /**
     * @var array<string, Permission>|null
     */
    private static ?array $map = null;

    public static function for(string $routeName): ?Permission
    {
        return self::all()[$routeName] ?? null;
    }

    /**
     * @return array<string, Permission>
     */
    public static function all(): array
    {
        return self::$map ??= array_intersect_key(
            self::build(),
            Route::getRoutes()->getRoutesByName(),
        );
    }

    /**
     * @return array<string, Permission>
     */
    private static function build(): array
    {
        $t = self::TREASURY;
        $d = self::DOCUMENTS;
        $i = self::INTERNAL_AUDIT;

        return array_merge(
            self::group($t.'property_tax.index', [Permission::TreasuryAccess], ['']),
            self::group($t.'predial_igac_updates', [Permission::PropertyDataImportsView], ['.index']),
            self::group($t.'update_igac', [Permission::PropertyMutationsView], ['.index']),

            self::resource($t.'fiscal_units', Permission::FiscalUnitsView, Permission::FiscalUnitsManage, ['index', 'show'], ['store', 'update', 'destroy', 'active_toggle']),
            self::resource($t.'fiscal_unit_values', null, Permission::FiscalUnitsManage, [], ['store', 'update', 'active_toggle', 'destroy']),
            self::resource($t.'interest_rates', Permission::InterestRatesView, Permission::InterestRatesManage, ['index'], ['upsert', 'destroy', 'active_toggle']),

            self::resource($t.'properties', Permission::PropertiesView, Permission::PropertiesUpdate, ['index', 'show', 'search'], ['trashed_toggle', 'owners.main_toggle']),
            [$t.'properties.download' => Permission::PropertiesDownload],

            self::resource($t.'property_mutations', Permission::PropertyMutationsView, Permission::PropertyMutationsCreate, ['index', 'show'], ['create', 'store', 'edit', 'update', 'destroy', 'validate', 'lookup']),
            [
                $t.'property_mutations.apply' => Permission::PropertyMutationsApply,
                $t.'property_mutations.annul' => Permission::PropertyMutationsAnnul,
                $t.'property_mutations.document.download' => Permission::PropertyMutationsDownload,
            ],

            self::documents($t.'property_data_imports', Permission::PropertyDataImportsView, Permission::PropertyDataImportsCreate, null, ['file'], Permission::PropertyDataImportsDownload),

            self::documents($t.'invoices', Permission::InvoicesView, Permission::InvoicesCreate, Permission::InvoicesDelete, [], Permission::InvoicesDownload, nested: true),
            self::documents($t.'account_statements', Permission::AccountStatementsView, Permission::AccountStatementsCreate, null, [], Permission::AccountStatementsDownload, nested: true),
            self::documents($t.'clearance_certificates', Permission::ClearanceCertificatesView, Permission::ClearanceCertificatesCreate, Permission::ClearanceCertificatesDelete, [], Permission::ClearanceCertificatesDownload, nested: true),
            self::documents($t.'authorized_invoices', Permission::AuthorizedInvoicesView, Permission::AuthorizedInvoicesCreate, Permission::AuthorizedInvoicesDelete, [], Permission::AuthorizedInvoicesDownload, nested: true),
            self::documents($t.'forgiveness', Permission::ForgivenessView, Permission::ForgivenessCreate, Permission::ForgivenessDelete, [], Permission::ForgivenessDownload, nested: true, extraDownloads: ['document.download']),
            self::documents($t.'exemptions', Permission::ExemptionsView, Permission::ExemptionsCreate, Permission::ExemptionsDelete, [], Permission::ExemptionsDownload, nested: true, extraDownloads: ['document.download']),
            self::documents($t.'persuasive_invoices', Permission::PersuasiveInvoicesView, Permission::PersuasiveInvoicesCreate, Permission::PersuasiveInvoicesDelete, [], Permission::PersuasiveInvoicesDownload, nested: true, extraDownloads: ['word']),
            self::documents($t.'agreements', Permission::AgreementsView, Permission::AgreementsCreate, null, [], Permission::AgreementsDownload, nested: true, extraDownloads: ['export']),
            self::group($t.'electronic_payments.', [Permission::ElectronicPaymentsView], ['index', 'show']),
            [
                $t.'properties.agreements.installments.download' => Permission::AgreementsDownload,
                $t.'properties.agreements.annul' => Permission::AgreementsAnnul,
                $t.'properties.agreements.payments.create' => Permission::AgreementsRegisterPayment,
                $t.'properties.agreements.payments.store' => Permission::AgreementsRegisterPayment,
                $t.'properties.agreements.payments.reverse' => Permission::AgreementsReversePayment,
                $t.'agreement_installment_payments.index' => Permission::AgreementInstallmentPaymentsView,
                $t.'financiero_postings.index' => Permission::FinancieroPostingsView,
                $t.'financiero_postings.show' => Permission::FinancieroPostingsView,
                $t.'financiero_postings.retry' => Permission::FinancieroPostingsRetry,
                $t.'financiero_postings.resolve' => Permission::FinancieroPostingsResolve,
                $t.'taxpayer_accounts.index' => Permission::TaxpayerAccountsView,
                $t.'taxpayer_accounts.show' => Permission::TaxpayerAccountsView,
            ],

            self::resource($t.'ica_taxpayers', Permission::IcaTaxpayersView, Permission::IcaTaxpayersManage, ['index', 'show'], ['store', 'update', 'lookup']),
            self::resource($t.'ica_declarations', Permission::IcaDeclarationsView, Permission::IcaDeclarationsCreate, ['index', 'show'], ['create', 'store', 'edit', 'update', 'preview', 'correct']),
            [
                $t.'ica_declarations.file' => Permission::IcaDeclarationsFile,
                $t.'ica_declarations.annul' => Permission::IcaDeclarationsAnnul,
                $t.'ica_payment_slips.store' => Permission::IcaPaymentSlipsCreate,
                $t.'ica_payment_slips.register_payment' => Permission::IcaPaymentSlipsRegisterPayment,
                $t.'ica_payment_slips.undo_payment' => Permission::IcaPaymentSlipsRegisterPayment,
                $t.'ica_declarations.download' => Permission::IcaDeclarationsView,
                $t.'ica_payment_slips.download' => Permission::IcaDeclarationsView,
            ],
            self::resource($t.'ica_simple_transfers', Permission::IcaSimpleTransfersView, Permission::IcaSimpleTransfersManage, ['index'], ['store']),
            self::resource($t.'ica_portal', Permission::IcaPortalView, Permission::IcaPortalManage, ['requests'], ['access_codes', 'revoke', 'approve', 'reject']),
            self::resource($t.'ica_reports', Permission::IcaReportsView, Permission::IcaReportsView, ['index', 'non_filers', 'late_payers', 'income_by_activity'], []),
            self::resource($t.'ica_tax_settings', Permission::IcaTaxSettingsView, Permission::IcaTaxSettingsManage, ['index'], [
                'year_settings.upsert', 'legacy_defaults.install', 'concepts.active_toggle', 'activities.store', 'sanction_rules.store',
                'due_dates.store', 'due_dates.destroy', 'discounts.store', 'discounts.destroy',
            ]),

            self::documents($t.'persuasive_invoice_generations', Permission::PersuasiveInvoiceGenerationsView, Permission::PersuasiveInvoiceGenerationsCreate, Permission::PersuasiveInvoiceGenerationsDelete, ['download_xlsx', 'download_bundle'], Permission::PersuasiveInvoiceGenerationsDownload),
            [$t.'persuasive_invoice_generations.regenerate' => Permission::PersuasiveInvoiceGenerationsRegenerate],
            [$t.'persuasive_invoice_generations.generate_documents' => Permission::PersuasiveInvoiceGenerationsCreate],
            self::documents($t.'mass_account_statement_generations', Permission::MassAccountStatementGenerationsView, Permission::MassAccountStatementGenerationsCreate, null, ['download'], Permission::MassAccountStatementGenerationsDownload),

            [$t.'notifications.index' => Permission::NotificationsView],

            [
                $t.'properties.assessments.index' => Permission::AssessmentsView,
                $t.'properties.assessments.create' => Permission::AssessmentsCreate,
                $t.'calculation_debug.index' => Permission::AssessmentsCreate,
                $t.'properties.calculation_debug' => Permission::AssessmentsCreate,
                $t.'assessments.show' => Permission::AssessmentsView,
            ],

            self::settings('property_types', Permission::PropertyTypesView, Permission::PropertyTypesManage, ['active_toggle']),
            self::settings('interest_discounts', Permission::InterestDiscountsView, Permission::InterestDiscountsManage, ['active_toggle']),
            self::settings('statutes', Permission::StatutesView, Permission::StatutesManage, ['active_toggle'], ['debug']),
            self::settings('concepts', Permission::ConceptsView, Permission::ConceptsManage, ['active_toggle']),
            self::resource($t.'property_tax_settings.concepts.rates', null, Permission::ConceptsManage, [], ['create', 'store']),
            self::resource($t.'property_tax_settings.rates', null, Permission::ConceptsManage, [], ['edit', 'update', 'destroy']),
            self::settings('concept_rate_filters', Permission::ConceptRateFiltersView, Permission::ConceptRateFiltersManage, [], ['debug']),
            self::settings('concept_caps', Permission::ConceptCapsView, Permission::ConceptCapsManage, [], ['debug']),
            self::settings('incentive_discounts', Permission::IncentiveDiscountsView, Permission::IncentiveDiscountsManage, ['active_toggle']),
            self::settings('economic_destinations', Permission::EconomicDestinationsView, Permission::EconomicDestinationsManage, ['trashed_toggle']),
            [
                $t.'property_tax_settings.persuasive_invoice_template.edit' => Permission::PersuasiveInvoiceTemplateView,
                $t.'property_tax_settings.persuasive_invoice_template.update' => Permission::PersuasiveInvoiceTemplateManage,
                $t.'property_tax_settings.document_settings.edit' => Permission::PropertyTaxDocumentSettingsView,
                $t.'property_tax_settings.document_settings.update' => Permission::PropertyTaxDocumentSettingsManage,
                $t.'property_tax_settings.document_settings.preview' => Permission::PropertyTaxDocumentSettingsView,
            ],

            self::resource('office.authorization.roles', Permission::RolesView, Permission::RolesManage, ['index'], ['create', 'store', 'edit', 'update', 'destroy']),
            self::resource('office.authorization.users', Permission::UsersView, Permission::UsersAssignRoles, ['index'], ['update']),
            [
                'office.authorization.entity_settings.edit' => Permission::EntitySettingsView,
                'office.authorization.entity_settings.update' => Permission::EntitySettingsManage,
            ],

            self::resource($d.'retention_schedules', Permission::RetentionSchedulesView, Permission::RetentionSchedulesManage, ['index', 'show', 'template', 'excel', 'pdf', 'chart'], ['update', 'destroy', 'activate', 'register']),
            self::resource($d.'retention_schedules', null, Permission::RetentionSchedulesCreate, [], ['create', 'store', 'duplicate', 'read_template']),
            self::resource($d.'locations', Permission::ArchiveLocationsView, Permission::ArchiveLocationsManage, ['index', 'show'], ['update', 'active_toggle']),
            self::resource($d.'locations', null, Permission::ArchiveLocationsCreate, [], ['create', 'store']),
            self::resource($d.'archive_files', Permission::ArchiveFilesView, Permission::ArchiveFilesManage, ['index', 'show', 'parties', 'document', 'control_sheet', 'document_index', 'label'], ['update', 'withdraw', 'closing_options', 'close', 'reopen', 'locate', 'grant', 'revoke', 'employees']),
            self::resource($d.'archive_files', null, Permission::ArchiveFilesCreate, [], ['create', 'store', 'add_documents']),
            self::group($d.'central_archive.', [Permission::CentralArchiveView], ['index', 'files', 'label']),
            self::resource($d.'loans', Permission::ArchiveLoansView, Permission::ArchiveLoansManage, ['index', 'pdf'], ['deliver', 'receive', 'reject']),
            self::resource($d.'loans', null, Permission::ArchiveLoansCreate, [], ['options', 'files', 'store', 'withdraw']),
            self::resource($d.'transfers', Permission::ArchiveTransfersView, Permission::ArchiveTransfersManage, ['index', 'show', 'record', 'inventory'], ['receive', 'annul']),
            self::resource($d.'transfers', null, Permission::ArchiveTransfersCreate, [], ['create', 'candidates', 'store']),
            self::resource($d.'eliminations', Permission::ArchiveEliminationsView, Permission::ArchiveEliminationsManage, ['index', 'show', 'record', 'inventory'], ['publish', 'observe', 'answer', 'exclude', 'approve', 'execute', 'purge', 'annul']),
            self::resource($d.'eliminations', null, Permission::ArchiveEliminationsCreate, [], ['create', 'store']),
            self::group($d.'inventory.', [Permission::DocumentInventoryView], ['index', 'pdf', 'excel']),

            self::resource('office.mipg.processes', Permission::ProcessesView, Permission::ProcessesManage, ['index', 'employees'], ['store', 'bring', 'update']),
            self::group('office.mipg.process_map.', [Permission::ProcessesView], ['index']),
            self::resource('office.mipg.quality_documents', Permission::QualityDocumentsView, Permission::QualityDocumentsManage, ['index', 'excel', 'changes', 'changes_excel', 'show', 'file'], ['bring', 'bring_files', 'employees', 'store', 'update', 'add_version', 'improve', 'repeal', 'restore']),
            self::resource('office.mipg.quality_document_types', Permission::QualityDocumentsView, Permission::QualityDocumentsManage, ['index'], ['store', 'update', 'store_policy', 'update_policy']),
            self::resource($i.'units', Permission::InternalAuditView, Permission::InternalAuditDirect, ['index'], ['store', 'add_processes', 'update']),
            self::resource($i.'plans', Permission::InternalAuditView, Permission::InternalAuditDirect, ['index', 'show', 'pdf', 'excel'], ['store', 'describe', 'prioritize', 'capacity', 'store_activity', 'update_activity', 'remove_activity', 'finish_activity', 'approve', 'approve_changes']),
            self::resource($i.'audits', Permission::InternalAuditView, Permission::InternalAuditDirect, ['index', 'show', 'letter', 'document', 'report'], ['store', 'team', 'sign_commitment', 'approve_programme', 'annul', 'communicate', 'issue_report', 'correct_report']),
            self::resource($i.'audits', null, Permission::InternalAuditAudit, [], ['plan', 'declare', 'limit_scope', 'store_risk', 'update_risk', 'delete_risk', 'store_test', 'update_test', 'delete_test', 'store_request', 'update_request', 'delete_request', 'review_request', 'save_paper', 'finish_paper', 'review_paper', 'attach', 'delete_document', 'store_finding', 'update_finding', 'delete_finding', 'decide_finding', 'save_report']),
            self::group($i.'my_audits.', [Permission::InternalAuditRespond], ['index', 'show', 'sign_representation', 'answer_request', 'respond_finding', 'open_plan', 'report', 'document', 'letter']),
            self::resource($i.'improvement_plans', Permission::InternalAuditView, Permission::InternalAuditAudit, ['index', 'show', 'pdf', 'excel', 'document'], ['store', 'update', 'store_action', 'update_action', 'delete_action', 'submit', 'opinion', 'verify', 'return_action', 'report', 'request_change']),
            self::resource($i.'improvement_plans', null, Permission::InternalAuditDirect, [], ['send_back', 'approve', 'decide_change']),
            self::resource($i.'legal_reports', Permission::InternalAuditView, Permission::InternalAuditAudit, ['index', 'excel', 'document'], ['deliver']),
            self::resource($i.'legal_reports', null, Permission::InternalAuditDirect, [], ['plan', 'store_kind', 'update_kind', 'store', 'update', 'destroy', 'reopen']),
            self::group($i.'my_plans.', [Permission::InternalAuditRespond], ['show', 'pdf', 'document', 'employees', 'store_action', 'update_action', 'delete_action', 'submit', 'report', 'request_change']),

            [self::AUDIT.'activity_log.index' => Permission::ActivityLogView],

            self::resource('office.payroll_sheets', Permission::PayrollSheetsView, Permission::PayrollSheetsCreate, ['index', 'show'], ['create', 'store']),
            [
                'office.payroll_sheets.destroy' => Permission::PayrollSheetsDelete,
                'office.payroll_sheet_formats.index' => Permission::PayrollSheetsView,
            ],
        );
    }

    /**
     * @param  list<Permission>  $permissions
     * @param  list<string>  $suffixes
     * @return array<string, Permission>
     */
    private static function group(string $prefix, array $permissions, array $suffixes): array
    {
        $map = [];

        foreach ($suffixes as $suffix) {
            $map[$prefix.$suffix] = $permissions[0];
        }

        return $map;
    }

    /**
     * @param  list<string>  $viewActions
     * @param  list<string>  $writeActions
     * @return array<string, Permission>
     */
    private static function resource(string $prefix, ?Permission $view, Permission $write, array $viewActions, array $writeActions): array
    {
        $map = [];

        foreach ($viewActions as $action) {
            $map["{$prefix}.{$action}"] = $view;
        }

        foreach ($writeActions as $action) {
            $map["{$prefix}.{$action}"] = $write;
        }

        return $map;
    }

    /**
     * A document resource: index/show need view, create/store need create,
     * destroy, annul and restore need delete, downloads need download. When
     * `nested`, the same actions are mapped under `properties.{name}`.
     *
     * @param  list<string>  $extraViewOrDownloadActions
     * @param  list<string>  $extraDownloads
     * @return array<string, Permission>
     */
    private static function documents(
        string $prefix,
        Permission $view,
        Permission $create,
        ?Permission $delete,
        array $extraViewOrDownloadActions,
        Permission $download,
        bool $nested = false,
        array $extraDownloads = [],
    ): array {
        $name = substr($prefix, strlen(self::TREASURY));
        $prefixes = [$prefix];

        if ($nested) {
            $prefixes[] = self::TREASURY.'properties.'.$name;
        }

        $map = [];

        foreach ($prefixes as $base) {
            foreach (['index', 'show'] as $action) {
                $map["{$base}.{$action}"] = $view;
            }

            foreach (['create', 'store'] as $action) {
                $map["{$base}.{$action}"] = $create;
            }

            if ($delete !== null) {
                $map["{$base}.destroy"] = $delete;
                $map["{$base}.annul"] = $delete;
                $map["{$base}.restore"] = $delete;
            }

            $map["{$base}.download"] = $download;

            foreach ([...$extraViewOrDownloadActions, ...$extraDownloads] as $action) {
                $map["{$base}.{$action}"] = $download;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $toggles
     * @param  list<string>  $extraViewActions
     * @return array<string, Permission>
     */
    private static function settings(string $resource, Permission $view, Permission $manage, array $toggles = [], array $extraViewActions = []): array
    {
        $prefix = self::TREASURY.'property_tax_settings.'.$resource;
        $map = [];

        foreach (['index', 'show', ...$extraViewActions] as $action) {
            $map["{$prefix}.{$action}"] = $view;
        }

        foreach (['create', 'store', 'edit', 'update', 'destroy', ...$toggles] as $action) {
            $map["{$prefix}.{$action}"] = $manage;
        }

        return $map;
    }
}

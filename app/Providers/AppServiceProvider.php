<?php

namespace App\Providers;

use App\Counter\Models\CounterUser;
use App\Enums\OfficeModule;
use App\Enums\TenantFeature;
use App\Models\AdminCommandRun;
use App\Models\AdminUser;
use App\Models\ElectronicPaymentSetting;
use App\Models\Entity;
use App\Models\EntityLevel;
use App\Models\FinancieroServicePrincipal;
use App\Models\FinancieroServiceToken;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\IdentityMembership;
use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\Tenant;
use App\Office\Models\Authorization\Permission;
use App\Office\Models\Authorization\Role;
use App\Office\Models\EntitySetting;
use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Models\HumanResources\PayrollSheetEntry;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveElimination;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationItem;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationObservation;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFileGrant;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransfer;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransferItem;
use App\Office\Models\Mipg\DocumentManagement\RetentionDocumentType;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;
use App\Office\Models\Mipg\InternalAudit\ActionProgress;
use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\AuditMember;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\AuditPlanRating;
use App\Office\Models\Mipg\InternalAudit\AuditReport;
use App\Office\Models\Mipg\InternalAudit\AuditRisk;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\Mipg\InternalAudit\LegalReport;
use App\Office\Models\Mipg\InternalAudit\LegalReportKind;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentSetting;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentVersion;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Models\OfficeUser;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\EntityElectronicPaymentSetting;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPostingAttempt;
use App\Office\Models\Treasury\FiscalUnit;
use App\Office\Models\Treasury\FiscalUnitRange;
use App\Office\Models\Treasury\FiscalUnitValue;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\IcaTax;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyDataImportResult;
use App\Office\Models\Treasury\PropertyDataImportResultDetail;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptCap;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Office\Models\Treasury\PropertyTax\InterestDiscount;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Models\Treasury\PropertyType;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\InternalAudit\InternalAuditAccess;
use App\Services\Pdf\DomPdfDriver;
use App\Services\PiiRedactor;
use App\Site\Models\Client;
use App\Site\Models\ContactMessage;
use App\Site\Models\EntityLink;
use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use App\Site\Models\InterestLink;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Publication;
use App\Site\Models\Service;
use App\Site\Models\SiteVisit;
use App\Site\Models\SupportPhone;
use App\Site\Support\SiteSsrGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Inertia\Ssr\Gateway;
use Laravel\Pennant\Feature;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PiiRedactor::class);

        // Resolved for each action, once somebody has signed in.
        $this->app->bind(ArchiveAccess::class, fn (): ArchiveAccess => ArchiveAccess::of(Auth::guard('office')->user()));
        $this->app->bind(InternalAuditAccess::class, fn (): InternalAuditAccess => InternalAuditAccess::of(Auth::guard('office')->user()));

        // Only the Site is rendered on the server (see SiteSsrGateway).
        $this->app->singleton(SiteSsrGateway::class);
        $this->app->bind(Gateway::class, SiteSsrGateway::class);

        // Resolved here, before tenancy suffixes storage_path(), so every tenant shares one font cache.
        $fontCachePath = storage_path('fonts');

        $this->app->singleton('laravel-pdf.driver.dompdf', fn (): DomPdfDriver => new DomPdfDriver(
            config('laravel-pdf.dompdf', []),
            $fontCachePath,
            resource_path('fonts'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('visual') && config('app.visual_frozen_now')) {
            Carbon::setTestNow(config('app.visual_frozen_now'));
        }

        Model::preventSilentlyDiscardingAttributes(app()->isLocal() || app()->runningUnitTests());

        TenantFeature::define();

        Relation::enforceMorphMap(self::morphMap());

        // PDF templates print the entity's legal name, address and contact
        // details. A partial inherits the variable from the view that includes
        // it, so the settings row is read once per rendered document.
        View::composer('pdf.*', function (\Illuminate\View\View $view): void {
            if (! array_key_exists('entitySettings', $view->getData())) {
                $view->with('entitySettings', tenancy()->initialized ? EntitySetting::current() : new EntitySetting);
            }
        });

        foreach (OfficeModule::cases() as $module) {
            Feature::define($module->featureName(), fn (mixed $scope): bool => true);
        }

        // Unknown tenant hosts land on the Site home (central domain), or on
        // main's welcome page while the Site is dark (App\Site\Support\SiteDomains).
        InitializeTenancyByDomain::$onFail = function (\Exception $e) {
            return Route::has('site.home')
                ? to_route('site.home')
                : to_route('admin.welcome')->with('error', 'No tenant identified for the current domain, '.$e->getMessage());
        };
    }

    /**
     * Stable aliases stored in polymorphic `*_type` columns instead of class
     * names, so moving or renaming a model never requires a data migration.
     * Every Eloquent model in the application must be listed here.
     *
     * @return array<string, class-string<Model>>
     */
    public static function morphMap(): array
    {
        return [
            'account_statement' => AccountStatement::class,
            'admin_command_run' => AdminCommandRun::class,
            'admin_user' => AdminUser::class,
            'agreement' => Agreement::class,
            'agreement_installment' => AgreementInstallment::class,
            'agreement_payment' => AgreementPayment::class,
            'archive_document' => ArchiveDocument::class,
            'archive_elimination' => ArchiveElimination::class,
            'archive_elimination_item' => ArchiveEliminationItem::class,
            'archive_elimination_observation' => ArchiveEliminationObservation::class,
            'archive_file' => ArchiveFile::class,
            'archive_file_grant' => ArchiveFileGrant::class,
            'archive_loan' => ArchiveLoan::class,
            'archive_location' => ArchiveLocation::class,
            'archive_transfer' => ArchiveTransfer::class,
            'archive_transfer_item' => ArchiveTransferItem::class,
            'assessment' => Assessment::class,
            'action_progress' => ActionProgress::class,
            'legal_report' => LegalReport::class,
            'legal_report_kind' => LegalReportKind::class,
            'improvement_action' => ImprovementAction::class,
            'improvement_plan' => ImprovementPlan::class,
            'audit_document' => AuditDocument::class,
            'audit_finding' => AuditFinding::class,
            'audit_member' => AuditMember::class,
            'audit_plan' => AuditPlan::class,
            'audit_plan_activity' => AuditPlanActivity::class,
            'audit_plan_rating' => AuditPlanRating::class,
            'audit_report' => AuditReport::class,
            'audit_risk' => AuditRisk::class,
            'audit_test' => AuditTest::class,
            'audit_unit' => AuditUnit::class,
            'assessment_detail' => AssessmentDetail::class,
            'authorized_invoice' => AuthorizedInvoice::class,
            'clearance_certificate' => ClearanceCertificate::class,
            'client' => Client::class,
            'concept' => Concept::class,
            'concept_cap' => ConceptCap::class,
            'concept_rate' => ConceptRate::class,
            'concept_rate_filter' => ConceptRateFilter::class,
            'contact_message' => ContactMessage::class,
            'counter_user' => CounterUser::class,
            'document_setting' => DocumentSetting::class,
            'economic_destination' => EconomicDestination::class,
            'electronic_payment' => ElectronicPayment::class,
            'electronic_payment_setting' => ElectronicPaymentSetting::class,
            'entity_electronic_payment_setting' => EntityElectronicPaymentSetting::class,
            'entity' => Entity::class,
            'entity_level' => EntityLevel::class,
            'entity_link' => EntityLink::class,
            'entity_setting' => EntitySetting::class,
            'exemption' => Exemption::class,
            'financiero_bridge_state' => FinancieroBridgeState::class,
            'financiero_difference' => FinancieroDifference::class,
            'financiero_posting' => FinancieroPosting::class,
            'financiero_posting_attempt' => FinancieroPostingAttempt::class,
            'financiero_service_principal' => FinancieroServicePrincipal::class,
            'financiero_service_token' => FinancieroServiceToken::class,
            'fiscal_unit' => FiscalUnit::class,
            'fiscal_unit_range' => FiscalUnitRange::class,
            'fiscal_unit_value' => FiscalUnitValue::class,
            'forgiveness' => Forgiveness::class,
            'help_article' => HelpArticle::class,
            'help_module' => HelpModule::class,
            'ica_payment' => IcaPayment::class,
            'ica_tax_access_code' => IcaTax\AccessCode::class,
            'ica_tax_concept' => IcaTax\Concept::class,
            'ica_tax_concept_rate' => IcaTax\ConceptRate::class,
            'ica_tax_declaration' => IcaTax\Declaration::class,
            'ica_tax_declaration_activity' => IcaTax\DeclarationActivity::class,
            'ica_tax_declaration_line' => IcaTax\DeclarationLine::class,
            'ica_tax_declaration_sanction' => IcaTax\DeclarationSanction::class,
            'ica_tax_declaration_signature' => IcaTax\DeclarationSignature::class,
            'ica_tax_discount' => IcaTax\Discount::class,
            'ica_tax_due_date' => IcaTax\DueDate::class,
            'ica_tax_economic_activity' => IcaTax\EconomicActivity::class,
            'ica_tax_economic_activity_rate' => IcaTax\EconomicActivityRate::class,
            'ica_tax_establishment' => IcaTax\Establishment::class,
            'ica_tax_establishment_activity' => IcaTax\EstablishmentActivity::class,
            'ica_tax_payment_slip' => IcaTax\PaymentSlip::class,
            'ica_tax_registration_request' => IcaTax\RegistrationRequest::class,
            'ica_tax_representation' => IcaTax\Representation::class,
            'ica_tax_sanction_rule' => IcaTax\SanctionRule::class,
            'ica_tax_simple_regime_transfer' => IcaTax\SimpleRegimeTransfer::class,
            'ica_tax_taxpayer' => IcaTax\Taxpayer::class,
            'ica_tax_taxpayer_representative' => IcaTax\TaxpayerRepresentative::class,
            'ica_tax_withholding_detail' => IcaTax\WithholdingDetail::class,
            'ica_tax_year_setting' => IcaTax\YearSetting::class,
            'identity_access_request' => IdentityAccessRequest::class,
            'identity_account' => IdentityAccount::class,
            'identity_financiero_user' => IdentityFinancieroUser::class,
            'identity_membership' => IdentityMembership::class,
            'incentive_discount' => IncentiveDiscount::class,
            'interest_discount' => InterestDiscount::class,
            'interest_rate' => InterestRate::class,
            'interest_link' => InterestLink::class,
            'information_request' => InformationRequest::class,
            'internal_audit' => InternalAudit::class,
            'invoice' => Invoice::class,
            'ledger_event' => LedgerEvent::class,
            'mass_account_statement_generation' => MassAccountStatementGeneration::class,
            'oauth_access_token' => OAuthAccessToken::class,
            'oauth_authorization_code' => OAuthAuthorizationCode::class,
            'oauth_client' => OAuthClient::class,
            'office_user' => OfficeUser::class,
            'party' => Party::class,
            'payment_receipt' => PaymentReceipt::class,
            'payroll_sheet' => PayrollSheet::class,
            'payroll_sheet_entry' => PayrollSheetEntry::class,
            'permission' => Permission::class,
            'persuasive_invoice' => PersuasiveInvoice::class,
            'persuasive_invoice_generation' => PersuasiveInvoiceGeneration::class,
            'privacy_policy_version' => PrivacyPolicyVersion::class,
            'product_module' => ProductModule::class,
            'property' => Property::class,
            'property_data_import_result' => PropertyDataImportResult::class,
            'property_data_import_result_detail' => PropertyDataImportResultDetail::class,
            'property_mutation' => PropertyMutation::class,
            'property_mutation_effect' => PropertyMutationEffect::class,
            'property_mutation_issue' => PropertyMutationIssue::class,
            'property_mutation_line' => PropertyMutationLine::class,
            'property_mutation_line_owner' => PropertyMutationLineOwner::class,
            'property_owner' => PropertyOwner::class,
            'property_record' => PropertyRecord::class,
            'property_type' => PropertyType::class,
            'publication' => Publication::class,
            'quality_document' => QualityDocument::class,
            'quality_document_setting' => QualityDocumentSetting::class,
            'quality_document_type' => QualityDocumentType::class,
            'quality_document_version' => QualityDocumentVersion::class,
            'quality_policy' => QualityPolicy::class,
            'quality_process' => QualityProcess::class,
            'role' => Role::class,
            'service' => Service::class,
            'site_visit' => SiteVisit::class,
            'statute' => Statute::class,
            'support_phone' => SupportPhone::class,
            'taxpayer_account' => TaxpayerAccount::class,
            'tenant' => Tenant::class,
            'transaction' => Transaction::class,
            'transaction_line' => TransactionLine::class,
            'retention_document_type' => RetentionDocumentType::class,
            'retention_schedule' => RetentionSchedule::class,
            'retention_series' => RetentionSeries::class,
        ];
    }
}

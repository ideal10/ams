<?php

namespace App\Providers;

use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Admin\Models\AdminUser;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Public\Models\PublicUser;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Models\Treasury\PropertyTax\Exemption;
use App\Models\FinancieroServicePrincipal;
use App\Models\FinancieroServiceToken;
use App\Private\Models\Treasury\FiscalUnit;
use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\FiscalUnitValue;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Models\Treasury\IcaPayment;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Models\HumanResources\PayrollSheetEntry;
use App\Private\Models\Authorization\Permission;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Models\Treasury\PropertyDataImportResultDetail;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Models\Authorization\Role;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Models\Tenant;
use App\Services\Pdf\DomPdfDriver;
use App\Services\PiiRedactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PiiRedactor::class);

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
        Model::preventSilentlyDiscardingAttributes(app()->isLocal() || app()->runningUnitTests());

        Relation::enforceMorphMap(self::morphMap());

        InitializeTenancyByDomain::$onFail = function (\Exception $e) {
            return to_route('admin.welcome')->with('error', 'No tenant identified for the current domain, '.$e->getMessage());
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
            'admin_user' => AdminUser::class,
            'agreement' => Agreement::class,
            'agreement_installment' => AgreementInstallment::class,
            'agreement_payment' => AgreementPayment::class,
            'assessment' => Assessment::class,
            'assessment_detail' => AssessmentDetail::class,
            'authorized_invoice' => AuthorizedInvoice::class,
            'clearance_certificate' => ClearanceCertificate::class,
            'concept' => Concept::class,
            'concept_cap' => ConceptCap::class,
            'concept_rate' => ConceptRate::class,
            'concept_rate_filter' => ConceptRateFilter::class,
            'counter_user' => PublicUser::class,
            'document_setting' => DocumentSetting::class,
            'economic_destination' => EconomicDestination::class,
            'electronic_payment' => ElectronicPayment::class,
            'electronic_payment_setting' => ElectronicPaymentSetting::class,
            'exemption' => Exemption::class,
            'financiero_service_principal' => FinancieroServicePrincipal::class,
            'financiero_service_token' => FinancieroServiceToken::class,
            'fiscal_unit' => FiscalUnit::class,
            'fiscal_unit_range' => FiscalUnitRange::class,
            'fiscal_unit_value' => FiscalUnitValue::class,
            'forgiveness' => Forgiveness::class,
            'ica_payment' => IcaPayment::class,
            'incentive_discount' => IncentiveDiscount::class,
            'interest_discount' => InterestDiscount::class,
            'interest_rate' => InterestRate::class,
            'invoice' => Invoice::class,
            'mass_account_statement_generation' => MassAccountStatementGeneration::class,
            'office_user' => PrivateUser::class,
            'payment_receipt' => PaymentReceipt::class,
            'payroll_sheet' => PayrollSheet::class,
            'payroll_sheet_entry' => PayrollSheetEntry::class,
            'permission' => Permission::class,
            'persuasive_invoice' => PersuasiveInvoice::class,
            'persuasive_invoice_generation' => PersuasiveInvoiceGeneration::class,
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
            'role' => Role::class,
            'statute' => Statute::class,
            'tenant' => Tenant::class,
        ];
    }
}

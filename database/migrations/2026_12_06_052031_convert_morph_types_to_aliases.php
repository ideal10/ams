<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the class names stored in the central polymorphic `*_type` columns
 * with the stable aliases registered in `AppServiceProvider::morphMap()`.
 *
 * The class names are literal strings on purpose: they are the names that were
 * persisted before the morph map existed, and they must keep matching after the
 * models are moved or renamed.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const array TYPES = [
        'App\\Private\\Models\\Treasury\\PropertyTax\\AccountStatement' => 'account_statement',
        'App\\Admin\\Models\\AdminUser' => 'admin_user',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Agreement' => 'agreement',
        'App\\Private\\Models\\Treasury\\PropertyTax\\AgreementInstallment' => 'agreement_installment',
        'App\\Private\\Models\\Treasury\\PropertyTax\\AgreementPayment' => 'agreement_payment',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Assessment' => 'assessment',
        'App\\Private\\Models\\Treasury\\PropertyTax\\AssessmentDetail' => 'assessment_detail',
        'App\\Private\\Models\\Treasury\\PropertyTax\\AuthorizedInvoice' => 'authorized_invoice',
        'App\\Private\\Models\\Treasury\\PropertyTax\\ClearanceCertificate' => 'clearance_certificate',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Concept' => 'concept',
        'App\\Private\\Models\\Treasury\\PropertyTax\\ConceptCap' => 'concept_cap',
        'App\\Private\\Models\\Treasury\\PropertyTax\\ConceptRate' => 'concept_rate',
        'App\\Private\\Models\\Treasury\\PropertyTax\\ConceptRateFilter' => 'concept_rate_filter',
        'App\\Public\\Models\\PublicUser' => 'counter_user',
        'App\\Private\\Models\\Treasury\\PropertyTax\\DocumentSetting' => 'document_setting',
        'App\\Private\\Models\\Treasury\\PropertyTax\\EconomicDestination' => 'economic_destination',
        'App\\Private\\Models\\Treasury\\ElectronicPayment' => 'electronic_payment',
        'App\\Admin\\Models\\ElectronicPaymentSetting' => 'electronic_payment_setting',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Exemption' => 'exemption',
        'App\\Models\\FinancieroServicePrincipal' => 'financiero_service_principal',
        'App\\Models\\FinancieroServiceToken' => 'financiero_service_token',
        'App\\Private\\Models\\Treasury\\FiscalUnit' => 'fiscal_unit',
        'App\\Private\\Models\\Treasury\\FiscalUnitRange' => 'fiscal_unit_range',
        'App\\Private\\Models\\Treasury\\FiscalUnitValue' => 'fiscal_unit_value',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Forgiveness' => 'forgiveness',
        'App\\Private\\Models\\Treasury\\IcaPayment' => 'ica_payment',
        'App\\Private\\Models\\Treasury\\PropertyTax\\IncentiveDiscount' => 'incentive_discount',
        'App\\Private\\Models\\Treasury\\PropertyTax\\InterestDiscount' => 'interest_discount',
        'App\\Private\\Models\\Treasury\\InterestRate' => 'interest_rate',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Invoice' => 'invoice',
        'App\\Private\\Models\\Treasury\\PropertyTax\\MassAccountStatementGeneration' => 'mass_account_statement_generation',
        'App\\Private\\Models\\PrivateUser' => 'office_user',
        'App\\Private\\Models\\Treasury\\PropertyTax\\PaymentReceipt' => 'payment_receipt',
        'App\\Private\\Models\\HumanResources\\PayrollSheet' => 'payroll_sheet',
        'App\\Private\\Models\\HumanResources\\PayrollSheetEntry' => 'payroll_sheet_entry',
        'App\\Private\\Models\\Authorization\\Permission' => 'permission',
        'App\\Private\\Models\\Treasury\\PropertyTax\\PersuasiveInvoice' => 'persuasive_invoice',
        'App\\Private\\Models\\Treasury\\PropertyTax\\PersuasiveInvoiceGeneration' => 'persuasive_invoice_generation',
        'App\\Private\\Models\\Treasury\\Property' => 'property',
        'App\\Private\\Models\\Treasury\\PropertyDataImportResult' => 'property_data_import_result',
        'App\\Private\\Models\\Treasury\\PropertyDataImportResultDetail' => 'property_data_import_result_detail',
        'App\\Private\\Models\\Treasury\\PropertyMutation\\PropertyMutation' => 'property_mutation',
        'App\\Private\\Models\\Treasury\\PropertyMutation\\PropertyMutationEffect' => 'property_mutation_effect',
        'App\\Private\\Models\\Treasury\\PropertyMutation\\PropertyMutationIssue' => 'property_mutation_issue',
        'App\\Private\\Models\\Treasury\\PropertyMutation\\PropertyMutationLine' => 'property_mutation_line',
        'App\\Private\\Models\\Treasury\\PropertyMutation\\PropertyMutationLineOwner' => 'property_mutation_line_owner',
        'App\\Private\\Models\\Treasury\\PropertyOwner' => 'property_owner',
        'App\\Private\\Models\\Treasury\\PropertyRecord' => 'property_record',
        'App\\Private\\Models\\Treasury\\PropertyType' => 'property_type',
        'App\\Private\\Models\\Authorization\\Role' => 'role',
        'App\\Private\\Models\\Treasury\\PropertyTax\\Statute' => 'statute',
        'App\\Models\\Tenant' => 'tenant',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const array COLUMNS = [
        'activity_log' => ['subject_type', 'causer_type'],
        'personal_access_tokens' => ['tokenable_type'],
    ];

    public function up(): void
    {
        $this->rewrite(self::TYPES);
    }

    public function down(): void
    {
        $this->rewrite(array_flip(self::TYPES));
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function rewrite(array $replacements): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach ($replacements as $from => $to) {
                    DB::table($table)->where($column, $from)->update([$column => $to]);
                }
            }
        }
    }
};

<?php

namespace App\Office\Navigation;

use App\Enums\TenantFeature;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;

/**
 * The full staff navigation, one navbar per module, before it is filtered by
 * what the current user may reach. Item labels live in
 * `lang/es_CO/office.php` under `navigation.{key}`.
 */
class OfficeNavigation
{
    /**
     * @return list<NavigationModule>
     */
    public static function modules(): array
    {
        return [
            self::treasury(),
            self::humanResources(),
            ...(self::featureActive(TenantFeature::DocumentManagement) || self::featureActive(TenantFeature::InternalAudit) || self::featureActive(TenantFeature::QualityDocuments) ? [self::mipg()] : []),
            self::administration(),
        ];
    }

    private static function treasury(): NavigationModule
    {
        $treasury = 'office.treasury.';
        $settings = $treasury.'property_tax_settings.';

        return new NavigationModule('treasury', $treasury.'index', [$treasury], 'bank', [
            NavigationItem::link('home', $treasury.'index'),

            NavigationItem::group('property_tax', [
                NavigationItem::link('properties', $treasury.'properties.index'),
                NavigationItem::group('documents', [
                    NavigationItem::link('invoices', $treasury.'invoices.index'),
                    NavigationItem::link('authorized_invoices', $treasury.'authorized_invoices.index'),
                    NavigationItem::link('persuasive_invoices', $treasury.'persuasive_invoices.index'),
                    NavigationItem::link('account_statements', $treasury.'account_statements.index'),
                    NavigationItem::link('clearance_certificates', $treasury.'clearance_certificates.index'),
                    NavigationItem::link('agreements', $treasury.'agreements.index'),
                ]),
                NavigationItem::group('administrative_acts', [
                    NavigationItem::link('forgiveness', $treasury.'forgiveness.index'),
                    NavigationItem::link('exemptions', $treasury.'exemptions.index'),
                    NavigationItem::link('property_mutations', $treasury.'property_mutations.index'),
                ]),
            ]),

            NavigationItem::group('property_tax_processes', [
                ...(self::massPersuasiveInvoiceGenerationEnabled() ? [
                    NavigationItem::link('persuasive_invoice_generations', $treasury.'persuasive_invoice_generations.index'),
                ] : []),
                NavigationItem::link('mass_account_statement_generations', $treasury.'mass_account_statement_generations.index'),
                NavigationItem::divider(),
                NavigationItem::link('property_data_imports', $treasury.'property_data_imports.index'),
                NavigationItem::link('notifications', $treasury.'notifications.index'),
            ]),

            ...(self::featureActive(TenantFeature::IcaTax) ? [
                NavigationItem::group('ica_tax', [
                    NavigationItem::link('ica_declarations', $treasury.'ica_declarations.index'),
                    NavigationItem::link('ica_taxpayers', $treasury.'ica_taxpayers.index'),
                    NavigationItem::link('ica_simple_transfers', $treasury.'ica_simple_transfers.index'),
                    NavigationItem::link('ica_portal', $treasury.'ica_portal.requests'),
                    NavigationItem::link('ica_reports', $treasury.'ica_reports.index'),
                ]),
            ] : []),

            // What is not of one tax only.
            NavigationItem::group('collections', [
                NavigationItem::link('electronic_payments', $treasury.'electronic_payments.index'),
                NavigationItem::link('agreement_installment_payments', $treasury.'agreement_installment_payments.index'),
                ...(self::featureActive(TenantFeature::TreasuryLedger) ? [
                    NavigationItem::link('taxpayer_accounts', $treasury.'taxpayer_accounts.index'),
                ] : []),
                NavigationItem::link('financiero_postings', $treasury.'financiero_postings.index'),
            ]),

            NavigationItem::group('settings', [
                NavigationItem::group('property_tax_settings', [
                    NavigationItem::link('statutes', $settings.'statutes.index'),
                    NavigationItem::link('concepts', $settings.'concepts.index'),
                    NavigationItem::link('concept_rate_filters', $settings.'concept_rate_filters.index'),
                    NavigationItem::link('concept_caps', $settings.'concept_caps.index'),
                    NavigationItem::link('economic_destinations', $settings.'economic_destinations.index'),
                    NavigationItem::link('property_types', $settings.'property_types.index'),
                    NavigationItem::link('incentive_discounts', $settings.'incentive_discounts.index'),
                    NavigationItem::link('interest_discounts', $settings.'interest_discounts.index'),
                    NavigationItem::link('persuasive_invoice_template', $settings.'persuasive_invoice_template.edit'),
                    NavigationItem::link('document_settings', $settings.'document_settings.edit'),
                ]),
                ...(self::featureActive(TenantFeature::IcaTax) ? [
                    NavigationItem::group('ica_settings', [
                        NavigationItem::link('ica_tax_settings', $treasury.'ica_tax_settings.index'),
                    ]),
                ] : []),
                NavigationItem::group('general_settings', [
                    NavigationItem::link('interest_rates', $treasury.'interest_rates.index'),
                    NavigationItem::link('fiscal_units', $treasury.'fiscal_units.index'),
                ]),
            ]),

            // Developer tools: the routes themselves answer 404 unless `app.debug` is on.
            ...(config('app.debug') ? [
                NavigationItem::group('debugging', [
                    NavigationItem::link(
                        'calculation_debug',
                        $treasury.'calculation_debug.index',
                        alsoRequires: $treasury.'properties.search',
                        activeRoutes: [$treasury.'properties.calculation_debug'],
                    ),
                ]),
            ] : []),
        ]);
    }

    /**
     * Whether the tenant turned the feature on (Pennant caches it for the
     * request). Outside a tenant there is nothing to read, so the link stays.
     */
    private static function featureActive(TenantFeature $feature): bool
    {
        return ! tenancy()->initialized || $feature->active();
    }

    /**
     * Whether the tenant generates persuasive invoices in mass generation
     * runs, read once per request since the navigation is built several times.
     * Outside a tenant there is nothing to read, so the link stays.
     */
    private static function massPersuasiveInvoiceGenerationEnabled(): bool
    {
        if (! tenancy()->initialized) {
            return true;
        }

        return once(fn (): bool => DocumentSetting::current()->persuasiveInvoiceGenerationMode()->allowsMass());
    }

    private static function humanResources(): NavigationModule
    {
        return new NavigationModule(
            'human_resources',
            'office.human_resources.index',
            ['office.human_resources.', 'office.payroll_sheets.', 'office.payroll_sheet_formats.'],
            'people',
            [
                NavigationItem::link('home', 'office.human_resources.index'),
                NavigationItem::link('payroll_sheets', 'office.payroll_sheets.index'),
            ],
        );
    }

    private static function mipg(): NavigationModule
    {
        $mipg = 'office.mipg.';
        $prefix = $mipg.'document_management.';
        $audit = $mipg.'internal_audit.';
        $hasDocuments = self::featureActive(TenantFeature::DocumentManagement);
        $hasAudit = self::featureActive(TenantFeature::InternalAudit);
        $hasQuality = self::featureActive(TenantFeature::QualityDocuments);

        return new NavigationModule('mipg', $mipg.'index', [$mipg], 'archive', [
            NavigationItem::link('home', $mipg.'index'),
            ...($hasDocuments ? [NavigationItem::group('document_management', [
                NavigationItem::link('archive_files', $prefix.'archive_files.index'),
                NavigationItem::link('central_archive', $prefix.'central_archive.index'),
                NavigationItem::link('document_inventory', $prefix.'inventory.index'),
                NavigationItem::link('archive_loans', $prefix.'loans.index'),
                NavigationItem::link('archive_transfers', $prefix.'transfers.index'),
                NavigationItem::link('archive_eliminations', $prefix.'eliminations.index'),
            ])] : []),
            ...($hasQuality ? [NavigationItem::group('quality', [
                NavigationItem::link('process_map', $mipg.'process_map.index'),
                NavigationItem::link('quality_documents', $mipg.'quality_documents.index'),
                NavigationItem::link('quality_changes', $mipg.'quality_documents.changes'),
            ])] : []),
            ...($hasAudit ? [NavigationItem::group('internal_audit', [
                NavigationItem::link('audit_units', $audit.'units.index'),
                NavigationItem::link('audit_plans', $audit.'plans.index'),
                NavigationItem::link('internal_audits', $audit.'audits.index'),
                NavigationItem::link('improvement_plans', $audit.'improvement_plans.index'),
                NavigationItem::link('legal_reports', $audit.'legal_reports.index'),
                NavigationItem::link('my_audits', $audit.'my_audits.index'),
            ])] : []),
            NavigationItem::group('settings', [
                ...($hasDocuments ? [
                    NavigationItem::link('retention_schedules', $prefix.'retention_schedules.index'),
                    NavigationItem::link('archive_locations', $prefix.'locations.index'),
                ] : []),
                ...($hasAudit || $hasQuality ? [NavigationItem::link('processes', $mipg.'processes.index')] : []),
                ...($hasQuality ? [NavigationItem::link('quality_document_types', $mipg.'quality_document_types.index')] : []),
            ]),
        ]);
    }

    private static function administration(): NavigationModule
    {
        return new NavigationModule(
            'administration',
            'office.administration.index',
            ['office.administration.', 'office.authorization.', 'office.audit.'],
            'shield-lock',
            [
                NavigationItem::link('home', 'office.administration.index'),
                NavigationItem::link('roles', 'office.authorization.roles.index'),
                NavigationItem::link('users', 'office.authorization.users.index'),
                ...(self::featureActive(TenantFeature::TenantSettings) ? [
                    NavigationItem::link('entity_settings', 'office.authorization.entity_settings.edit'),
                ] : []),
                NavigationItem::link('activity_log', 'office.audit.activity_log.index'),
            ],
        );
    }
}

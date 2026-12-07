<?php

namespace App\Private\Navigation;

use App\Private\Models\Treasury\PropertyTax\DocumentSetting;

/**
 * The full staff navigation, one navbar per module, before it is filtered by
 * what the current user may reach. Item labels live in
 * `lang/es_CO/private.php` under `navigation.{key}`.
 */
class PrivateNavigation
{
    /**
     * @return list<NavigationModule>
     */
    public static function modules(): array
    {
        return [
            self::treasury(),
            self::humanResources(),
            self::administration(),
        ];
    }

    private static function treasury(): NavigationModule
    {
        $treasury = 'private.treasury.';
        $settings = $treasury.'property_tax_settings.';

        return new NavigationModule('treasury', $treasury.'index', [$treasury], 'bank', [
            NavigationItem::link('home', $treasury.'index', action: 'goToModuleIndex'),
            NavigationItem::link('properties', $treasury.'properties.index'),

            NavigationItem::group('documents', [
                NavigationItem::link('invoices', $treasury.'invoices.index'),
                NavigationItem::link('account_statements', $treasury.'account_statements.index'),
                NavigationItem::link('clearance_certificates', $treasury.'clearance_certificates.index'),
                NavigationItem::link('authorized_invoices', $treasury.'authorized_invoices.index'),
                NavigationItem::divider(),
                NavigationItem::link('persuasive_invoices', $treasury.'persuasive_invoices.index'),
                NavigationItem::link('agreements', $treasury.'agreements.index'),
                NavigationItem::link('agreement_installment_payments', $treasury.'agreement_installment_payments.index'),
            ]),

            NavigationItem::group('administrative_acts', [
                NavigationItem::link('forgiveness', $treasury.'forgiveness.index'),
                NavigationItem::link('exemptions', $treasury.'exemptions.index'),
                NavigationItem::divider(),
                NavigationItem::link('property_mutations', $treasury.'property_mutations.index'),
            ]),

            NavigationItem::group('processes', [
                ...(self::massPersuasiveInvoiceGenerationEnabled() ? [
                    NavigationItem::link('persuasive_invoice_generations', $treasury.'persuasive_invoice_generations.index'),
                ] : []),
                NavigationItem::link('mass_account_statement_generations', $treasury.'mass_account_statement_generations.index'),
                NavigationItem::divider(),
                NavigationItem::link('property_data_imports', $treasury.'property_data_imports.index'),
                NavigationItem::link('notifications', $treasury.'notifications.index'),
            ]),

            NavigationItem::group('settings', [
                NavigationItem::link('statutes', $settings.'statutes.index'),
                NavigationItem::link('concepts', $settings.'concepts.index'),
                NavigationItem::link('concept_rate_filters', $settings.'concept_rate_filters.index'),
                NavigationItem::link('concept_caps', $settings.'concept_caps.index'),
                NavigationItem::divider(),
                NavigationItem::link('economic_destinations', $settings.'economic_destinations.index'),
                NavigationItem::link('property_types', $settings.'property_types.index'),
                NavigationItem::divider(),
                NavigationItem::link('incentive_discounts', $settings.'incentive_discounts.index'),
                NavigationItem::link('interest_discounts', $settings.'interest_discounts.index'),
                NavigationItem::divider(),
                NavigationItem::link('interest_rates', $treasury.'interest_rates.index'),
                NavigationItem::link('fiscal_units', $treasury.'fiscal_units.index'),
                NavigationItem::divider(),
                NavigationItem::link('persuasive_invoice_template', $settings.'persuasive_invoice_template.edit'),
                NavigationItem::link('document_settings', $settings.'document_settings.edit'),
            ]),

            // Developer tools: the routes themselves answer 404 unless `app.debug` is on.
            ...(config('app.debug') ? [
                NavigationItem::group('debugging', [
                    NavigationItem::link(
                        'calculation_debug',
                        $treasury.'properties.index',
                        query: ['to_route' => $treasury.'properties.calculation_debug'],
                        alsoRequires: $treasury.'properties.calculation_debug',
                        activeRoutes: [$treasury.'properties.calculation_debug'],
                    ),
                ]),
            ] : []),
        ]);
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
            'private.human_resources.index',
            ['private.human_resources.', 'private.payroll_sheets.', 'private.payroll_sheet_formats.'],
            'people',
            [
                NavigationItem::link('home', 'private.human_resources.index'),
                NavigationItem::link('payroll_sheets', 'private.payroll_sheets.index'),
            ],
        );
    }

    private static function administration(): NavigationModule
    {
        return new NavigationModule(
            'administration',
            'private.administration.index',
            ['private.administration.', 'private.authorization.', 'private.audit.'],
            'shield-lock',
            [
                NavigationItem::link('home', 'private.administration.index'),
                NavigationItem::link('roles', 'private.authorization.roles.index'),
                NavigationItem::link('users', 'private.authorization.users.index'),
                NavigationItem::link('activity_log', 'private.audit.activity_log.index'),
            ],
        );
    }
}

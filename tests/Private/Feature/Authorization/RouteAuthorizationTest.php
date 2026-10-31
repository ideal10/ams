<?php

namespace Tests\Private\Feature\Authorization;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class RouteAuthorizationTest extends TenantTestCase
{
    /**
     * @return array<string, array{0: string, 1: Permission}>
     */
    public static function representativeRoutes(): array
    {
        return [
            'treasury index' => ['private.treasury.index', Permission::InvoicesView],
            'human resources index' => ['private.human_resources.index', Permission::PayrollSheetsView],
            'administration index' => ['private.administration.index', Permission::ActivityLogView],
            'fiscal units' => ['private.treasury.fiscal_units.index', Permission::FiscalUnitsView],
            'interest rates' => ['private.treasury.interest_rates.index', Permission::InterestRatesView],
            'properties' => ['private.treasury.properties.index', Permission::PropertiesView],
            'invoices' => ['private.treasury.invoices.index', Permission::InvoicesView],
            'account statements' => ['private.treasury.account_statements.index', Permission::AccountStatementsView],
            'agreements' => ['private.treasury.agreements.index', Permission::AgreementsView],
            'agreement installment payments' => ['private.treasury.agreement_installment_payments.index', Permission::AgreementInstallmentPaymentsView],
            'persuasive generations' => ['private.treasury.persuasive_invoice_generations.index', Permission::PersuasiveInvoiceGenerationsView],
            'statutes' => ['private.treasury.property_tax_settings.statutes.index', Permission::StatutesView],
            'ica tax home' => ['private.treasury.ica_tax.index', Permission::IcaTaxAccess],
            'ica declarations' => ['private.treasury.ica_tax.declarations.index', Permission::IcaDeclarationsView],
            'ica economic activities' => ['private.treasury.ica_tax_settings.economic_activities.index', Permission::IcaEconomicActivitiesView],
            'ica concepts' => ['private.treasury.ica_tax_settings.concepts.index', Permission::IcaConceptsView],
            'ica sanctions' => ['private.treasury.ica_tax_settings.sanctions.index', Permission::IcaSanctionsView],
            'payroll sheets' => ['private.payroll_sheets.index', Permission::PayrollSheetsView],
        ];
    }

    #[DataProvider('representativeRoutes')]
    public function test_user_without_permission_gets_forbidden(string $routeName, Permission $permission): void
    {
        $user = PrivateUser::factory()->withoutRoles()->create();

        $this->actingAs($user, 'private')->get(route($routeName))->assertForbidden();
    }

    #[DataProvider('representativeRoutes')]
    public function test_user_with_permission_is_not_forbidden(string $routeName, Permission $permission): void
    {
        $user = PrivateUser::factory()->withPermissions($permission)->create();

        $this->assertNotSame(403, $this->actingAs($user, 'private')->get(route($routeName))->getStatusCode());
    }

    public function test_write_routes_need_their_own_permission(): void
    {
        $viewer = PrivateUser::factory()->withPermissions(Permission::FiscalUnitsView)->create();

        $this->actingAs($viewer, 'private')
            ->post(route('private.treasury.fiscal_units.store'), [])
            ->assertForbidden();
    }

    public function test_super_admin_can_reach_every_representative_route(): void
    {
        $user = PrivateUser::factory()->create();

        foreach (self::representativeRoutes() as [$routeName]) {
            $this->assertNotSame(403, $this->actingAs($user, 'private')->get(route($routeName))->getStatusCode(), $routeName);
        }
    }

    public function test_role_limits_access_to_its_permissions(): void
    {
        $clerk = PrivateUser::factory()->withRole(RoleName::BillingClerk)->create();

        $this->actingAs($clerk, 'private');

        $this->assertNotSame(403, $this->get(route('private.treasury.invoices.index'))->getStatusCode());
        $this->get(route('private.treasury.property_tax_settings.statutes.index'))->assertForbidden();
    }

    public function test_permission_cache_key_follows_the_active_tenant(): void
    {
        $this->assertSame('spatie.permission.cache.'.$this->tenantId, config('permission.cache.key'));

        tenancy()->end();

        $this->assertSame('spatie.permission.cache', config('permission.cache.key'));

        tenancy()->initialize($this->tenant);
    }
}

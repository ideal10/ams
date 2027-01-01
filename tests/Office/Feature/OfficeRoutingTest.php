<?php

namespace Tests\Office\Feature;

use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use App\Office\Http\Middleware\Authenticate;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class OfficeRoutingTest extends TestCase
{
    public function test_office_routes_are_registered_under_office_prefix(): void
    {
        $this->assertSame('office/login', $this->routeByName('office.login')->uri());
        $this->assertSame('office/logout', $this->routeByName('office.logout')->uri());
        $this->assertSame('office/treasury', $this->routeByName('office.treasury.index')->uri());
        $this->assertSame('office/treasury/property_tax', $this->routeByName('office.treasury.property_tax.index')->uri());
        $this->assertSame('office/api/v1/ziggy', $this->routeByName('office.api.v1.ziggy')->uri());
    }

    public function test_office_treasury_ui_route_names_are_registered(): void
    {
        $routeNames = [
            'office.treasury.account_statements.index',
            'office.treasury.assessments.show',
            'office.treasury.fiscal_unit_values.store',
            // Config resources — use active_toggle (is_active boolean lifecycle)
            'office.treasury.fiscal_unit_values.active_toggle',
            'office.treasury.fiscal_units.index',
            'office.treasury.fiscal_units.show',
            'office.treasury.fiscal_units.active_toggle',
            'office.treasury.interest_rates.index',
            'office.treasury.interest_rates.destroy',
            'office.treasury.interest_rates.active_toggle',
            // Transactional resources — keep trashed_toggle (SoftDeletes lifecycle)
            'office.treasury.properties.invoices.annul',
            'office.treasury.properties.invoices.restore',
            'office.treasury.properties.account_statements.create',
            'office.treasury.properties.account_statements.index',
            'office.treasury.properties.assessments.create',
            'office.treasury.properties.assessments.index',
            'office.treasury.properties.index',
            'office.treasury.properties.owners.main_toggle',
            'office.treasury.properties.show',
            'office.treasury.properties.trashed_toggle',
            'office.treasury.property_tax_settings.incentive_discounts.create',
            'office.treasury.property_tax_settings.incentive_discounts.edit',
            'office.treasury.property_tax_settings.incentive_discounts.index',
            'office.treasury.property_tax_settings.incentive_discounts.store',
            'office.treasury.property_tax_settings.incentive_discounts.active_toggle',
            'office.treasury.property_tax_settings.incentive_discounts.update',
            'office.treasury.property_tax_settings.interest_discounts.create',
            'office.treasury.property_tax_settings.interest_discounts.edit',
            'office.treasury.property_tax_settings.interest_discounts.index',
            'office.treasury.property_tax_settings.interest_discounts.store',
            'office.treasury.property_tax_settings.interest_discounts.active_toggle',
            'office.treasury.property_tax_settings.interest_discounts.update',
            'office.treasury.property_tax_settings.property_types.create',
            'office.treasury.property_tax_settings.property_types.edit',
            'office.treasury.property_tax_settings.property_types.index',
            'office.treasury.property_tax_settings.property_types.store',
            'office.treasury.property_tax_settings.property_types.active_toggle',
            'office.treasury.property_tax_settings.property_types.update',
            'office.treasury.property_tax_settings.concepts.create',
            'office.treasury.property_tax_settings.concepts.edit',
            'office.treasury.property_tax_settings.concepts.index',
            'office.treasury.property_tax_settings.concepts.store',
            'office.treasury.property_tax_settings.concepts.active_toggle',
            'office.treasury.property_tax_settings.concepts.update',
            'office.treasury.property_tax_settings.concept_rate_filters.create',
            'office.treasury.property_tax_settings.concept_rate_filters.edit',
            'office.treasury.property_tax_settings.concept_rate_filters.index',
            'office.treasury.property_tax_settings.concept_rate_filters.store',
            'office.treasury.property_tax_settings.concept_rate_filters.update',
            'office.treasury.property_tax_settings.concept_rate_filters.destroy',
            'office.treasury.property_tax_settings.concept_caps.create',
            'office.treasury.property_tax_settings.concept_caps.edit',
            'office.treasury.property_tax_settings.concept_caps.index',
            'office.treasury.property_tax_settings.concept_caps.store',
            'office.treasury.property_tax_settings.concept_caps.update',
            'office.treasury.property_tax_settings.concept_caps.destroy',
            'office.treasury.property_tax_settings.statutes.create',
            'office.treasury.property_tax_settings.statutes.edit',
            'office.treasury.property_tax_settings.statutes.index',
            'office.treasury.property_tax_settings.statutes.show',
            'office.treasury.property_tax_settings.statutes.store',
            'office.treasury.property_tax_settings.statutes.active_toggle',
            'office.treasury.property_tax_settings.statutes.update',
            'office.treasury.interest_rates.upsert',
        ];

        foreach ($routeNames as $routeName) {
            $this->routeByName($routeName);
        }
    }

    public function test_office_treasury_inertia_pages_exist(): void
    {
        $pages = [
            'treasury/property-tax/Index',
            'treasury/properties/Index',
            'treasury/properties/Show',
            'treasury/settings/property-types/Index',
            'treasury/settings/interest-rates/Index',
            'treasury/settings/fiscal-units/Index',
            'treasury/settings/incentive-discounts/Index',
            'treasury/settings/incentive-discounts/Create',
            'treasury/settings/incentive-discounts/Edit',
            'treasury/settings/interest-discounts/Index',
            'treasury/settings/interest-discounts/Create',
            'treasury/settings/interest-discounts/Edit',
            'treasury/settings/concepts/Index',
            'treasury/settings/concepts/Create',
            'treasury/settings/concepts/Edit',
            'treasury/settings/concept-rate-filters/Index',
            'treasury/settings/concept-rate-filters/Create',
            'treasury/settings/concept-rate-filters/Edit',
            'treasury/settings/concept-caps/Index',
            'treasury/settings/concept-caps/Create',
            'treasury/settings/concept-caps/Edit',
            'treasury/settings/statutes/Index',
            'treasury/settings/statutes/Create',
            'treasury/settings/statutes/Edit',
            'treasury/settings/statutes/Show',
            'treasury/account-statements/Index',
            'treasury/assessments/Index',
            'treasury/assessments/Show',
        ];

        foreach ($pages as $page) {
            $this->assertFileExists(resource_path("js/office/pages/{$page}.vue"));
        }
    }

    public function test_office_web_routes_are_tenant_aware(): void
    {
        $treasuryMiddleware = $this->routeByName('office.treasury.index')->gatherMiddleware();
        $loginMiddleware = $this->routeByName('office.login')->gatherMiddleware();
        $officeWebGroup = app('router')->getMiddlewareGroups()['office.web'];
        $tenancyGroup = app('router')->getMiddlewareGroups()['tenancy'];

        $this->assertContains('office.web', $treasuryMiddleware);
        $this->assertContains('office.web', $loginMiddleware);
        $this->assertContains('tenancy', $officeWebGroup);
        $this->assertContains(PreventAccessFromCentralDomains::class, $tenancyGroup);
        $this->assertContains(InitializeTenancyByAllowedSubdomain::class, $tenancyGroup);
    }

    public function test_office_auth_middleware_redirects_to_office_login(): void
    {
        $middleware = new class(app('auth')) extends Authenticate
        {
            public function redirectFor(Request $request): ?string
            {
                return $this->redirectTo($request);
            }
        };

        $this->assertSame(route('office.login'), $middleware->redirectFor(Request::create('/office/treasury')));
    }

    public function test_gateway_routes_keep_their_pre_rename_urls(): void
    {
        $aliases = [
            'ecollect.invoices.query' => 'private/api/v1/ecollect/invoices/query',
            'ecollect.payments.store' => 'private/api/v1/ecollect/payments',
            'electronic-payments.ecollect.webhook' => 'private/api/v1/electronic-payments/ecollect/{electronicPayment}/webhook',
            'electronic-payments.wompi.webhook' => 'private/api/v1/electronic-payments/wompi/{electronicPayment}/webhook',
        ];

        foreach ($aliases as $name => $uri) {
            $alias = $this->routeByName("office.api.legacy.v1.{$name}");
            $route = $this->routeByName("office.api.v1.{$name}");

            $this->assertSame($uri, $alias->uri());
            $this->assertSame(str_replace('private/', 'office/', $uri), $route->uri());
            $this->assertSame($route->getActionName(), $alias->getActionName());
            $this->assertSame($route->gatherMiddleware(), $alias->gatherMiddleware());
        }
    }

    public function test_only_compatibility_aliases_remain_under_private(): void
    {
        $privateRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'private'));

        foreach ($privateRoutes as $route) {
            $name = (string) $route->getName();

            $this->assertTrue(
                str_starts_with($name, 'office.api.legacy.') || $name === 'office.legacy.redirect',
                "Route {$route->uri()} ({$name}) is not a compatibility alias."
            );
        }
    }
}

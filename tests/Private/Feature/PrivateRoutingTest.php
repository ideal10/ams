<?php

namespace Tests\Private\Feature;

use App\Private\Http\Middleware\Authenticate;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class PrivateRoutingTest extends TestCase
{
    public function test_private_routes_are_registered_under_private_prefix(): void
    {
        $this->assertSame('private/login', $this->routeByName('private.login')->uri());
        $this->assertSame('private/logout', $this->routeByName('private.logout')->uri());
        $this->assertSame('private/treasury', $this->routeByName('private.treasury.index')->uri());
        $this->assertSame('private/treasury/property_tax', $this->routeByName('private.treasury.property_tax.index')->uri());
        $this->assertSame('private/api/v1/ziggy', $this->routeByName('private.api.v1.ziggy')->uri());
    }

    public function test_private_treasury_ui_route_names_are_registered(): void
    {
        $routeNames = [
            'private.treasury.account_statements.index',
            'private.treasury.assessments.show',
            'private.treasury.fiscal_unit_values.store',
            // Config resources — use active_toggle (is_active boolean lifecycle)
            'private.treasury.fiscal_unit_values.active_toggle',
            'private.treasury.fiscal_units.index',
            'private.treasury.fiscal_units.show',
            'private.treasury.fiscal_units.active_toggle',
            'private.treasury.interest_rates.index',
            'private.treasury.interest_rates.destroy',
            'private.treasury.interest_rates.active_toggle',
            // Transactional resources — keep trashed_toggle (SoftDeletes lifecycle)
            'private.treasury.properties.account_statements.create',
            'private.treasury.properties.account_statements.index',
            'private.treasury.properties.assessments.create',
            'private.treasury.properties.assessments.index',
            'private.treasury.properties.index',
            'private.treasury.properties.owners.main_toggle',
            'private.treasury.properties.show',
            'private.treasury.properties.trashed_toggle',
            'private.treasury.property_tax_settings.incentive_discounts.create',
            'private.treasury.property_tax_settings.incentive_discounts.edit',
            'private.treasury.property_tax_settings.incentive_discounts.index',
            'private.treasury.property_tax_settings.incentive_discounts.store',
            'private.treasury.property_tax_settings.incentive_discounts.active_toggle',
            'private.treasury.property_tax_settings.incentive_discounts.update',
            'private.treasury.property_tax_settings.interest_discounts.create',
            'private.treasury.property_tax_settings.interest_discounts.edit',
            'private.treasury.property_tax_settings.interest_discounts.index',
            'private.treasury.property_tax_settings.interest_discounts.store',
            'private.treasury.property_tax_settings.interest_discounts.active_toggle',
            'private.treasury.property_tax_settings.interest_discounts.update',
            'private.treasury.property_tax_settings.property_types.create',
            'private.treasury.property_tax_settings.property_types.edit',
            'private.treasury.property_tax_settings.property_types.index',
            'private.treasury.property_tax_settings.property_types.store',
            'private.treasury.property_tax_settings.property_types.active_toggle',
            'private.treasury.property_tax_settings.property_types.update',
            'private.treasury.property_tax_settings.concepts.create',
            'private.treasury.property_tax_settings.concepts.edit',
            'private.treasury.property_tax_settings.concepts.index',
            'private.treasury.property_tax_settings.concepts.store',
            'private.treasury.property_tax_settings.concepts.active_toggle',
            'private.treasury.property_tax_settings.concepts.update',
            'private.treasury.property_tax_settings.concept_rate_filters.create',
            'private.treasury.property_tax_settings.concept_rate_filters.edit',
            'private.treasury.property_tax_settings.concept_rate_filters.index',
            'private.treasury.property_tax_settings.concept_rate_filters.store',
            'private.treasury.property_tax_settings.concept_rate_filters.update',
            'private.treasury.property_tax_settings.concept_rate_filters.destroy',
            'private.treasury.property_tax_settings.concept_caps.create',
            'private.treasury.property_tax_settings.concept_caps.edit',
            'private.treasury.property_tax_settings.concept_caps.index',
            'private.treasury.property_tax_settings.concept_caps.store',
            'private.treasury.property_tax_settings.concept_caps.update',
            'private.treasury.property_tax_settings.concept_caps.destroy',
            'private.treasury.property_tax_settings.statutes.create',
            'private.treasury.property_tax_settings.statutes.edit',
            'private.treasury.property_tax_settings.statutes.index',
            'private.treasury.property_tax_settings.statutes.show',
            'private.treasury.property_tax_settings.statutes.store',
            'private.treasury.property_tax_settings.statutes.active_toggle',
            'private.treasury.property_tax_settings.statutes.update',
            'private.treasury.interest_rates.upsert',
        ];

        foreach ($routeNames as $routeName) {
            $this->routeByName($routeName);
        }
    }

    public function test_private_treasury_inertia_pages_exist(): void
    {
        $pages = [
            'treasury/Index',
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
            $this->assertFileExists(resource_path("js/private/pages/{$page}.vue"));
        }
    }

    public function test_private_web_routes_are_tenant_aware(): void
    {
        $treasuryMiddleware = $this->routeByName('private.treasury.index')->gatherMiddleware();
        $loginMiddleware = $this->routeByName('private.login')->gatherMiddleware();
        $privateWebGroup = app('router')->getMiddlewareGroups()['private.web'];
        $tenancyGroup = app('router')->getMiddlewareGroups()['tenancy'];

        $this->assertContains('private.web', $treasuryMiddleware);
        $this->assertContains('private.web', $loginMiddleware);
        $this->assertContains('tenancy', $privateWebGroup);
        $this->assertContains(PreventAccessFromCentralDomains::class, $tenancyGroup);
        $this->assertContains(InitializeTenancyBySubdomain::class, $tenancyGroup);
    }

    public function test_private_auth_middleware_redirects_to_private_login(): void
    {
        $middleware = new class(app('auth')) extends Authenticate
        {
            public function redirectFor(Request $request): ?string
            {
                return $this->redirectTo($request);
            }
        };

        $this->assertSame(route('private.login'), $middleware->redirectFor(Request::create('/private/treasury')));
    }
}

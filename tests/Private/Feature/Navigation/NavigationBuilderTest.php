<?php

namespace Tests\Private\Feature\Navigation;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Private\Models\PrivateUser;
use App\Private\Navigation\NavigationBuilder;
use App\Private\Navigation\NavigationItem;
use App\Private\Navigation\NavigationModule;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Support\Once;
use Tests\TenantTestCase;

class NavigationBuilderTest extends TenantTestCase
{
    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<string>
     */
    private function keys(array $nodes): array
    {
        $keys = [];

        foreach ($nodes as $node) {
            $keys[] = $node['key'];
            $keys = array_merge($keys, $this->keys($node['children']));
        }

        return $keys;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function treasuryItemsFor(PrivateUser $user): array
    {
        return app(NavigationBuilder::class)->build($user, 'private.treasury.invoices.index')['items'];
    }

    /**
     * @return list<string>
     */
    private function moduleKeysFor(PrivateUser $user): array
    {
        return array_column(app(NavigationBuilder::class)->build($user, null)['modules'], 'key');
    }

    public function test_guests_get_no_navigation(): void
    {
        $this->assertSame(
            ['module' => null, 'modules' => [], 'items' => []],
            app(NavigationBuilder::class)->build(null, 'private.treasury.index'),
        );
        $this->assertSame([], app(NavigationBuilder::class)->index(null));
    }

    public function test_treasury_navbar_is_grouped_by_job(): void
    {
        config(['app.debug' => false]);

        $items = $this->treasuryItemsFor(PrivateUser::factory()->create());

        $this->assertSame(
            ['home', 'properties', 'documents', 'administrative_acts', 'processes', 'settings'],
            array_column($items, 'key'),
        );
        $this->assertSame('Inicio', $items[0]['label']);
        $this->assertSame('goToModuleIndex', $items[0]['action']);
        $this->assertSame('/private/treasury', $items[0]['href']);
        $this->assertSame('Actos administrativos', $items[3]['label']);
        $this->assertSame(
            ['invoices', 'account_statements', 'clearance_certificates', 'authorized_invoices', 'divider', 'persuasive_invoices', 'agreements', 'agreement_installment_payments'],
            array_column($items[2]['children'], 'key'),
        );
        $this->assertSame(
            ['forgiveness', 'exemptions', 'divider', 'property_mutations'],
            array_column($items[3]['children'], 'key'),
        );
    }

    public function test_the_current_module_follows_the_route(): void
    {
        $user = PrivateUser::factory()->create();
        $builder = app(NavigationBuilder::class);

        $this->assertSame('treasury', $builder->build($user, 'private.treasury.properties.show')['module']['key']);
        $this->assertSame('human_resources', $builder->build($user, 'private.payroll_sheets.index')['module']['key']);
        $this->assertSame(['home', 'payroll_sheets'], array_column($builder->build($user, 'private.payroll_sheets.index')['items'], 'key'));
        $this->assertSame('administration', $builder->build($user, 'private.audit.activity_log.index')['module']['key']);
        $this->assertSame(['home', 'roles', 'users', 'activity_log'], array_column($builder->build($user, 'private.authorization.roles.index')['items'], 'key'));

        $dashboard = $builder->build($user, 'private.root');
        $this->assertNull($dashboard['module']);
        $this->assertSame([], $dashboard['items']);
        $this->assertSame(['treasury', 'human_resources', 'administration'], array_column($dashboard['modules'], 'key'));
    }

    public function test_user_without_permissions_has_no_modules(): void
    {
        $user = PrivateUser::factory()->withoutRoles()->create();

        $this->assertSame([], $this->moduleKeysFor($user));
        $this->assertSame([], $this->treasuryItemsFor($user));
        $this->assertSame([], app(NavigationBuilder::class)->index($user));
    }

    public function test_modules_only_appear_when_one_of_their_links_is_reachable(): void
    {
        $this->assertSame(['treasury'], $this->moduleKeysFor(PrivateUser::factory()->withRole(RoleName::BillingClerk)->create()));
        $this->assertSame(['human_resources'], $this->moduleKeysFor(PrivateUser::factory()->withRole(RoleName::HumanResources)->create()));
        $this->assertSame(['administration'], $this->moduleKeysFor(PrivateUser::factory()->withPermissions(Permission::ActivityLogView)->create()));
    }

    public function test_billing_clerk_does_not_see_settings(): void
    {
        $keys = $this->keys($this->treasuryItemsFor(PrivateUser::factory()->withRole(RoleName::BillingClerk)->create()));

        $this->assertContains('invoices', $keys);
        $this->assertNotContains('settings', $keys);
        $this->assertNotContains('statutes', $keys);
    }

    public function test_group_is_pruned_when_no_child_is_reachable_and_dividers_are_trimmed(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::StatutesView, Permission::PropertyTypesView)->create();

        $nodes = $this->treasuryItemsFor($user);
        $settings = collect($nodes)->firstWhere('key', 'settings');

        $this->assertNotNull($settings);
        $this->assertSame(['statutes', 'divider', 'property_types'], array_column($settings['children'], 'key'));
        $this->assertNull(collect($nodes)->firstWhere('key', 'processes'));
        $this->assertNull(collect($nodes)->firstWhere('key', 'documents'));
    }

    public function test_links_to_unknown_routes_are_dropped(): void
    {
        $user = PrivateUser::factory()->create();
        $module = new NavigationModule('treasury', 'private.treasury.index', ['private.treasury.'], 'bank', [
            NavigationItem::link('ghost', 'private.does_not_exist'),
            NavigationItem::link('invoices', 'private.treasury.invoices.index'),
        ]);

        $this->assertSame(['invoices'], array_column(app(NavigationBuilder::class)->items($user, $module), 'key'));
    }

    public function test_a_module_index_alone_does_not_make_the_module_reachable(): void
    {
        $user = PrivateUser::factory()->withoutRoles()->create();
        $module = new NavigationModule('treasury', 'private.treasury.index', ['private.treasury.'], 'bank', [
            NavigationItem::link('home', 'private.treasury.index'),
        ]);

        $this->assertSame([], app(NavigationBuilder::class)->modules($user, [$module]));
    }

    public function test_navigation_matches_what_the_user_can_actually_open(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::InvoicesView)->create();

        foreach (app(NavigationBuilder::class)->index($user) as $entry) {
            $this->actingAs($user, 'private')->get($entry['href'])->assertOk();
        }
    }

    public function test_index_flattens_every_reachable_link_with_its_module_and_group(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::InvoicesView, Permission::RolesView)->create();

        $entries = collect(app(NavigationBuilder::class)->index($user))->keyBy('key');

        $this->assertSame(
            ['treasury.home', 'treasury.invoices', 'administration.home', 'administration.roles'],
            $entries->keys()->all(),
        );
        $this->assertSame('Tesorería', $entries['treasury.home']['label']);
        $this->assertSame('Documentos', $entries['treasury.invoices']['group']);
        $this->assertSame('Tesorería', $entries['treasury.invoices']['module']);
        $this->assertNull($entries['administration.roles']['group']);
        $this->assertSame('/private/authorization/roles', $entries['administration.roles']['href']);
    }

    public function test_shared_props_include_navigation_and_permissions(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::TreasuryAccess, Permission::InvoicesView)->create();

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.index'))
            ->assertInertia(fn ($page) => $page
                ->where('navigation.module.key', 'treasury')
                ->where('navigation.modules.0.key', 'treasury')
                ->where('navigation.items.0.key', 'home')
                ->where('navigation.items.1.key', 'documents')
                ->where('navigation.items.1.children.0.key', 'invoices')
                ->has('navigationIndex', 2)
                ->where('auth.permissions', [Permission::TreasuryAccess->value, Permission::InvoicesView->value])
            );
    }

    public function test_debugging_menu_links_to_the_property_picker_when_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $nodes = $this->treasuryItemsFor(PrivateUser::factory()->create());
        $debugging = collect($nodes)->firstWhere('key', 'debugging');

        $this->assertNotNull($debugging);
        $this->assertSame('Debugging', $debugging['label']);
        $this->assertSame('calculation_debug', $debugging['children'][0]['key']);
        $this->assertSame(
            '/private/treasury/properties?to_route=private.treasury.properties.calculation_debug',
            $debugging['children'][0]['href'],
        );
        $this->assertSame(['/private/treasury/properties/*/calculation_debug'], $debugging['children'][0]['active_paths']);
    }

    public function test_debugging_menu_is_absent_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor(PrivateUser::factory()->create())));
    }

    public function test_debugging_link_needs_both_the_property_list_and_the_calculation_permission(): void
    {
        config(['app.debug' => true]);

        $onlyList = PrivateUser::factory()->withPermissions(Permission::PropertiesView)->create();
        $onlyCalculation = PrivateUser::factory()->withPermissions(Permission::AssessmentsCreate)->create();
        $both = PrivateUser::factory()->withPermissions(Permission::PropertiesView, Permission::AssessmentsCreate)->create();

        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor($onlyList)));
        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor($onlyCalculation)));
        $this->assertContains('debugging', $this->keys($this->treasuryItemsFor($both)));
    }

    public function test_the_mass_generation_link_is_hidden_when_the_tenant_only_generates_manually(): void
    {
        $user = PrivateUser::factory()->create();
        $this->assertContains('persuasive_invoice_generations', $this->keys($this->treasuryItemsFor($user)));

        Once::flush();
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);

        $this->assertNotContains('persuasive_invoice_generations', $this->keys($this->treasuryItemsFor($user)));
    }
}

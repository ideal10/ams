<?php

namespace Tests\Office\Feature\Navigation;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Models\OfficeUser;
use App\Office\Navigation\NavigationBuilder;
use App\Office\Navigation\NavigationItem;
use App\Office\Navigation\NavigationModule;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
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
    private function treasuryItemsFor(OfficeUser $user): array
    {
        return app(NavigationBuilder::class)->build($user, 'office.treasury.invoices.index')['items'];
    }

    /**
     * @return list<string>
     */
    private function moduleKeysFor(OfficeUser $user): array
    {
        return array_column(app(NavigationBuilder::class)->build($user, null)['modules'], 'key');
    }

    public function test_guests_get_no_navigation(): void
    {
        $this->assertSame(
            ['module' => null, 'modules' => [], 'items' => []],
            app(NavigationBuilder::class)->build(null, 'office.treasury.index'),
        );
        $this->assertSame([], app(NavigationBuilder::class)->index(null));
    }

    public function test_treasury_navbar_keeps_each_tax_apart(): void
    {
        config(['app.debug' => false]);

        $items = $this->treasuryItemsFor(OfficeUser::factory()->create());

        $this->assertSame(
            ['home', 'property_tax', 'property_tax_processes', 'collections', 'settings'],
            array_column($items, 'key'),
        );
        $this->assertSame('Inicio', $items[0]['label']);
        $this->assertArrayNotHasKey('action', $items[0]);
        $this->assertSame('/office/treasury', $items[0]['href']);
        $this->assertSame('Predial', $items[1]['label']);
        $this->assertSame(['properties', 'documents', 'administrative_acts'], array_column($items[1]['children'], 'key'));
        $this->assertSame(
            ['invoices', 'authorized_invoices', 'persuasive_invoices', 'account_statements', 'clearance_certificates', 'agreements'],
            array_column($items[1]['children'][1]['children'], 'key'),
        );
        $this->assertSame(
            ['forgiveness', 'exemptions', 'property_mutations'],
            array_column($items[1]['children'][2]['children'], 'key'),
        );
        $this->assertSame(['electronic_payments', 'agreement_installment_payments', 'financiero_postings'], array_column($items[3]['children'], 'key'));
        $this->assertSame(['property_tax_settings', 'general_settings'], array_column($items[4]['children'], 'key'));
    }

    public function test_the_current_module_follows_the_route(): void
    {
        $user = OfficeUser::factory()->create();
        $builder = app(NavigationBuilder::class);

        $this->assertSame('treasury', $builder->build($user, 'office.treasury.properties.show')['module']['key']);
        $this->assertSame('human_resources', $builder->build($user, 'office.payroll_sheets.index')['module']['key']);
        $this->assertSame(['home', 'payroll_sheets'], array_column($builder->build($user, 'office.payroll_sheets.index')['items'], 'key'));
        $this->assertSame('administration', $builder->build($user, 'office.audit.activity_log.index')['module']['key']);
        $this->assertSame(['home', 'roles', 'users', 'activity_log'], array_column($builder->build($user, 'office.authorization.roles.index')['items'], 'key'));

        $dashboard = $builder->build($user, 'office.root');
        $this->assertNull($dashboard['module']);
        $this->assertSame([], $dashboard['items']);
        $this->assertSame(['treasury', 'human_resources', 'administration'], array_column($dashboard['modules'], 'key'));
    }

    public function test_user_without_permissions_has_no_modules(): void
    {
        $user = OfficeUser::factory()->withoutRoles()->create();

        $this->assertSame([], $this->moduleKeysFor($user));
        $this->assertSame([], $this->treasuryItemsFor($user));
        $this->assertSame([], app(NavigationBuilder::class)->index($user));
    }

    public function test_modules_only_appear_when_one_of_their_links_is_reachable(): void
    {
        $this->assertSame(['treasury'], $this->moduleKeysFor(OfficeUser::factory()->withRole(RoleName::BillingClerk)->create()));
        $this->assertSame(['human_resources'], $this->moduleKeysFor(OfficeUser::factory()->withRole(RoleName::HumanResources)->create()));
        $this->assertSame(['administration'], $this->moduleKeysFor(OfficeUser::factory()->withPermissions(Permission::ActivityLogView)->create()));
    }

    public function test_billing_clerk_does_not_see_settings(): void
    {
        $keys = $this->keys($this->treasuryItemsFor(OfficeUser::factory()->withRole(RoleName::BillingClerk)->create()));

        $this->assertContains('invoices', $keys);
        $this->assertNotContains('settings', $keys);
        $this->assertNotContains('statutes', $keys);
    }

    public function test_group_is_pruned_when_no_child_is_reachable_and_dividers_are_trimmed(): void
    {
        $user = OfficeUser::factory()->withPermissions(Permission::StatutesView, Permission::PropertyDataImportsView)->create();

        $nodes = $this->treasuryItemsFor($user);
        $settings = collect($nodes)->firstWhere('key', 'settings');

        $this->assertNotNull($settings);
        $this->assertSame(['property_tax_settings'], array_column($settings['children'], 'key'));
        $this->assertSame(['statutes'], array_column($settings['children'][0]['children'], 'key'));
        $this->assertSame(['property_data_imports'], array_column(collect($nodes)->firstWhere('key', 'property_tax_processes')['children'], 'key'));
        $this->assertNull(collect($nodes)->firstWhere('key', 'property_tax'));
    }

    public function test_links_to_unknown_routes_are_dropped(): void
    {
        $user = OfficeUser::factory()->create();
        $module = new NavigationModule('treasury', 'office.treasury.index', ['office.treasury.'], 'bank', [
            NavigationItem::link('ghost', 'office.does_not_exist'),
            NavigationItem::link('invoices', 'office.treasury.invoices.index'),
        ]);

        $this->assertSame(['invoices'], array_column(app(NavigationBuilder::class)->items($user, $module), 'key'));
    }

    public function test_a_module_index_alone_does_not_make_the_module_reachable(): void
    {
        $user = OfficeUser::factory()->withoutRoles()->create();
        $module = new NavigationModule('treasury', 'office.treasury.index', ['office.treasury.'], 'bank', [
            NavigationItem::link('home', 'office.treasury.index'),
        ]);

        $this->assertSame([], app(NavigationBuilder::class)->modules($user, [$module]));
    }

    public function test_navigation_matches_what_the_user_can_actually_open(): void
    {
        $user = OfficeUser::factory()->withPermissions(Permission::InvoicesView)->create();

        foreach (app(NavigationBuilder::class)->index($user) as $entry) {
            $this->actingAs($user, 'office')->get($entry['href'])->assertOk();
        }
    }

    public function test_index_flattens_every_reachable_link_with_its_module_and_group(): void
    {
        $user = OfficeUser::factory()->withPermissions(Permission::InvoicesView, Permission::RolesView)->create();

        $entries = collect(app(NavigationBuilder::class)->index($user))->keyBy('key');

        $this->assertSame(
            ['treasury.home', 'treasury.invoices', 'administration.home', 'administration.roles'],
            $entries->keys()->all(),
        );
        $this->assertSame('Tesorería', $entries['treasury.home']['label']);
        $this->assertSame('Predial › Documentos', $entries['treasury.invoices']['group']);
        $this->assertSame('Tesorería', $entries['treasury.invoices']['module']);
        $this->assertNull($entries['administration.roles']['group']);
        $this->assertSame('/office/authorization/roles', $entries['administration.roles']['href']);
    }

    public function test_shared_props_include_navigation_and_permissions(): void
    {
        $user = OfficeUser::factory()->withPermissions(Permission::TreasuryAccess, Permission::InvoicesView)->create();

        $this->actingAs($user, 'office')
            ->get(route('office.treasury.index'))
            ->assertInertia(fn ($page) => $page
                ->where('navigation.module.key', 'treasury')
                ->where('navigation.modules.0.key', 'treasury')
                ->where('navigation.items.0.key', 'home')
                ->where('navigation.items.1.key', 'property_tax')
                ->where('navigation.items.1.children.0.key', 'documents')
                ->where('navigation.items.1.children.0.children.0.key', 'invoices')
                ->has('navigationIndex', 2)
                ->where('auth.permissions', [Permission::TreasuryAccess->value, Permission::InvoicesView->value])
            );
    }

    public function test_debugging_menu_links_to_the_calculation_debug_entry_page_when_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $nodes = $this->treasuryItemsFor(OfficeUser::factory()->create());
        $debugging = collect($nodes)->firstWhere('key', 'debugging');

        $this->assertNotNull($debugging);
        $this->assertSame('Debugging', $debugging['label']);
        $this->assertSame('calculation_debug', $debugging['children'][0]['key']);
        $this->assertSame(
            '/office/treasury/calculation_debug',
            $debugging['children'][0]['href'],
        );
        $this->assertSame(['/office/treasury/properties/*/calculation_debug'], $debugging['children'][0]['active_paths']);
    }

    public function test_debugging_menu_is_absent_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor(OfficeUser::factory()->create())));
    }

    public function test_debugging_link_needs_both_the_property_list_and_the_calculation_permission(): void
    {
        config(['app.debug' => true]);

        $onlyList = OfficeUser::factory()->withPermissions(Permission::PropertiesView)->create();
        $onlyCalculation = OfficeUser::factory()->withPermissions(Permission::AssessmentsCreate)->create();
        $both = OfficeUser::factory()->withPermissions(Permission::PropertiesView, Permission::AssessmentsCreate)->create();

        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor($onlyList)));
        $this->assertNotContains('debugging', $this->keys($this->treasuryItemsFor($onlyCalculation)));
        $this->assertContains('debugging', $this->keys($this->treasuryItemsFor($both)));
    }

    public function test_the_mass_generation_link_is_hidden_when_the_tenant_only_generates_manually(): void
    {
        $user = OfficeUser::factory()->create();
        $this->assertContains('persuasive_invoice_generations', $this->keys($this->treasuryItemsFor($user)));

        Once::flush();
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);

        $this->assertNotContains('persuasive_invoice_generations', $this->keys($this->treasuryItemsFor($user)));
    }

    public function test_the_entity_settings_link_follows_tenant_settings(): void
    {
        $user = OfficeUser::factory()->create();
        $builder = app(NavigationBuilder::class);

        $this->assertNotContains('entity_settings', array_column($builder->build($user, 'office.authorization.roles.index')['items'], 'key'));

        $this->enableTenantFeatures(TenantFeature::TenantSettings);

        $this->assertSame(['home', 'roles', 'users', 'entity_settings', 'activity_log'], array_column($builder->build($user, 'office.authorization.roles.index')['items'], 'key'));
    }

    public function test_the_ica_group_follows_the_ica_tax_feature(): void
    {
        $user = OfficeUser::factory()->create();

        $this->assertNotContains('ica_tax', $this->keys($this->treasuryItemsFor($user)));

        $this->enableTenantFeatures(TenantFeature::IcaTax);

        $group = collect($this->treasuryItemsFor($user))->firstWhere('key', 'ica_tax');

        $this->assertNotNull($group);
        $this->assertSame('Industria y Comercio', $group['label']);
        $this->assertSame(
            ['ica_declarations', 'ica_taxpayers', 'ica_simple_transfers', 'ica_portal', 'ica_reports'],
            array_column($group['children'], 'key'),
        );
        $this->assertSame(
            ['Declaraciones', 'Contribuyentes (RIT)', 'Transferencias SIMPLE', 'Solicitudes del portal', 'Reportes ICA'],
            array_column($group['children'], 'label'),
        );

        $settings = collect($this->treasuryItemsFor($user))->firstWhere('key', 'settings');
        $this->assertSame(['property_tax_settings', 'ica_settings', 'general_settings'], array_column($settings['children'], 'key'));
        $this->assertSame(['ica_tax_settings'], array_column($settings['children'][1]['children'], 'key'));
    }
}

<?php

namespace Tests\Private\Feature\Navigation;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use App\Private\Navigation\NavigationBuilder;
use App\Private\Navigation\NavigationItem;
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

    private function navigationFor(PrivateUser $user): array
    {
        return app(NavigationBuilder::class)->build($user);
    }

    public function test_guests_get_no_navigation(): void
    {
        $this->assertSame([], app(NavigationBuilder::class)->build(null));
    }

    public function test_super_admin_sees_the_existing_menu_with_translated_labels(): void
    {
        $keys = $this->keys($this->navigationFor(PrivateUser::factory()->create()));

        foreach (['home', 'invoices', 'processes', 'settings', 'statutes', 'properties', 'payroll_sheets'] as $key) {
            $this->assertContains($key, $keys);
        }

        $nodes = $this->navigationFor(PrivateUser::factory()->create());
        $this->assertSame('Inicio', $nodes[0]['label']);
        $this->assertSame('goToModuleIndex', $nodes[0]['action']);
        $this->assertSame('/private/treasury', $nodes[0]['href']);
    }

    public function test_user_without_permissions_sees_nothing(): void
    {
        $this->assertSame([], $this->navigationFor(PrivateUser::factory()->withoutRoles()->create()));
    }

    public function test_billing_clerk_does_not_see_settings_or_administration(): void
    {
        $keys = $this->keys($this->navigationFor(PrivateUser::factory()->withRole(RoleName::BillingClerk)->create()));

        $this->assertContains('invoices', $keys);
        $this->assertNotContains('settings', $keys);
        $this->assertNotContains('statutes', $keys);
        $this->assertNotContains('payroll_sheets', $keys);
        $this->assertNotContains('administration', $keys);
    }

    public function test_human_resources_role_only_sees_payroll_sheets(): void
    {
        $keys = $this->keys($this->navigationFor(PrivateUser::factory()->withRole(RoleName::HumanResources)->create()));

        $this->assertSame(['payroll_sheets'], $keys);
    }

    public function test_group_is_pruned_when_no_child_is_reachable_and_dividers_are_trimmed(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::StatutesView, Permission::PropertyTypesView)->create();

        $nodes = $this->navigationFor($user);
        $settings = collect($nodes)->firstWhere('key', 'settings');

        $this->assertNotNull($settings);
        $this->assertSame(['statutes', 'divider', 'property_types'], array_column($settings['children'], 'key'));
        $this->assertNull(collect($nodes)->firstWhere('key', 'processes'));
    }

    public function test_links_to_unknown_routes_are_dropped(): void
    {
        $user = PrivateUser::factory()->create();

        $nodes = app(NavigationBuilder::class)->build($user, [
            NavigationItem::link('ghost', 'private.does_not_exist'),
            NavigationItem::link('invoices', 'private.treasury.invoices.index'),
        ]);

        $this->assertSame(['invoices'], array_column($nodes, 'key'));
    }

    public function test_navigation_matches_what_the_user_can_actually_open(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::InvoicesView)->create();

        $nodes = $this->navigationFor($user);

        $this->actingAs($user, 'private')->get($nodes[0]['href'])->assertOk();
    }

    public function test_shared_props_include_navigation_and_permissions(): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::TreasuryAccess, Permission::InvoicesView)->create();

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.index'))
            ->assertInertia(fn ($page) => $page
                ->where('navigation.0.key', 'home')
                ->where('navigation.1.key', 'invoices')
                ->where('auth.permissions', [Permission::TreasuryAccess->value, Permission::InvoicesView->value])
            );
    }
}

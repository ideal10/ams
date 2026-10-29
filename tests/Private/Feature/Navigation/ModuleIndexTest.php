<?php

namespace Tests\Private\Feature\Navigation;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\Treasury\PropertyMutation\PropertyMutationFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class ModuleIndexTest extends TenantTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: Permission, 3: list<string>}>
     */
    public static function modules(): array
    {
        return [
            'treasury' => ['private.treasury.index', 'treasury', Permission::InvoicesView, ['home', 'documents']],
            'human resources' => ['private.human_resources.index', 'human_resources', Permission::PayrollSheetsView, ['home', 'payroll_sheets']],
            'administration' => ['private.administration.index', 'administration', Permission::UsersView, ['home', 'users']],
        ];
    }

    /**
     * @param  list<string>  $sections
     */
    #[DataProvider('modules')]
    public function test_module_index_renders_for_a_user_with_one_of_its_links(string $route, string $module, Permission $permission, array $sections): void
    {
        $user = PrivateUser::factory()->withPermissions($permission)->create();

        $this->actingAs($user, 'private')
            ->get(route($route))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('modules/Index')
                ->where('module.key', $module)
                ->where('navigation.module.key', $module)
                ->where('sections', fn ($nodes): bool => collect($nodes)->pluck('key')->all() === $sections)
            );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function moduleRoutes(): array
    {
        return array_map(fn (array $module): array => [$module[0]], self::modules());
    }

    #[DataProvider('moduleRoutes')]
    public function test_module_index_is_forbidden_when_no_link_is_reachable(string $route): void
    {
        $user = PrivateUser::factory()->withPermissions(Permission::TreasuryAccess)->create();

        $this->actingAs($user, 'private')->get(route($route))->assertForbidden();
    }

    public function test_module_index_lists_only_its_own_pending_work(): void
    {
        PropertyMutationFactory::new()->count(2)->create();
        PropertyMutationFactory::new()->create(['status' => PropertyMutationStatus::APPLIED]);
        $user = PrivateUser::factory()->withPermissions(Permission::PropertyMutationsView, Permission::PayrollSheetsView)->create();

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.index'))
            ->assertInertia(fn ($page) => $page
                ->missing('pendingWork')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('pendingWork', 1)
                    ->where('pendingWork.0.key', 'property_mutation_drafts')
                    ->where('pendingWork.0.count', 2)
                    ->where('pendingWork.0.href', '/private/treasury/property_mutations?status=draft')
                )
            );

        $this->actingAs($user, 'private')
            ->get(route('private.human_resources.index'))
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload->has('pendingWork', 0))
            );
    }
}

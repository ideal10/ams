<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Site\Models\Client;
use App\Site\Models\HelpModule;
use App\Site\Models\InterestLink;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Hand-ordered lists (services, clients, product modules, interest links,
 * support phones, help modules): ↑↓ arrows in the list instead of an "Orden" field.
 */
class ManualOrderTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, Closure(): Model}> */
    public static function modules(): array
    {
        return [
            'services' => ['services', 'service', fn () => Service::factory()->create()],
            'clients' => ['clients', 'client', fn () => Client::factory()->create()],
            'product modules' => ['product-modules', 'product_module', fn () => ProductModule::factory()->create()],
            'interest links' => ['interest-links', 'interest_link', fn () => InterestLink::factory()->create()],
            'help modules' => ['help-modules', 'help_module', fn () => HelpModule::factory()->create()],
            'support phones' => ['support-phones', 'support_phone', fn () => SupportPhone::factory()->create()],
        ];
    }

    #[DataProvider('modules')]
    public function test_forms_do_not_ask_for_the_order(string $module, string $alias, Closure $make): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route("admin.{$module}.create"))
            ->assertOk()
            ->assertDontSee('name="order"', false);
    }

    #[DataProvider('modules')]
    public function test_new_records_go_to_the_end_and_editing_does_not_move_them(string $module, string $alias, Closure $make): void
    {
        [$first, $second, $third] = [$make(), $make(), $make()];

        $this->assertSame([1, 2, 3], [$first->order, $second->order, $third->order]);

        $second->touch();
        $this->assertSame(2, $second->fresh()->order);
    }

    #[DataProvider('modules')]
    public function test_arrows_reorder_the_list_with_one_audit_entry(string $module, string $alias, Closure $make): void
    {
        [$a, $b, $c] = [$make(), $make(), $make()];
        $user = AdminUser::factory()->superAdmin()->create();
        Activity::query()->delete();

        $this->actingAs($user, 'admin')
            ->post(route("admin.{$module}.reorder"), ['ids' => [$c->id, $a->id, $b->id]])
            ->assertRedirect(route("admin.{$module}.index"));

        $this->assertSame([2, 3, 1], [$a->fresh()->order, $b->fresh()->order, $c->fresh()->order]);

        $activity = Activity::query()->sole();
        $this->assertSame('reordered', $activity->event);
        $this->assertSame('Orden manual', $activity->getProperty('label'));
        $this->assertSame($alias, $activity->subject_type);
        $this->assertNull($activity->subject_id);
        $this->assertTrue($activity->causer->is($user));
    }

    #[DataProvider('modules')]
    public function test_reordering_needs_the_update_permission(string $module, string $alias, Closure $make): void
    {
        $section = $module === 'help-modules' ? 'help' : $module;

        $this->actingAs(AdminUser::factory()->withPermissions("{$section}.view")->create(), 'admin')
            ->postJson(route("admin.{$module}.reorder"), ['ids' => [1]])
            ->assertForbidden();
    }

    public function test_reorder_needs_the_list_of_ids(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.services.reorder'), ['ids' => 'x'])
            ->assertSessionHasErrors('ids');
    }

    public function test_arrows_swap_a_row_with_its_neighbour(): void
    {
        [$a, $b, $c] = Service::factory()->count(3)->create()->all();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.services.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('services.0.id', $a->id)
                ->where('services.1.id', $b->id)
                ->where('services.2.id', $c->id)
            );

        $this->post(route('admin.services.reorder'), ['ids' => [$b->id, $a->id, $c->id]]);

        $this->assertSame([2, 1, 3], [$a->fresh()->order, $b->fresh()->order, $c->fresh()->order]);
    }
}

<?php

namespace Tests\Office\Feature;

use App\Enums\OfficeModule;
use App\Models\Entity;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use App\Office\Navigation\NavigationBuilder;
use Laravel\Pennant\Feature;
use Tests\TenantTestCase;

class EntityPortalsTest extends TenantTestCase
{
    private function entity(): Entity
    {
        return $this->tenant->entityRecord()->sole();
    }

    public function test_enabled_portals_are_served(): void
    {
        $this->get(route('counter.home'))->assertOk();
        $this->get(route('office.login'))->assertOk();
    }

    public function test_a_phone_draws_the_portals_at_its_own_width(): void
    {
        foreach (['counter.home', 'office.login'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1">', false);
        }
    }

    public function test_a_disabled_office_portal_answers_not_found(): void
    {
        $this->entity()->update(['is_office_enabled' => false]);

        $this->get(route('office.login'))->assertNotFound();
        $this->get(route('counter.home'))->assertOk();
    }

    public function test_a_disabled_counter_portal_answers_not_found(): void
    {
        $this->entity()->update(['is_counter_enabled' => false]);

        $this->get(route('counter.home'))->assertNotFound();
        $this->get(route('office.login'))->assertOk();
    }

    public function test_an_inactive_entity_serves_no_portal(): void
    {
        $this->entity()->update(['is_active' => false]);

        $this->get(route('counter.home'))->assertNotFound();
        $this->get(route('office.login'))->assertNotFound();
    }

    public function test_a_tenant_without_an_entity_serves_no_portal(): void
    {
        $this->entity()->update(['tenant_id' => null]);
        $this->tenant->unsetRelation('entityRecord');

        $this->get(route('counter.home'))->assertNotFound();
        $this->get(route('office.login'))->assertNotFound();
    }

    public function test_office_api_routes_are_not_gated_by_the_office_portal(): void
    {
        $this->entity()->update(['is_office_enabled' => false]);

        $this->postJson(route('office.api.v1.ecollect.invoices.query'), ['ReferenceArray' => [['Reference2' => '1', 'ServiceCode' => '01']]])
            ->assertOk();
    }

    public function test_pages_receive_the_current_entity(): void
    {
        $entity = $this->entity();
        $entity->update(['branding' => ['logo' => 'logo.png'], 'is_office_enabled' => false]);
        Feature::for($entity)->deactivate(OfficeModule::HumanResources->featureName());

        $this->get(route('counter.home'))->assertInertia(fn ($page) => $page
            ->where('entity.id', $entity->id)
            ->where('entity.name', $entity->name)
            ->where('entity.branding.logo', 'logo.png')
            ->where('entity.portals', ['counter'])
            ->where('entity.modules', ['treasury', 'mipg'])
        );
    }

    public function test_a_disabled_office_module_is_hidden_from_navigation(): void
    {
        $user = OfficeUser::factory()->withRole(RoleName::SuperAdmin)->create();
        $modules = fn (): array => array_column(app(NavigationBuilder::class)->build($user, null)['modules'], 'key');

        $this->assertContains('treasury', $modules());

        Feature::for($this->entity())->deactivate(OfficeModule::Treasury->featureName());
        Feature::flushCache();

        $this->assertNotContains('treasury', $modules());
        $this->assertContains('human_resources', $modules());
        $this->assertContains('administration', $modules());
    }
}

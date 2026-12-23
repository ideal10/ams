<?php

namespace Tests\Office\Feature\DocumentManagement;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use App\Office\Navigation\NavigationBuilder;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Office\Feature\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

class DocumentManagementAccessTest extends TenantTestCase
{
    use FakesOrganization;

    /** Every page of the module that opens without a record. */
    private const array PAGES = [
        'index', 'retention_schedules.index', 'locations.index', 'archive_files.index', 'central_archive.index',
        'inventory.index', 'loans.index', 'transfers.index', 'eliminations.index',
    ];

    public function test_with_the_feature_off_nothing_shows_and_financiero_is_not_asked(): void
    {
        $this->enableDocumentManagement();
        TenantFeature::DocumentManagement->deactivate($this->tenant);
        $this->actingAs(OfficeUserFactory::new()->create(), 'office');

        foreach ($this->pages() as $page) {
            $this->get(route($page))->assertNotFound();
        }

        Http::assertNothingSent();
    }

    public function test_the_menu_shows_the_module_only_with_the_feature_on(): void
    {
        $user = OfficeUserFactory::new()->create();

        $this->assertNotContains('document_management', $this->modulesOf($user));

        $this->enableDocumentManagement();

        $this->assertContains('document_management', $this->modulesOf($user));
    }

    public function test_the_archive_keeper_role_opens_every_page(): void
    {
        $this->enableDocumentManagement();
        $this->actingAs(OfficeUserFactory::new()->withRole(RoleName::ArchiveKeeper)->create(), 'office');

        foreach ($this->pages() as $page) {
            $this->get(route($page))->assertOk();
        }
    }

    public function test_staff_without_its_permissions_opens_no_page(): void
    {
        $this->enableDocumentManagement();
        $this->actingAs(OfficeUserFactory::new()->withPermissions(Permission::RolesView)->create(), 'office');

        foreach (array_slice($this->pages(), 1) as $page) {
            $this->get(route($page))->assertForbidden();
        }
    }

    /**
     * @return list<string>
     */
    private function pages(): array
    {
        return array_values(array_filter(
            array_map(fn (string $page): string => 'office.document_management.'.$page, self::PAGES),
            Route::has(...),
        ));
    }

    /**
     * @return list<string>
     */
    private function modulesOf(OfficeUser $user): array
    {
        return array_column(app(NavigationBuilder::class)->build($user->fresh(), null)['modules'], 'key');
    }
}

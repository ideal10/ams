<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use App\Office\Navigation\NavigationBuilder;
use App\Office\Services\Mipg\InternalAudit\InternalAuditAccess;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

class InternalAuditAccessTest extends TenantTestCase
{
    /** Every page of the module that opens without a record, with who opens it. */
    private const array PAGES = [
        'processes.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.units.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.plans.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.audits.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.improvement_plans.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.legal_reports.index' => [RoleName::InternalAuditHead, RoleName::InternalAuditor],
        'internal_audit.my_audits.index' => [RoleName::Auditee],
    ];

    private const array ROLES = [RoleName::InternalAuditHead, RoleName::InternalAuditor, RoleName::Auditee, RoleName::ArchiveKeeper];

    public function test_with_the_feature_off_nothing_exists_and_financiero_is_not_asked(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        // Document management alone does not open it.
        $this->enableTenantFeatures(TenantFeature::DocumentManagement);
        $this->actingAs(OfficeUserFactory::new()->create(), 'office');

        foreach ($this->pages() as $page => $roles) {
            $this->get(route($page))->assertNotFound();
        }

        Http::assertNothingSent();
        $this->assertNotContains('internal_audit', $this->menuOf(OfficeUserFactory::new()->create()));
    }

    public function test_it_works_without_document_management(): void
    {
        $this->enableTenantFeatures(TenantFeature::InternalAudit, TenantFeature::FinancieroMainLine);
        $user = OfficeUserFactory::new()->create();
        $this->actingAs($user, 'office');

        $this->get(route('office.mipg.document_management.eliminations.index'))->assertNotFound();
        $this->assertNotContains('document_management', $this->menuOf($user));
    }

    public function test_each_role_opens_only_its_pages(): void
    {
        $this->enableTenantFeatures(TenantFeature::InternalAudit, TenantFeature::FinancieroMainLine);

        foreach (self::ROLES as $role) {
            $this->actingAs(OfficeUserFactory::new()->withRole($role)->create(), 'office');

            foreach ($this->pages() as $page => $roles) {
                $this->assertSame(in_array($role, $roles, true) ? 200 : 403, $this->get(route($page))->status(), "{$role->value} {$page}");
            }
        }
    }

    public function test_a_user_is_recognized_by_the_document(): void
    {
        $auditee = InternalAuditAccess::of(OfficeUserFactory::new()->withRole(RoleName::Auditee)->create(['identification_number' => '200']));
        $unknown = InternalAuditAccess::of(OfficeUserFactory::new()->withRole(RoleName::Auditee)->create(['identification_number' => null]));

        $this->assertTrue($auditee->isAny(null, '200'));
        $this->assertFalse($auditee->isAny('100'));
        $this->assertSame('', $auditee->notice());
        // Nobody without a document is whoever is not written down.
        $this->assertFalse($unknown->isAny('', null));
        $this->assertStringContainsString('número de documento', $unknown->notice());
        $this->assertSame([false, false, false, true], [$auditee->directs, $auditee->audits, $auditee->views, $auditee->responds]);
    }

    /**
     * @return array<string, list<RoleName>>
     */
    private function pages(): array
    {
        $pages = [];

        foreach (self::PAGES as $page => $roles) {
            if (Route::has("office.mipg.{$page}")) {
                $pages["office.mipg.{$page}"] = $roles;
            }
        }

        return $pages;
    }

    /**
     * @return list<string>
     */
    private function menuOf(OfficeUser $user): array
    {
        return array_column(app(NavigationBuilder::class)->build($user->fresh(), 'office.mipg.index')['items'], 'key');
    }
}

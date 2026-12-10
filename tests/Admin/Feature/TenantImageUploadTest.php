<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\Tenant;
use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Office\Helpers\Treasury\TreasurySignatureHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The PDF letterhead logo and signature are uploaded by entity staff on the
 * Office entity settings page (see EntitySettingControllerTest). The Admin
 * tenant form no longer accepts them.
 */
class TenantImageUploadTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tenantIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->create(), 'admin');
    }

    protected function tearDown(): void
    {
        foreach ($this->tenantIds as $tenantId) {
            Tenant::find($tenantId)?->delete();
        }

        parent::tearDown();
    }

    private function makeTenant(): Tenant
    {
        $id = (string) Str::ulid();
        $this->tenantIds[] = $id;

        return Tenant::create(['id' => $id, 'name' => 'Image Tenant']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Image Tenant',
            'domains' => [],
            'image_file' => UploadedFile::fake()->image('logo.png'),
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ];
    }

    private function storedLogo(Tenant $tenant): ?string
    {
        return $tenant->run(fn (): ?string => TreasuryLogoHelper::base64ForTenant());
    }

    private function storedSignature(Tenant $tenant): ?string
    {
        return $tenant->run(fn (): ?string => TreasurySignatureHelper::base64ForTenant());
    }

    public function test_update_ignores_logo_and_signature_uploads(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload())
            ->assertRedirect(route('admin.tenants.index'))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->storedLogo($tenant));
        $this->assertNull($this->storedSignature($tenant));
    }

    public function test_store_ignores_logo_and_signature_uploads(): void
    {
        $this->post(route('admin.tenants.store'), $this->payload(['name' => 'Brand New Tenant']))
            ->assertRedirect(route('admin.tenants.index'))
            ->assertSessionHasNoErrors();

        $tenant = Tenant::where('name', 'Brand New Tenant')->firstOrFail();
        $this->tenantIds[] = $tenant->id;

        $this->assertNull($this->storedLogo($tenant));
        $this->assertNull($this->storedSignature($tenant));
    }

    public function test_edit_page_no_longer_exposes_the_images(): void
    {
        $tenant = $this->makeTenant();

        $this->get(route('admin.tenants.edit', $tenant))
            ->assertInertia(fn ($page) => $page
                ->component('tenants/Edit', false)
                ->missing('logo')
                ->missing('signature'));
    }
}

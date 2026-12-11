<?php

namespace Tests\Admin\Feature;

use App\Enums\TenantFeature;
use App\Models\AdminUser;
use App\Models\Tenant;
use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Office\Helpers\Treasury\TreasurySignatureHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantImageUploadTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tenantIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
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

        return Tenant::create(['id' => $id, 'name' => 'Signature Tenant']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Signature Tenant',
            'entity' => 'Municipio',
            'department' => 'Meta',
            'identification_number' => '800000000-1',
            'slogan' => 'Slogan',
            'address' => 'Calle 1',
            'email' => 'tenant@example.test',
            'website' => 'https://example.test',
            'domains' => [],
        ];
    }

    private function storedSignature(Tenant $tenant): ?string
    {
        return $tenant->run(fn (): ?string => TreasurySignatureHelper::base64ForTenant());
    }

    private function storedLogo(Tenant $tenant): ?string
    {
        return $tenant->run(fn (): ?string => TreasuryLogoHelper::base64ForTenant());
    }

    public function test_update_stores_the_logo_where_the_pdf_helper_reads_it(): void
    {
        $tenant = $this->makeTenant();
        $this->assertNull($this->storedLogo($tenant));

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'image_file' => UploadedFile::fake()->image('logo.png'),
        ]))->assertRedirect(route('admin.tenants.index'));

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedLogo($tenant));
        $this->assertNull($this->storedSignature($tenant));
    }

    public function test_logo_and_signature_are_stored_independently(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'image_file' => UploadedFile::fake()->image('logo.png'),
            'signature_file' => UploadedFile::fake()->image('signature.jpg'),
        ]));
        $signature = $this->storedSignature($tenant);

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'image_file' => UploadedFile::fake()->image('new-logo.jpg'),
        ]));

        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $this->storedLogo($tenant));
        $this->assertSame($signature, $this->storedSignature($tenant));
    }

    public function test_non_image_logos_are_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'image_file' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('image_file');

        $this->assertNull($this->storedLogo($tenant));
    }

    public function test_store_saves_the_logo_for_a_new_tenant(): void
    {
        $this->post(route('admin.tenants.store'), $this->payload([
            'name' => 'Logo Tenant',
            'image_file' => UploadedFile::fake()->image('logo.png'),
        ]))->assertRedirect(route('admin.tenants.index'));

        $tenant = Tenant::where('name', 'Logo Tenant')->firstOrFail();
        $this->tenantIds[] = $tenant->id;

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedLogo($tenant));
    }

    public function test_update_stores_the_signature_where_the_pdf_helper_reads_it(): void
    {
        $tenant = $this->makeTenant();
        $this->assertNull($this->storedSignature($tenant));

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ]))->assertRedirect(route('admin.tenants.index'));

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedSignature($tenant));
    }

    public function test_uploading_a_new_signature_replaces_the_previous_one(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->image('first.png'),
        ]));
        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->image('second.jpg'),
        ]));

        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $this->storedSignature($tenant));
        $tenant->run(fn () => $this->assertFileDoesNotExist(storage_path('app/private/signature.png')));
    }

    public function test_updating_without_a_file_keeps_the_existing_signature(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ]));
        $before = $this->storedSignature($tenant);

        $this->put(route('admin.tenants.update', $tenant), $this->payload())->assertRedirect();

        $this->assertSame($before, $this->storedSignature($tenant));
    }

    public function test_non_image_signatures_are_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasErrors('signature_file');

        $this->assertNull($this->storedSignature($tenant));
    }

    public function test_store_saves_the_signature_for_a_new_tenant(): void
    {
        $this->post(route('admin.tenants.store'), $this->payload([
            'name' => 'Brand New Tenant',
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ]))->assertRedirect(route('admin.tenants.index'));

        $tenant = Tenant::where('name', 'Brand New Tenant')->firstOrFail();
        $this->tenantIds[] = $tenant->id;

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedSignature($tenant));
    }

    public function test_edit_page_exposes_the_current_signature(): void
    {
        $tenant = $this->makeTenant();
        $this->put(route('admin.tenants.update', $tenant), $this->payload([
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ]));

        $this->get(route('admin.tenants.edit', $tenant))
            ->assertInertia(fn ($page) => $page
                ->component('tenants/Edit', false)
                ->where('signature', $this->storedSignature($tenant))
                ->where('logo', null));
    }

    /**
     * PHP never populates $_FILES for a real PUT/PATCH request body, only
     * POST, so the Edit page submits updates as POST with a spoofed
     * `_method` field instead of an actual PUT. Exercise that exact shape
     * here rather than Laravel's `put()` test helper, which builds the
     * request object directly and would mask this PHP limitation.
     */
    public function test_update_via_method_spoofed_post_stores_the_logo(): void
    {
        $tenant = $this->makeTenant();

        $this->post(route('admin.tenants.update', $tenant), $this->payload([
            '_method' => 'put',
            'image_file' => UploadedFile::fake()->image('logo.png'),
        ]))->assertRedirect(route('admin.tenants.index'));

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedLogo($tenant));
    }

    public function test_update_ignores_the_images_once_tenant_settings_is_on(): void
    {
        $tenant = $this->makeTenant();
        TenantFeature::TenantSettings->activate($tenant);

        $this->put(route('admin.tenants.update', $tenant), ['name' => 'Image Tenant', 'domains' => [], 'image_file' => UploadedFile::fake()->image('logo.png'), 'signature_file' => UploadedFile::fake()->image('signature.png')])
            ->assertRedirect(route('admin.tenants.index'))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->storedLogo($tenant));
        $this->assertNull($this->storedSignature($tenant));

        $this->get(route('admin.tenants.edit', $tenant))
            ->assertInertia(fn ($page) => $page
                ->where('managesEntitySettings', false)
                ->where('logo', null)
                ->where('signature', null));
    }
}

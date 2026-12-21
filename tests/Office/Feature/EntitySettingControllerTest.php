<?php

namespace Tests\Office\Feature;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Office\Helpers\Treasury\TreasurySignatureHelper;
use App\Office\Models\EntitySetting;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\UploadedFile;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class EntitySettingControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        // The Office editor only exists with tenant-settings on.
        $this->enableTenantFeatures(TenantFeature::TenantSettings);

        $this->user = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView, Permission::EntitySettingsManage)->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'entity' => 'Municipio de Prueba',
            'department' => 'Meta',
            'identification_type' => 'NIT',
            'identification_number' => '800123456-1',
            'slogan' => 'Progreso',
            'address' => 'Calle 1 No. 2-3',
            'email' => 'alcaldia@example.gov.co',
            'website' => 'https://www.example.gov.co',
            'phone_number' => '3001234567',
            'bank_account' => '111005001',
        ];
    }

    public function test_edit_renders_the_current_settings_and_the_payroll_operator(): void
    {
        $this->updateEntitySettings(['entity' => 'Municipio Actual', 'bank_account' => '999', 'payroll_operator' => 'siigo']);

        $this->actingAs($this->user, 'office')
            ->get(route('office.authorization.entity_settings.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('authorization/entity-settings/Edit')
                ->where('settings.entity', 'Municipio Actual')
                ->where('settings.bank_account', '999')
                ->where('settings.payroll_operator', 'siigo')
                ->where('logo', null)
                ->where('signature', null));
    }

    public function test_update_saves_into_the_single_settings_row(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EntitySetting::count());
        $this->assertSame('Municipio de Prueba', EntitySetting::current()->entity);
        $this->assertSame('111005001', EntitySetting::current()->bank_account);
    }

    public function test_update_creates_the_row_for_a_tenant_without_one(): void
    {
        EntitySetting::query()->delete();

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EntitySetting::count());
        $this->assertSame('Meta', EntitySetting::current()->department);
    }

    public function test_update_saves_the_payroll_operator(): void
    {
        $this->updateEntitySettings(['payroll_operator' => 'SOI']);

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['payroll_operator' => 'Asopagos']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Asopagos', EntitySetting::current()->payroll_operator);
    }

    public function test_update_keeps_the_payroll_operator_when_it_is_not_sent(): void
    {
        $this->updateEntitySettings(['payroll_operator' => 'SOI']);

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame('SOI', EntitySetting::current()->payroll_operator);
    }

    public function test_update_rejects_a_payroll_operator_the_financiero_api_would_reject(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['payroll_operator' => str_repeat('a', 256)]))
            ->assertSessionHasErrors('payroll_operator');
    }

    public function test_update_never_touches_the_invoice_template(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => 'boxed']);

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'persuasive_invoice_template' => 'coded_header',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('boxed', EntitySetting::current()->persuasive_invoice_template);
    }

    public function test_update_can_clear_a_value(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['slogan' => null, 'bank_account' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(EntitySetting::current()->slogan);
        $this->assertNull(EntitySetting::current()->bank_account);
    }

    public function test_update_rejects_invalid_input(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'email' => 'not-an-email',
                'website' => 'not a url',
                'entity' => str_repeat('a', 256),
            ]))
            ->assertSessionHasErrors(['email', 'website', 'entity']);
    }

    public function test_a_change_is_audited_for_staff_in_the_settings_log(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload(['bank_account' => '555']));

        $activity = Activity::query()->where('subject_type', 'entity_setting')->where('event', 'updated')->latest('id')->firstOrFail();

        $this->assertSame('settings', $activity->log_name);
        $this->assertSame($this->user->getKey(), $activity->causer_id);
        $this->assertSame('555', $activity->attribute_changes['attributes']['bank_account']);
    }

    private function storedLogo(): ?string
    {
        return TreasuryLogoHelper::base64ForTenant();
    }

    private function storedSignature(): ?string
    {
        return TreasurySignatureHelper::base64ForTenant();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function upload(array $overrides): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload($overrides))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_update_stores_the_logo_where_the_pdf_helper_reads_it(): void
    {
        $this->assertNull($this->storedLogo());

        $this->upload(['logo_file' => UploadedFile::fake()->image('logo.png')]);

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedLogo());
        $this->assertNull($this->storedSignature());
    }

    public function test_update_stores_the_signature_where_the_pdf_helper_reads_it(): void
    {
        $this->assertNull($this->storedSignature());

        $this->upload(['signature_file' => UploadedFile::fake()->image('signature.png')]);

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedSignature());
    }

    public function test_logo_and_signature_are_stored_independently(): void
    {
        $this->upload([
            'logo_file' => UploadedFile::fake()->image('logo.png'),
            'signature_file' => UploadedFile::fake()->image('signature.jpg'),
        ]);
        $signature = $this->storedSignature();

        $this->upload(['logo_file' => UploadedFile::fake()->image('new-logo.jpg')]);

        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $this->storedLogo());
        $this->assertSame($signature, $this->storedSignature());
    }

    public function test_uploading_a_new_signature_replaces_the_previous_one(): void
    {
        $this->upload(['signature_file' => UploadedFile::fake()->image('first.png')]);
        $this->upload(['signature_file' => UploadedFile::fake()->image('second.jpg')]);

        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $this->storedSignature());
        $this->assertFileDoesNotExist(storage_path('app/private/signature.png'));
    }

    public function test_updating_without_a_file_keeps_the_existing_images(): void
    {
        $this->upload([
            'logo_file' => UploadedFile::fake()->image('logo.png'),
            'signature_file' => UploadedFile::fake()->image('signature.png'),
        ]);
        $logo = $this->storedLogo();
        $signature = $this->storedSignature();

        $this->upload(['slogan' => 'Otro lema']);

        $this->assertSame($logo, $this->storedLogo());
        $this->assertSame($signature, $this->storedSignature());
    }

    public function test_non_image_uploads_are_rejected(): void
    {
        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'logo_file' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
                'signature_file' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf'),
            ]))
            ->assertSessionHasErrors(['logo_file', 'signature_file']);

        $this->assertNull($this->storedLogo());
        $this->assertNull($this->storedSignature());
    }

    public function test_edit_page_exposes_the_current_images(): void
    {
        $this->upload(['signature_file' => UploadedFile::fake()->image('signature.png')]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.authorization.entity_settings.edit'))
            ->assertInertia(fn ($page) => $page
                ->where('signature', $this->storedSignature())
                ->where('logo', null));
    }

    /**
     * PHP never populates $_FILES for a real PUT/PATCH request body, only
     * POST, so the page submits updates as POST with a spoofed `_method`
     * field. Exercise that exact shape rather than the `patch()` test helper,
     * which builds the request object directly and would mask the limitation.
     */
    public function test_update_via_method_spoofed_post_stores_the_logo(): void
    {
        $this->actingAs($this->user, 'office')
            ->post(route('office.authorization.entity_settings.update'), $this->payload([
                '_method' => 'patch',
                'logo_file' => UploadedFile::fake()->image('logo.png'),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->storedLogo());
    }

    public function test_an_image_upload_is_audited_for_staff_in_the_settings_log(): void
    {
        $this->upload(['logo_file' => UploadedFile::fake()->image('logo.png')]);

        $activity = Activity::query()->where('subject_type', 'entity_setting')->whereNotNull('properties->images_replaced')->latest('id')->firstOrFail();

        $this->assertSame('settings', $activity->log_name);
        $this->assertSame('updated', $activity->event);
        $this->assertSame($this->user->getKey(), $activity->causer_id);
        $this->assertSame(['logo'], $activity->properties['images_replaced']);
    }

    public function test_viewers_cannot_upload_images(): void
    {
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView)->create();

        $this->actingAs($viewer, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload([
                'logo_file' => UploadedFile::fake()->image('logo.png'),
            ]))
            ->assertForbidden();

        $this->assertNull($this->storedLogo());
    }

    public function test_it_needs_the_entity_settings_permissions(): void
    {
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::EntitySettingsView)->create();
        $nobody = OfficeUserFactory::new()->withoutRoles()->create();

        $this->actingAs($viewer, 'office')->get(route('office.authorization.entity_settings.edit'))->assertOk();
        $this->actingAs($viewer, 'office')->patch(route('office.authorization.entity_settings.update'), $this->payload())->assertForbidden();
        $this->actingAs($nobody, 'office')->get(route('office.authorization.entity_settings.edit'))->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('office.authorization.entity_settings.edit'))->assertRedirect();
    }

    public function test_the_editor_does_not_exist_while_tenant_settings_is_off(): void
    {
        TenantFeature::TenantSettings->deactivate($this->tenant);

        $this->actingAs($this->user, 'office')
            ->get(route('office.authorization.entity_settings.edit'))
            ->assertNotFound();

        $this->actingAs($this->user, 'office')
            ->patch(route('office.authorization.entity_settings.update'), $this->payload())
            ->assertNotFound();
    }
}

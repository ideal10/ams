<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Tests\TenantTestCase;

class DocumentSettingControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_edit_renders_the_current_settings(): void
    {
        DocumentSettingFactory::new()->create(['treasurer_name' => 'Tesorera', 'treasurer_title' => 'Tesorera Municipal', 'barcode_prefix' => '415']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.edit'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/document-settings/Edit')
            ->where('settings.treasurer_name', 'Tesorera')
            ->where('settings.treasurer_title', 'Tesorera Municipal')
            ->where('settings.barcode_prefix', '415'));
    }

    public function test_edit_renders_empty_settings_for_a_tenant_without_any(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.edit'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->where('settings.treasurer_name', null));
    }

    public function test_update_creates_the_single_settings_row_and_then_updates_it(): void
    {
        foreach (['Primera', 'Segunda'] as $name) {
            $this->actingAs($this->user, 'private')
                ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                    'treasurer_name' => $name,
                    'treasurer_title' => 'Tesorera Municipal',
                    'clearance_signer_name' => 'Firmante',
                    'clearance_signer_title' => 'Secretario de Hacienda',
                    'property_tax_article' => 'Acuerdo 015 de 2016',
                    'notification_article' => 'artículos 720 y 722',
                    'barcode_prefix' => '415',
                    'barcode_code' => '7709998001234',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(1, DocumentSetting::count());
        $this->assertSame('Segunda', DocumentSetting::current()->treasurer_name);
        $this->assertSame('Tesorera Municipal', DocumentSetting::current()->treasurer_title);
        $this->assertTrue(DocumentSetting::current()->hasBarcode());
    }

    public function test_the_barcode_needs_both_its_prefix_and_its_code(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'barcode_prefix' => '415',
            ]);

        $response->assertSessionHasErrors('barcode_code');
        $this->assertFalse(DocumentSetting::query()->exists());
    }

    public function test_barcode_values_must_be_digits(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'barcode_prefix' => '41A',
                'barcode_code' => '123',
            ]);

        $response->assertSessionHasErrors('barcode_prefix');
    }
}

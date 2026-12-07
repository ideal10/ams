<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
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
                    'legal_basis_text' => 'Acuerdo 015 de 2016',
                    'appeal_text' => 'los artículos 720 y siguientes del Estatuto Tributario',
                    'notification_text' => 'artículo 565 del Estatuto Tributario',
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
        $this->assertSame('artículo 565 del Estatuto Tributario', DocumentSetting::current()->notification_text);
    }

    public function test_update_stores_the_opening_line_toggle(): void
    {
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'treasurer_title' => 'Tesorera Municipal',
                'issuer_uses_treasurer_title' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(DocumentSetting::current()->issuer_uses_treasurer_title);
    }

    public function test_preview_applies_the_unsaved_opening_line_toggle_and_treasurer_title(): void
    {
        Pdf::fake();
        tenant()->update(['entity' => 'Secretaría de Hacienda']);
        DocumentSettingFactory::new()->create(['treasurer_title' => 'Guardado', 'issuer_uses_treasurer_title' => false]);

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview', [
                'treasurer_title' => 'Tesorero Municipal',
                'issuer_uses_treasurer_title' => '1',
            ]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->contains('El Tesorero Municipal del'));
        $this->assertFalse(DocumentSetting::current()->issuer_uses_treasurer_title);
        $this->assertSame('Guardado', DocumentSetting::current()->treasurer_title);
    }

    public function test_the_treasurer_title_article_must_be_la_or_el(): void
    {
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'treasurer_title_article' => 'Los',
            ])
            ->assertSessionHasErrors('treasurer_title_article');

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'treasurer_title' => 'Tesorera Municipal',
                'treasurer_title_article' => 'La',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('La', DocumentSetting::current()->treasurer_title_article);

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'treasurer_title_article' => null,
            ])
            ->assertSessionHasErrors('treasurer_title_article');
    }

    public function test_preview_applies_the_unsaved_article(): void
    {
        Pdf::fake();

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview', [
                'treasurer_title' => 'Tesorera Municipal',
                'treasurer_title_article' => 'La',
                'issuer_uses_treasurer_title' => '1',
            ]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->contains('La Tesorera Municipal del'));
    }

    public function test_preview_validation_errors_are_json_for_the_modal(): void
    {
        $this->actingAs($this->user, 'private')
            ->getJson(route('private.treasury.property_tax_settings.document_settings.preview', [
                'appeal_text' => str_repeat('a', 1001),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('appeal_text');
    }

    public function test_edit_sends_the_legal_text_labels_and_their_preview_context(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.edit'))
            ->assertInertia(fn ($page) => $page
                ->where('labels.legal_basis_text', 'Fundamento legal')
                ->where('labels.appeal_text', 'Fundamento del recurso')
                ->where('labels.notification_text', 'Fundamento de la notificación')
                ->has('preview_context.legal_basis_text', 2)
                ->has('preview_context.appeal_text', 2)
                ->has('preview_context.notification_text', 2)
                ->where('treasurer_title_label', 'Cargo del tesorero')
                ->where('treasurer_title_articles', ['La', 'El'])
                ->has('tenant_entity')
                ->has('tenant_name')
                ->where('settings.issuer_uses_treasurer_title', null));
    }

    public function test_legal_texts_are_limited_to_1000_characters(): void
    {
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'appeal_text' => str_repeat('a', 1001),
            ])
            ->assertSessionHasErrors('appeal_text');
    }

    public function test_preview_renders_a_pdf_with_the_unsaved_texts_and_stores_nothing(): void
    {
        DocumentSettingFactory::new()->create(['legal_basis_text' => 'Guardado']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview', [
                'legal_basis_text' => 'Sin guardar',
            ]));

        $response->assertOk();
        $this->assertStringStartsWith('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame('Guardado', DocumentSetting::current()->legal_basis_text);
        $this->assertSame(1, DocumentSetting::count());
    }

    public function test_preview_uses_made_up_sample_data_instead_of_any_real_invoice(): void
    {
        Pdf::fake();

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'REAL TAXPAYER NAME'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->create(['cadastral_code' => '999888777666555']);
        PersuasiveInvoice::create([
            'property_id' => $property->id,
            'consecutive' => 4321,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now(),
        ]);

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview', ['appeal_text' => 'Texto sin guardar']))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->contains('CONTRIBUYENTE DE EJEMPLO')
            && $pdf->contains('Texto sin guardar')
            && ! $pdf->contains(['REAL TAXPAYER NAME', '999888777666555']));
    }

    public function test_preview_works_for_a_tenant_without_settings(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview'))
            ->assertOk();

        $this->assertFalse(DocumentSetting::query()->exists());
    }

    public function test_preview_rejects_texts_longer_than_1000_characters(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview', [
                'notification_text' => str_repeat('a', 1001),
            ]))
            ->assertSessionHasErrors('notification_text');
    }

    public function test_preview_needs_the_document_settings_view_permission(): void
    {
        $user = PrivateUserFactory::new()->withPermissions(Permission::PropertyTaxDocumentSettingsView)->create();
        $userWithout = PrivateUserFactory::new()->withoutRoles()->create();

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview'))
            ->assertOk();

        $this->actingAs($userWithout, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.preview'))
            ->assertForbidden();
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

    public function test_edit_sends_the_generation_mode_and_its_options(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.document_settings.edit'));

        $response->assertInertia(fn ($page) => $page
            ->where('settings.persuasive_invoice_generation_mode', 'mass')
            ->has('generation_modes', 3)
            ->where('generation_modes.0', ['value' => 'mass', 'label' => 'Generación masiva']));
    }

    public function test_update_stores_the_generation_mode(): void
    {
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'persuasive_invoice_generation_mode' => 'both',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(PersuasiveInvoiceGenerationMode::BOTH, DocumentSetting::current()->persuasive_invoice_generation_mode);
    }

    public function test_the_generation_mode_must_be_mass_manual_or_both(): void
    {
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.document_settings.update'), [
                'persuasive_invoice_generation_mode' => 'sometimes',
            ])
            ->assertSessionHasErrors('persuasive_invoice_generation_mode');
    }
}

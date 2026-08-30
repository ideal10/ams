<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveInvoiceTemplateSettingControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_edit_renders_current_value_and_options(): void
    {
        tenant()->update(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::CODED_HEADER->value]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.persuasive_invoice_template.edit'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/persuasive-invoice-template/Edit')
            ->where('template', PersuasiveInvoiceTemplate::CODED_HEADER->value)
            ->has('options', 2));
    }

    public function test_update_persists_a_valid_value(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.persuasive_invoice_template.update'), [
                'persuasive_invoice_template' => PersuasiveInvoiceTemplate::CODED_HEADER->value,
            ]);

        $response->assertRedirect();
        $this->assertSame(PersuasiveInvoiceTemplate::CODED_HEADER->value, tenant()->fresh()->persuasive_invoice_template);
    }

    public function test_update_rejects_an_invalid_value(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.persuasive_invoice_template.update'), [
                'persuasive_invoice_template' => 'not-a-real-template',
            ]);

        $response->assertSessionHasErrors('persuasive_invoice_template');
        $this->assertNull(tenant()->fresh()->persuasive_invoice_template);
    }
}

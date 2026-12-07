<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Models\EntitySetting;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Tests\TenantTestCase;

class PersuasiveInvoiceTemplateSettingControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
    }

    public function test_edit_renders_current_value_and_options(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::CODED_HEADER->value]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.property_tax_settings.persuasive_invoice_template.edit'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/persuasive-invoice-template/Edit')
            ->where('template', PersuasiveInvoiceTemplate::CODED_HEADER->value)
            ->has('options', count(PersuasiveInvoiceTemplate::cases())));
    }

    public function test_update_persists_a_valid_value(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->patch(route('office.treasury.property_tax_settings.persuasive_invoice_template.update'), [
                'persuasive_invoice_template' => PersuasiveInvoiceTemplate::CODED_HEADER->value,
            ]);

        $response->assertRedirect();
        $this->assertSame(PersuasiveInvoiceTemplate::CODED_HEADER->value, EntitySetting::current()->persuasive_invoice_template);
    }

    public function test_update_rejects_an_invalid_value(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->patch(route('office.treasury.property_tax_settings.persuasive_invoice_template.update'), [
                'persuasive_invoice_template' => 'not-a-real-template',
            ]);

        $response->assertSessionHasErrors('persuasive_invoice_template');
        $this->assertNull(EntitySetting::current()->persuasive_invoice_template);
    }
}

<?php

namespace Tests\Counter\Feature;

use App\Office\Models\EntitySetting;
use Tests\TenantTestCase;

class SharedEntitySettingsTest extends TenantTestCase
{
    public function test_counter_pages_get_the_public_entity_settings_only(): void
    {
        EntitySetting::current()->update([
            'entity' => 'Municipio de Prueba',
            'address' => 'Calle 1',
            'bank_account' => '99887766',
            'payroll_operator' => 'SOI',
        ]);

        $this->get(route('counter.login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entity.settings.entity', 'Municipio de Prueba')
                ->where('entity.settings.address', 'Calle 1')
                ->missing('entity.settings.bank_account')
                ->missing('entity.settings.payroll_operator')
                ->missing('entity.settings.persuasive_invoice_template'));
    }

    public function test_no_page_shares_the_tenant_row_or_its_data_keys(): void
    {
        $this->tenant->financiero_api_token = 'secret-token';
        $this->tenant->legacy_database_credentials = ['password' => 'secret-password'];
        $this->tenant->save();

        $response = $this->get(route('counter.login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->missing('tenant'));

        $this->assertStringNotContainsString('secret-token', $response->getContent());
        $this->assertStringNotContainsString('secret-password', $response->getContent());
    }
}

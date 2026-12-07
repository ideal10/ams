<?php

namespace Tests\Office\Feature;

use App\Office\Models\EntitySetting;
use Database\Factories\Office\Models\OfficeUserFactory;
use Tests\TenantTestCase;

class SharedEntitySettingsTest extends TenantTestCase
{
    public function test_office_pages_get_every_entity_setting(): void
    {
        EntitySetting::current()->update(['bank_account' => '99887766', 'payroll_operator' => 'SOI', 'persuasive_invoice_template' => 'boxed']);

        $this->actingAs(OfficeUserFactory::new()->create(), 'office')
            ->get(route('office.root'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entity.settings.bank_account', '99887766')
                ->where('entity.settings.payroll_operator', 'SOI')
                ->where('entity.settings.persuasive_invoice_template', 'boxed')
                ->missing('tenant'));
    }
}

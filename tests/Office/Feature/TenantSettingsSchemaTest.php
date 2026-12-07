<?php

namespace Tests\Office\Feature;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class TenantSettingsSchemaTest extends TenantTestCase
{
    public function test_the_tenant_database_has_the_entity_settings_table(): void
    {
        $this->assertTrue(Schema::hasTable('entity_settings'));
        $this->assertTrue(Schema::hasColumns('entity_settings', [
            'department', 'entity', 'identification_number', 'identification_type', 'slogan', 'address',
            'email', 'website', 'phone_number', 'bank_account', 'payroll_operator', 'persuasive_invoice_template',
        ]));
    }

    public function test_the_tenant_database_has_its_own_electronic_payment_settings_without_a_tenant_key(): void
    {
        $this->assertTrue(Schema::hasTable('electronic_payment_settings'));
        $this->assertTrue(Schema::hasColumns('electronic_payment_settings', ['id', 'type', 'is_active', 'settings', 'deleted_at']));
        $this->assertFalse(Schema::hasColumn('electronic_payment_settings', 'tenant_id'));
    }

    public function test_a_tenant_can_be_created_without_a_department(): void
    {
        $id = (string) Str::ulid();

        $this->tenant->getConnection()->table('tenants')->insert(['id' => $id, 'name' => 'Sin departamento']);

        $this->assertNull($this->tenant->getConnection()->table('tenants')->where('id', $id)->value('department'));
    }
}

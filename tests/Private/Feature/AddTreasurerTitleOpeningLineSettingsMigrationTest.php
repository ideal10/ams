<?php

namespace Tests\Private\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class AddTreasurerTitleOpeningLineSettingsMigrationTest extends TenantTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_04_210000_add_treasurer_title_opening_line_settings_to_property_tax_document_settings_table.php');
    }

    public function test_up_gives_existing_settings_el_and_leaves_the_toggle_off(): void
    {
        $this->migration()->down();

        $id = DB::table('property_tax_document_settings')->insertGetId(['treasurer_title' => 'Tesorera Municipal']);

        $this->migration()->up();

        $row = DB::table('property_tax_document_settings')->find($id);
        $this->assertSame('El', $row->treasurer_title_article);
        $this->assertEquals(0, $row->issuer_uses_treasurer_title);
    }
}

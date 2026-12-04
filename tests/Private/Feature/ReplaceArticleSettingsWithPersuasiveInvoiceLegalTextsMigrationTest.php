<?php

namespace Tests\Private\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

class ReplaceArticleSettingsWithPersuasiveInvoiceLegalTextsMigrationTest extends TenantTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_04_120000_replace_article_settings_with_persuasive_invoice_legal_texts.php');
    }

    /**
     * Puts the table back in its pre-migration shape with the given rows.
     *
     * @param  list<array{property_tax_article: ?string, notification_article: ?string}>  $rows
     * @return list<int>
     */
    private function seedPreviousSchema(array $rows): array
    {
        $this->migration()->down();

        return array_map(fn (array $row) => DB::table('property_tax_document_settings')->insertGetId($row), $rows);
    }

    public function test_up_turns_the_old_articles_into_the_wording_the_invoice_printed(): void
    {
        [$both, $propertyTaxOnly, $neither] = $this->seedPreviousSchema([
            ['property_tax_article' => 'Acuerdo 015 de 2016', 'notification_article' => 'artículos 720 y 722'],
            ['property_tax_article' => 'Acuerdo 015 de 2016', 'notification_article' => null],
            ['property_tax_article' => null, 'notification_article' => null],
        ]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('property_tax_document_settings', 'property_tax_article'));
        $this->assertFalse(Schema::hasColumn('property_tax_document_settings', 'notification_article'));

        $rows = DB::table('property_tax_document_settings')->get()->keyBy('id');

        $this->assertSame('Acuerdo 015 de 2016', $rows[$both]->legal_basis_text);
        $this->assertSame('los artículos 720 y 722 y siguientes del Acuerdo 015 de 2016', $rows[$both]->appeal_text);
        $this->assertNull($rows[$both]->notification_text);

        $this->assertSame('Acuerdo 015 de 2016', $rows[$propertyTaxOnly]->legal_basis_text);
        $this->assertNull($rows[$propertyTaxOnly]->appeal_text);

        $this->assertNull($rows[$neither]->legal_basis_text);
        $this->assertNull($rows[$neither]->appeal_text);
    }

    public function test_up_composes_the_appeal_text_without_a_property_tax_article(): void
    {
        [$id] = $this->seedPreviousSchema([
            ['property_tax_article' => null, 'notification_article' => 'artículos 720 y 722'],
        ]);

        $this->migration()->up();

        $this->assertSame('los artículos 720 y 722 y siguientes', DB::table('property_tax_document_settings')->find($id)->appeal_text);
    }

    public function test_down_restores_the_property_tax_article_from_the_legal_basis(): void
    {
        $id = DB::table('property_tax_document_settings')->insertGetId([
            'legal_basis_text' => 'Acuerdo 015 de 2016',
            'appeal_text' => 'los artículos 720 y siguientes',
        ]);

        $this->migration()->down();

        $row = DB::table('property_tax_document_settings')->find($id);
        $this->assertSame('Acuerdo 015 de 2016', $row->property_tax_article);
        $this->assertNull($row->notification_article);
        $this->assertFalse(Schema::hasColumn('property_tax_document_settings', 'legal_basis_text'));

        // Leave the schema as the other tests expect it.
        $this->migration()->up();
    }
}

<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Services\PropertyHealth\CheckRegistry;
use App\Admin\Services\PropertyHealth\Checks\TextChecks;
use App\Admin\Services\PropertyHealth\TextScanCheck;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

/**
 * Each test seeds one row a check must report next to clean rows it must not.
 * Rows go in through the query builder so deliberately broken data (unknown
 * enum values, soft-deleted properties, shifted timestamps) is not rejected.
 */
class PropertyChecksTest extends TenantTestCase
{
    private int $typeId;

    private int $codeCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->typeId = DB::table('property_types')->insertGetId(['name' => 'Urbano', 'code' => '01', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_soft_deleted_properties(): void
    {
        $deleted = $this->property(['deleted_at' => now()]);
        $this->cleanProperty();

        $this->assertSame([$deleted], $this->found('properties.soft-deleted'));
    }

    public function test_duplicate_properties_are_found_by_the_normalized_code(): void
    {
        $plain = $this->property(['cadastral_code' => '0101']);
        $spaced = $this->property(['cadastral_code' => '01 01']);
        $this->property(['cadastral_code' => '0202']);

        $this->assertEqualsCanonicalizing([$plain, $spaced], $this->found('properties.duplicate-code'));
    }

    public function test_the_same_registration_number_on_different_properties(): void
    {
        $a = $this->property(['registration_number' => '50C-1']);
        $b = $this->property(['registration_number' => '50C-1']);
        $this->property(['registration_number' => '50C-2']);

        $this->assertEqualsCanonicalizing([$a, $b], $this->found('properties.duplicate-registration'));
    }

    public function test_cadastral_codes_that_are_not_25_digits(): void
    {
        $short = $this->property(['cadastral_code' => '123']);
        $this->property(['cadastral_code' => str_repeat('7', 25)]);
        $this->property(['cadastral_code' => 'ABC', 'deleted_at' => now()]);

        $this->assertSame([$short], $this->found('properties.cadastral-format'));
    }

    public function test_properties_without_records_or_owners(): void
    {
        $complete = $this->cleanProperty();
        $noOwners = $this->property();
        $this->record($noOwners, 2024);
        $noRecords = $this->property();
        $this->owner($noRecords, 2024);
        $empty = $this->property();

        $this->assertEqualsCanonicalizing([$noOwners, $empty], $this->found('properties.no-owners'));
        $this->assertEqualsCanonicalizing([$noRecords, $empty], $this->found('properties.no-records'));
        $this->assertNotContains($complete, $this->found('properties.no-owners'));
    }

    public function test_blank_or_padded_registration_numbers(): void
    {
        $blank = $this->property(['registration_number' => '']);
        $padded = $this->property(['registration_number' => '50C-1 ']);
        $this->property(['registration_number' => '50C-2']);
        $this->property(['registration_number' => null]);

        $this->assertEqualsCanonicalizing([$blank, $padded], $this->found('properties.registration-format'));
    }

    public function test_record_checks(): void
    {
        $property = $this->property();
        $this->owner($property, 2024);
        $twinA = $this->record($property, 2024);
        $twinB = $this->record($property, 2024);
        $placeholder = $this->record($property, 2023, ['address' => '', 'hectares' => 0, 'square_meters' => 0, 'built_area' => 0]);
        $noType = $this->record($property, 2022, ['property_type_id' => null]);
        $unknownType = $this->record($property, 2021, ['property_type_id' => 9999]);
        $oldYear = $this->record($property, 1950);
        $farYear = $this->record($property, 2155);
        $both = $this->record($property, 2020, ['paid_at' => now(), 'settled_at' => now()]);

        $this->assertSame(["{$property}:2024"], $this->found('records.multiple-versions'));
        $this->assertSame([$placeholder], $this->found('records.placeholder'));
        $this->assertEqualsCanonicalizing([$noType, $unknownType], $this->found('records.bad-property-type'));
        $this->assertEqualsCanonicalizing([$oldYear, $farYear], $this->found('records.bad-fiscal-year'));
        $this->assertSame([$both], $this->found('records.paid-and-settled'));
        $this->assertNotContains($twinA, $this->found('records.placeholder'));
        $this->assertNotContains($twinB, $this->found('records.bad-fiscal-year'));
    }

    public function test_an_owner_with_an_unknown_document_type_is_blocking(): void
    {
        $property = $this->property();
        $bad = $this->owner($property, 2024, ['identification_type' => 'CC']);
        $this->owner($property, 2024, ['identification_type' => 'cc', 'order' => 2]);

        $this->assertSame([$bad], $this->found('owners.invalid-type'));
    }

    public function test_main_owner_checks(): void
    {
        $twoMains = $this->property();
        $this->owner($twoMains, 2024, ['is_main' => true, 'order' => 1]);
        $this->owner($twoMains, 2024, ['is_main' => true, 'order' => 2]);
        $noMain = $this->property();
        $this->owner($noMain, 2024, ['is_main' => false, 'order' => 1]);
        $fine = $this->property();
        $this->owner($fine, 2024, ['is_main' => true, 'order' => 1]);
        $this->owner($fine, 2024, ['is_main' => false, 'order' => 2]);

        $this->assertSame(["{$twoMains}:2024"], $this->found('owners.multiple-main'));
        $this->assertSame(["{$noMain}:2024"], $this->found('owners.no-main'));
    }

    public function test_duplicate_order_and_document(): void
    {
        $property = $this->property();
        $this->owner($property, 2024, ['order' => 1, 'identification_number' => '111']);
        $this->owner($property, 2024, ['order' => 1, 'identification_number' => '111']);
        $this->owner($property, 2024, ['order' => 2, 'identification_number' => '222']);

        $this->assertSame(["{$property}:2024:1"], $this->found('owners.duplicate-order'));
        $this->assertSame(["{$property}:2024:111"], $this->found('owners.duplicate-document'));
    }

    public function test_blank_and_placeholder_owner_fields(): void
    {
        $property = $this->property();
        $blankName = $this->owner($property, 2024, ['name' => '  ', 'order' => 1]);
        $blankDocument = $this->owner($property, 2024, ['identification_number' => '', 'order' => 2]);
        $zero = $this->owner($property, 2024, ['identification_number' => '0', 'order' => 3]);
        $zeros = $this->owner($property, 2024, ['identification_number' => '0000', 'order' => 4]);
        $this->owner($property, 2024, ['identification_number' => '10', 'order' => 5]);

        $this->assertEqualsCanonicalizing([$blankName, $blankDocument], $this->found('owners.blank-fields'));
        $this->assertEqualsCanonicalizing([$zero, $zeros], $this->found('owners.placeholder-document'));
    }

    public function test_owner_totals_years_and_deleted_owners(): void
    {
        $mismatch = $this->property();
        $this->owner($mismatch, 2024, ['order' => 1, 'total' => 3]);
        $this->owner($mismatch, 2024, ['order' => 2, 'total' => 3]);
        $nullTotal = $this->property();
        $this->owner($nullTotal, 2024, ['total' => null]);
        $correct = $this->property();
        $this->owner($correct, 2024, ['total' => 1]);

        $oldOwner = $this->owner($correct, 1950, ['order' => 2, 'total' => 1]);

        $allDeleted = $this->property();
        $this->owner($allDeleted, 2024, ['deleted_at' => now()]);

        $this->assertEqualsCanonicalizing(["{$mismatch}:2024", "{$nullTotal}:2024"], $this->found('owners.total-mismatch'));
        $this->assertSame([$oldOwner], $this->found('owners.bad-year'));
        $this->assertSame([$allDeleted], $this->found('owners.all-deleted'));
    }

    public function test_timestamp_checks(): void
    {
        $property = $this->property();
        $backwards = $this->owner($property, 2024, ['order' => 1, 'created_at' => '2024-05-02 00:00:00', 'updated_at' => '2024-05-01 19:00:00']);
        $deletedFirst = $this->owner($property, 2024, ['order' => 2, 'created_at' => '2024-05-02 00:00:00', 'updated_at' => '2024-05-03 00:00:00', 'deleted_at' => '2024-05-01 00:00:00']);
        $future = $this->owner($property, 2024, ['order' => 3, 'created_at' => now()->addDays(10)->startOfDay(), 'updated_at' => now()->addDays(10)->startOfDay()]);
        $shifted = $this->owner($property, 2024, ['order' => 4, 'created_at' => '2024-05-01 05:00:00', 'updated_at' => '2024-05-01 05:00:00']);
        $era = $this->record($property, 2024, ['created_at' => '2025-03-05 05:00:00', 'updated_at' => '2025-03-05 05:00:00']);

        $this->assertSame([$backwards], $this->found('timestamps.updated-before-created'));
        $this->assertSame([$deletedFirst], $this->found('timestamps.deleted-before-created'));
        $this->assertSame([$future], $this->found('timestamps.future'));
        $this->assertSame([$shifted], $this->found('timestamps.business-date-not-midnight'));
        $this->assertSame([$era], $this->found('timestamps.era-boundary'));
    }

    public function test_timestamp_findings_name_the_table_they_came_from(): void
    {
        $property = $this->property(['created_at' => '2024-05-02 00:00:00', 'updated_at' => '2024-05-01 00:00:00']);

        $items = (new CheckRegistry)->find('timestamps.updated-before-created')->findings(1, 25)->items();

        $this->assertSame('properties', $items[0]['subject_type']);
        $this->assertSame($property, $items[0]['subject_id']);
    }

    public function test_documents_without_a_property_and_assessments_without_a_record(): void
    {
        $property = $this->property();
        $orphanInvoice = Invoice::create(['property_id' => null, 'consecutive' => 77, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);
        Invoice::create(['property_id' => $property, 'consecutive' => 78, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);

        $deletedRecord = $this->record($property, 2023, ['deleted_at' => now()]);
        $liveRecord = $this->record($property, 2024);
        $statute = StatuteFactory::new()->create();
        $orphanAssessment = $this->assessment($statute->id, $deletedRecord);
        $this->assessment($statute->id, $liveRecord);

        $this->assertSame(['property_tax_invoices:'.$orphanInvoice->id], $this->found('integrity.documents-without-property'));
        $this->assertSame([$orphanAssessment], $this->found('integrity.assessments-without-record'));
    }

    public function test_text_checks_read_values_and_cap_nothing_for_clean_data(): void
    {
        $property = $this->property();
        $mojibake = $this->owner($property, 2024, ['name' => 'MuÃ±oz', 'order' => 1]);
        $padded = $this->owner($property, 2024, ['name' => ' Ana', 'order' => 2]);
        $nbsp = $this->owner($property, 2024, ['name' => "Luis\u{00A0}Gomez", 'order' => 3]);
        $this->owner($property, 2024, ['name' => 'Muñoz', 'order' => 4]);

        $mojibakeFound = (new CheckRegistry)->find('text.mojibake');
        $whitespaceFound = (new CheckRegistry)->find('text.whitespace');

        $this->assertInstanceOf(TextScanCheck::class, $mojibakeFound);
        $this->assertSame([$mojibake.':name'], array_column($mojibakeFound->findings(1, 25)->items(), 'subject_id'));
        $this->assertEqualsCanonicalizing([$padded.':name', $nbsp.':name'], array_column($whitespaceFound->findings(1, 25)->items(), 'subject_id'));
        $this->assertSame(0, (new CheckRegistry)->find('text.invalid-utf8')->count());
    }

    public function test_text_detectors(): void
    {
        $this->assertNotNull(TextChecks::invalidUtf8("Mu\xF1oz"));
        $this->assertNull(TextChecks::invalidUtf8('Muñoz'));
        $this->assertNotNull(TextChecks::mojibake('CÃ¡rdenas'));
        $this->assertNull(TextChecks::mojibake('Cárdenas'));
        $this->assertSame('Leading or trailing space', TextChecks::strayWhitespace('Ana '));
        $this->assertSame('Repeated spaces', TextChecks::strayWhitespace('Ana  Maria'));
        $this->assertSame('Control character', TextChecks::strayWhitespace("Ana\x07"));
        $this->assertNull(TextChecks::strayWhitespace('Ana Maria'));
    }

    /**
     * @return list<string> Sorted subject ids of a check's findings.
     */
    private function found(string $key): array
    {
        $ids = array_column((new CheckRegistry)->find($key)->findings(1, 100)->items(), 'subject_id');
        sort($ids);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function property(array $attributes = []): string
    {
        $id = (string) Str::ulid();
        DB::table('properties')->insert($attributes + [
            'id' => $id,
            'cadastral_code' => str_pad((string) ++$this->codeCounter, 25, '0', STR_PAD_LEFT),
            'registration_number' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * A property with a record and an owner for the current year that no check should flag.
     */
    private function cleanProperty(): string
    {
        $id = $this->property();
        $this->record($id, 2024);
        $this->owner($id, 2024, ['total' => 1]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(string $propertyId, int $year, array $attributes = []): string
    {
        $id = (string) Str::ulid();
        DB::table('property_records')->insert($attributes + [
            'id' => $id,
            'property_id' => $propertyId,
            'fiscal_year' => $year,
            'address' => 'Calle 1',
            'appraisal_value' => 1000,
            'hectares' => 0,
            'square_meters' => 10,
            'built_area' => 0,
            'property_type_id' => $this->typeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function owner(string $propertyId, int $year, array $attributes = []): string
    {
        $id = (string) Str::ulid();
        DB::table('property_owners')->insert($attributes + [
            'id' => $id,
            'property_id' => $propertyId,
            'fiscal_year' => $year,
            'name' => 'Ana Perez',
            'identification_type' => 'cc',
            'identification_number' => (string) random_int(100000, 999999),
            'order' => 1,
            'total' => null,
            'is_main' => false,
            'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
        ]);

        return $id;
    }

    private function assessment(int $statuteId, string $recordId): string
    {
        $id = (string) Str::ulid();
        DB::table('property_tax_assessments')->insert([
            'id' => $id,
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $recordId,
            'statute_id' => $statuteId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}

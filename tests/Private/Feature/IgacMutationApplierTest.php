<?php

namespace Tests\Private\Feature;

use App\Enums\IdType;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use App\Private\Services\Treasury\PropertyDataImport\IgacR1Data;
use App\Private\Services\Treasury\PropertyDataImport\IgacR2Data;
use App\Private\Services\Treasury\PropertyDataImport\IgacResData;
use App\Private\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Tests\TenantTestCase;

class IgacMutationApplierTest extends TenantTestCase
{
    private function r1(array $overrides = []): IgacR1Data
    {
        return new IgacR1Data(...array_merge([
            'cadastral_code' => '0100000000010001000000000',
            'property_type_code' => '01',
            'owner_order' => 1,
            'owner_total' => 1,
            'owner_name' => 'JUAN PEREZ',
            'document_type' => 'C',
            'document' => '123456',
            'address' => 'CALLE 1 # 2-3',
            'economic_destination_code' => 'A',
            'hectares' => 0.0,
            'square_meters' => 500.0,
            'built_area' => 120.0,
            'appraisal_value' => 10000000.0,
            'date' => Carbon::parse('2026-01-01'),
        ], $overrides));
    }

    public function test_r1_creates_property_record_and_owner(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        app(IgacMutationApplier::class)->applyR1($this->r1());

        $property = Property::where('cadastral_code', '0100000000010001000000000')->firstOrFail();

        $record = $property->records()->where('fiscal_year', 2026)->firstOrFail();
        $this->assertEquals('CALLE 1 # 2-3', $record->address);
        $this->assertSame('10000000.00', MoneyFactory::toDecimalString($record->appraisal_value));
        $this->assertEquals('A', $record->economic_destination_code);

        $owner = $property->owners()->where('fiscal_year', 2026)->firstOrFail();
        $this->assertEquals('JUAN PEREZ', $owner->name);
        $this->assertEquals('123456', $owner->identification_number);
        $this->assertTrue((bool) $owner->is_main); // order 1 → main owner
    }

    public function test_r1_maps_igac_document_type_codes_to_id_types(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        $cases = ['C' => IdType::CC, 'N' => IdType::NIT, 'X' => IdType::BLANK, ' ' => IdType::BLANK, '' => IdType::BLANK, 'Z' => IdType::BLANK];

        foreach ($cases as $code => $expected) {
            app(IgacMutationApplier::class)->applyR1($this->r1(['document_type' => (string) $code]));

            $owner = Property::where('cadastral_code', '0100000000010001000000000')->firstOrFail()
                ->owners()->where('fiscal_year', 2026)->firstOrFail();

            $this->assertSame($expected, $owner->identification_type, "IGAC code [{$code}]");
        }
    }

    public function test_r1_is_idempotent_per_year_and_order(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);
        $applier = app(IgacMutationApplier::class);

        $applier->applyR1($this->r1());
        $applier->applyR1($this->r1(['owner_name' => 'JUAN P PEREZ']));

        $property = Property::where('cadastral_code', '0100000000010001000000000')->firstOrFail();
        $this->assertEquals(1, $property->owners()->count());
        $this->assertEquals('JUAN P PEREZ', $property->owners()->first()->name);
        $this->assertEquals(1, $property->records()->count());
    }

    public function test_r2_updates_stratum_on_latest_record(): void
    {
        $property = PropertyFactory::new()
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'stratum' => null])
            ->create();

        app(IgacMutationApplier::class)->applyR2(new IgacR2Data(
            cadastral_code: $property->cadastral_code,
            owner_total: 1,
            stratum: 3,
        ));

        $this->assertEquals(3, $property->records()->first()->fresh()->stratum);
    }

    public function test_res_cancel_soft_deletes_record_and_owner_for_year(): void
    {
        $property = PropertyFactory::new()
            ->hasRecords(1, fn () => ['fiscal_year' => 2026])
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'identification_number' => '123456'])
            ->create();

        $res = new IgacResData(
            resolution_number: 'RES-1', filing_number: '', procedure_type: '01', mutation_class: '1',
            cadastral_code: $property->cadastral_code, property_type_code: '01',
            cancels: true, inscribes: false, record_type: 1,
            owner_order: 1, owner_total: 1,
            date: Carbon::parse('2026-06-15'),
            payload: $this->r1(['cadastral_code' => $property->cadastral_code, 'date' => Carbon::parse('2026-06-15'), 'document' => '123456']),
        );

        app(IgacMutationApplier::class)->applyRes($res);

        $this->assertEquals(0, $property->records()->count());
        $this->assertEquals(1, $property->records()->withTrashed()->count());
        $this->assertEquals(0, $property->owners()->count());
    }

    public function test_res_inscribe_applies_payload_like_r1(): void
    {
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        $res = new IgacResData(
            resolution_number: 'RES-2', filing_number: '', procedure_type: '02', mutation_class: '1',
            cadastral_code: '0100000000010001000000000', property_type_code: '01',
            cancels: false, inscribes: true, record_type: 1,
            owner_order: 1, owner_total: 1,
            date: Carbon::parse('2026-06-15'),
            payload: $this->r1(['date' => Carbon::parse('2026-06-15')]),
        );

        app(IgacMutationApplier::class)->applyRes($res);

        $this->assertNotNull(Property::where('cadastral_code', '0100000000010001000000000')->first());
    }
}

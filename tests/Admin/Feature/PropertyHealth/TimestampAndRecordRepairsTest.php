<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\CheckRegistry;
use App\Admin\Services\PropertyHealth\RepairCatalog;
use App\Admin\Services\PropertyHealth\RepairRunner;
use App\Admin\Services\PropertyHealth\RevertRunner;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

class TimestampAndRecordRepairsTest extends TenantTestCase
{
    private AdminUser $admin;

    private int $typeId;

    private int $statuteId;

    private int $codeCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = (new AdminUser)->forceFill(['id' => 7, 'name' => 'Dev Admin']);
        $this->typeId = DB::table('property_types')->insertGetId(['name' => 'Urbano', 'code' => '01', 'created_at' => now(), 'updated_at' => now()]);
        $this->statuteId = StatuteFactory::new()->create()->id;
    }

    public function test_keeping_the_newest_record_moves_assessments_and_retires_the_others(): void
    {
        $property = $this->property();
        $old = $this->record($property, 2024, ['created_at' => '2024-01-01 00:00:00']);
        $newest = $this->record($property, 2024, ['created_at' => '2024-03-01 00:00:00']);
        $mid = $this->record($property, 2024, ['created_at' => '2024-02-01 00:00:00']);
        $assessmentOnOld = $this->assessment($old);
        $assessmentOnMid = $this->assessment($mid);

        $run = $this->apply('records.keep-newest', ['subject_id' => "{$property}:2024"]);

        $this->assertNull($this->column('property_records', $newest, 'deleted_at'));
        $this->assertNotNull($this->column('property_records', $old, 'deleted_at'));
        $this->assertNotNull($this->column('property_records', $mid, 'deleted_at'));
        $this->assertSame([$newest, $newest], [$this->column('property_tax_assessments', $assessmentOnOld, 'record_id'), $this->column('property_tax_assessments', $assessmentOnMid, 'record_id')]);
        $this->assertSame([], array_column((new CheckRegistry)->find('records.multiple-versions')->findings(1, 25)->items(), 'subject_id'));

        (new RevertRunner)->revert($run, $this->admin, 'Reverting the record cleanup');

        $this->assertNull($this->column('property_records', $old, 'deleted_at'));
        $this->assertSame($old, $this->column('property_tax_assessments', $assessmentOnOld, 'record_id'));
    }

    public function test_the_reviewer_can_keep_an_older_version_and_paid_state_is_carried_over(): void
    {
        $property = $this->property();
        $older = $this->record($property, 2024, ['created_at' => '2024-01-01 00:00:00']);
        $newer = $this->record($property, 2024, ['created_at' => '2024-03-01 00:00:00', 'paid_at' => '2024-04-01 12:00:00']);

        $this->apply('records.keep-newest', ['subject_id' => "{$property}:2024", 'keep_record_id' => $older]);

        $this->assertNull($this->column('property_records', $older, 'deleted_at'));
        $this->assertNotNull($this->column('property_records', $newer, 'deleted_at'));
        $this->assertSame('2024-04-01 12:00:00', $this->column('property_records', $older, 'paid_at'));
    }

    public function test_keeping_a_record_needs_several_versions_of_the_same_year(): void
    {
        $property = $this->property();
        $only = $this->record($property, 2024);
        $other = $this->record($property, 2023);

        try {
            $this->preview('records.keep-newest', ['subject_id' => "{$property}:2024"]);
            $this->fail('A single record was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('subject_id', $e->errors());
        }

        $this->record($property, 2024);
        $this->expectException(ValidationException::class);
        $this->preview('records.keep-newest', ['subject_id' => "{$property}:2024", 'keep_record_id' => $other]);
        $this->assertNotNull($only);
    }

    public function test_aligning_updated_and_deleted_times(): void
    {
        $property = $this->property();
        $owner = $this->owner($property, 2024, ['created_at' => '2024-05-02 00:00:00', 'updated_at' => '2024-05-01 19:00:00']);
        $deleted = $this->owner($property, 2024, ['order' => 2, 'created_at' => '2024-05-02 00:00:00', 'updated_at' => '2024-05-03 00:00:00', 'deleted_at' => '2024-05-01 00:00:00']);

        $this->apply('timestamps.align-updated', ['subject_type' => 'property_owners', 'subject_id' => $owner]);
        $this->apply('timestamps.align-deleted', ['subject_type' => 'property_owners', 'subject_id' => $deleted]);

        $this->assertSame('2024-05-02 00:00:00', $this->column('property_owners', $owner, 'updated_at'));
        $this->assertSame('2024-05-03 00:00:00', $this->column('property_owners', $deleted, 'deleted_at'));
        $this->assertSame([], array_column((new CheckRegistry)->find('timestamps.updated-before-created')->findings(1, 25)->items(), 'subject_id'));
        $this->assertSame([], array_column((new CheckRegistry)->find('timestamps.deleted-before-created')->findings(1, 25)->items(), 'subject_id'));
    }

    public function test_aligning_a_timestamp_that_is_already_fine_is_refused(): void
    {
        $owner = $this->owner($this->property(), 2024);

        $this->expectException(ValidationException::class);

        $this->preview('timestamps.align-updated', ['subject_type' => 'property_owners', 'subject_id' => $owner]);
    }

    public function test_shifting_timestamps_by_hours(): void
    {
        $property = $this->property();
        $record = $this->record($property, 2024, ['created_at' => '2024-05-01 12:00:00', 'updated_at' => '2024-05-01 13:00:00']);

        $this->apply('timestamps.shift', ['subject_type' => 'property_records', 'subject_id' => $record, 'column' => 'all', 'hours' => '-5']);

        $this->assertSame(['2024-05-01 07:00:00', '2024-05-01 08:00:00'], [$this->column('property_records', $record, 'created_at'), $this->column('property_records', $record, 'updated_at')]);

        $this->apply('timestamps.shift', ['subject_type' => 'property_records', 'subject_id' => $record, 'column' => 'updated_at', 'hours' => '5']);

        $this->assertSame(['2024-05-01 07:00:00', '2024-05-01 13:00:00'], [$this->column('property_records', $record, 'created_at'), $this->column('property_records', $record, 'updated_at')]);
    }

    public function test_shift_input_is_validated(): void
    {
        $record = $this->record($this->property(), 2024);
        $base = ['subject_type' => 'property_records', 'subject_id' => $record, 'column' => 'created_at'];

        foreach (['0', '99', 'abc', '1.5', ''] as $hours) {
            try {
                $this->preview('timestamps.shift', $base + ['hours' => $hours]);
                $this->fail("Hours [{$hours}] were accepted.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('hours', $e->errors());
            }
        }

        foreach (['deleted_at', 'nonsense', 'name'] as $column) {
            try {
                $this->preview('timestamps.shift', ['column' => $column, 'hours' => '1'] + $base);
                $this->fail("Column [{$column}] was accepted.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('column', $e->errors());
            }
        }

        $this->expectException(ValidationException::class);
        $this->preview('timestamps.shift', ['subject_type' => 'users', 'subject_id' => $record, 'column' => 'created_at', 'hours' => '1']);
    }

    public function test_an_owner_business_date_may_not_move_to_another_day(): void
    {
        $owner = $this->owner($this->property(), 2024, ['created_at' => '2024-05-01 05:00:00']);
        $base = ['subject_type' => 'property_owners', 'subject_id' => $owner, 'column' => 'created_at'];

        $this->apply('timestamps.shift', ['hours' => '-5'] + $base);
        $this->assertSame('2024-05-01 00:00:00', $this->column('property_owners', $owner, 'created_at'));

        try {
            $this->preview('timestamps.shift', ['hours' => '-5'] + $base);
            $this->fail('A shift to the previous day was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('column', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->preview('timestamps.set-value', ['value' => '2024-05-01 10:00:00'] + $base);
    }

    public function test_setting_a_timestamp_to_a_typed_value(): void
    {
        $owner = $this->owner($this->property(), 2024, ['updated_at' => '2024-01-01 00:00:00']);
        $base = ['subject_type' => 'property_owners', 'subject_id' => $owner, 'column' => 'updated_at'];

        $this->apply('timestamps.set-value', ['value' => '2024-06-15 08:30:00'] + $base);

        $this->assertSame('2024-06-15 08:30:00', $this->column('property_owners', $owner, 'updated_at'));

        foreach (['yesterday', '2024-02-31 00:00:00', '2024-06-15', ''] as $value) {
            try {
                $this->preview('timestamps.set-value', ['value' => $value] + $base);
                $this->fail("Value [{$value}] was accepted.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('value', $e->errors());
            }
        }
    }

    public function test_snapping_a_business_date_to_midnight(): void
    {
        $owner = $this->owner($this->property(), 2024, ['created_at' => '2024-05-01 19:00:00']);
        $record = $this->record($this->property(), 2024);

        $this->apply('timestamps.snap-business-date', ['subject_type' => 'property_owners', 'subject_id' => $owner]);

        $this->assertSame('2024-05-01 00:00:00', $this->column('property_owners', $owner, 'created_at'));
        $this->assertSame([], array_column((new CheckRegistry)->find('timestamps.business-date-not-midnight')->findings(1, 25)->items(), 'subject_id'));

        $this->expectException(ValidationException::class);
        $this->preview('timestamps.snap-business-date', ['subject_type' => 'property_records', 'subject_id' => $record]);
    }

    public function test_the_token_of_a_soft_deleting_repair_survives_the_time_between_preview_and_apply(): void
    {
        $property = $this->property();
        $this->record($property, 2024, ['created_at' => '2024-01-01 00:00:00']);
        $this->record($property, 2024, ['created_at' => '2024-02-01 00:00:00']);
        $params = ['subject_id' => "{$property}:2024"];
        $token = $this->preview('records.keep-newest', $params);

        $this->travel(2)->minutes();

        $run = (new RepairRunner)->apply((new RepairCatalog)->actions()['records.keep-newest'], $params, $this->admin, 'Correcting the data after review', $token);

        $this->assertInstanceOf(PropertyRepairRun::class, $run);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function preview(string $repair, array $params): string
    {
        return (new RepairRunner)->preview((new RepairCatalog)->actions()[$repair], $params)->token();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function apply(string $repair, array $params): PropertyRepairRun
    {
        return (new RepairRunner)->apply((new RepairCatalog)->actions()[$repair], $params, $this->admin, 'Correcting the data after review', $this->preview($repair, $params));
    }

    private function column(string $table, string $id, string $column): mixed
    {
        return DB::table($table)->where('id', $id)->value($column);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function property(array $attributes = []): string
    {
        $id = (string) Str::ulid();
        DB::table('properties')->insert($attributes + [
            'id' => $id, 'cadastral_code' => str_pad((string) ++$this->codeCounter, 25, '0', STR_PAD_LEFT),
            'registration_number' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(string $propertyId, int $year, array $attributes = []): string
    {
        $id = (string) Str::ulid();
        DB::table('property_records')->insert($attributes + [
            'id' => $id, 'property_id' => $propertyId, 'fiscal_year' => $year, 'address' => 'Calle 1', 'appraisal_value' => 1000,
            'hectares' => 0, 'square_meters' => 10, 'built_area' => 0, 'property_type_id' => $this->typeId,
            'created_at' => now(), 'updated_at' => now(),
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
            'id' => $id, 'property_id' => $propertyId, 'fiscal_year' => $year, 'name' => 'Ana Perez', 'identification_type' => 'cc',
            'identification_number' => (string) random_int(100000, 999999), 'order' => 1, 'total' => null, 'is_main' => false,
            'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00',
        ]);

        return $id;
    }

    private function assessment(string $recordId): string
    {
        $id = (string) Str::ulid();
        DB::table('property_tax_assessments')->insert([
            'id' => $id, 'fiscal_year' => 2024, 'total_value' => 1000, 'total' => 1000, 'record_id' => $recordId,
            'statute_id' => $this->statuteId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}

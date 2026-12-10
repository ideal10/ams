<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\CheckRegistry;
use App\Admin\Services\PropertyHealth\DismissalStore;
use App\Admin\Services\PropertyHealth\RepairCatalog;
use App\Admin\Services\PropertyHealth\RepairRunner;
use App\Admin\Services\PropertyHealth\RevertRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TenantTestCase;

/**
 * Each repair is run the way a reviewer would: preview, then apply with the
 * token, then check the data and that the finding is gone.
 */
class RepairsTest extends TenantTestCase
{
    private AdminUser $admin;

    private int $typeId;

    private int $codeCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = (new AdminUser)->forceFill(['id' => 7, 'name' => 'Dev Admin']);
        $this->typeId = DB::table('property_types')->insertGetId(['name' => 'Urbano', 'code' => '01', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_set_main_owner_defaults_to_the_lowest_order_and_accepts_a_choice(): void
    {
        $property = $this->property();
        $first = $this->owner($property, 2024, ['order' => 1, 'is_main' => true]);
        $second = $this->owner($property, 2024, ['order' => 2, 'is_main' => true]);

        $this->apply('owners.set-main', ['subject_id' => "{$property}:2024"]);

        $this->assertSame([1, 0], [$this->column('property_owners', $first, 'is_main'), $this->column('property_owners', $second, 'is_main')]);
        $this->assertSame([], $this->foundBy('owners.multiple-main'));

        $this->apply('owners.set-main', ['subject_id' => "{$property}:2024", 'main_owner_id' => $second]);

        $this->assertSame([0, 1], [$this->column('property_owners', $first, 'is_main'), $this->column('property_owners', $second, 'is_main')]);
    }

    public function test_set_main_owner_rejects_an_owner_of_another_year(): void
    {
        $property = $this->property();
        $this->owner($property, 2024, ['order' => 1]);
        $other = $this->owner($property, 2023, ['order' => 1]);

        $this->expectException(ValidationException::class);

        $this->preview('owners.set-main', ['subject_id' => "{$property}:2024", 'main_owner_id' => $other]);
    }

    public function test_renumber_and_recount(): void
    {
        $property = $this->property();
        $a = $this->owner($property, 2024, ['order' => 1, 'created_at' => '2024-01-01 00:00:00']);
        $b = $this->owner($property, 2024, ['order' => 1, 'created_at' => '2024-01-02 00:00:00']);
        $c = $this->owner($property, 2024, ['order' => 5, 'total' => 9]);

        $this->apply('owners.renumber-order', ['subject_id' => "{$property}:2024:1"]);

        $this->assertSame([1, 2, 3], [$this->column('property_owners', $a, 'order'), $this->column('property_owners', $b, 'order'), $this->column('property_owners', $c, 'order')]);
        $this->assertSame([], $this->foundBy('owners.duplicate-order'));

        $this->apply('owners.recount-total', ['subject_id' => "{$property}:2024"]);

        $this->assertSame([3, 3, 3], array_map(fn (string $id) => $this->column('property_owners', $id, 'total'), [$a, $b, $c]));
        $this->assertSame([], $this->foundBy('owners.total-mismatch'));
    }

    public function test_set_owner_type_only_accepts_known_types_and_suggests_the_obvious_one(): void
    {
        $property = $this->property();
        $owner = $this->owner($property, 2024, ['identification_type' => 'CC']);
        $proposal = (new RepairCatalog)->actions()['owners.set-type']->proposal('property_owners', $owner);

        $this->assertSame('cc', $proposal['fields'][0]['suggestion']);

        try {
            $this->preview('owners.set-type', ['subject_id' => $owner, 'type' => 'CC']);
            $this->fail('An unknown type was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('type', $e->errors());
        }

        $this->apply('owners.set-type', ['subject_id' => $owner, 'type' => 'cc']);

        $this->assertSame('cc', $this->column('property_owners', $owner, 'identification_type'));
        $this->assertSame([], $this->foundBy('owners.invalid-type'));
    }

    public function test_edit_owner_fields_changes_only_what_is_given(): void
    {
        $property = $this->property();
        $owner = $this->owner($property, 2024, ['name' => 'Ana Perez', 'identification_number' => '0']);

        $this->apply('owners.edit-fields', ['subject_id' => $owner, 'name' => 'Ana Perez', 'identification_number' => '52123456']);

        $this->assertSame(['Ana Perez', '52123456'], [$this->column('property_owners', $owner, 'name'), $this->column('property_owners', $owner, 'identification_number')]);
        $this->assertSame([], $this->foundBy('owners.placeholder-document'));

        $this->expectException(ValidationException::class);
        $this->preview('owners.edit-fields', ['subject_id' => $owner]);
    }

    public function test_set_property_type_suggests_by_cadastral_prefix(): void
    {
        $property = $this->property(['cadastral_code' => '01'.str_repeat('1', 23)]);
        $record = $this->record($property, 2024, ['property_type_id' => null]);

        $proposal = (new RepairCatalog)->actions()['records.set-property-type']->proposal('property_records', $record);
        $this->assertSame((string) $this->typeId, $proposal['fields'][0]['suggestion']);

        $this->apply('records.set-property-type', ['subject_id' => $record, 'property_type_id' => $this->typeId]);

        $this->assertSame($this->typeId, $this->column('property_records', $record, 'property_type_id'));
        $this->assertSame([], $this->foundBy('records.bad-property-type'));
    }

    public function test_property_type_must_exist(): void
    {
        $record = $this->record($this->property(), 2024);

        $this->expectException(ValidationException::class);

        $this->preview('records.set-property-type', ['subject_id' => $record, 'property_type_id' => 9999]);
    }

    public function test_clean_registration_number_and_restore_property(): void
    {
        $padded = $this->property(['registration_number' => '50C-1 ']);
        $blank = $this->property(['registration_number' => '']);
        $deleted = $this->property(['deleted_at' => now()]);

        $this->apply('properties.clean-registration', ['subject_id' => $padded]);
        $this->apply('properties.clean-registration', ['subject_id' => $blank]);
        $this->apply('properties.restore', ['subject_id' => $deleted]);

        $this->assertSame('50C-1', $this->column('properties', $padded, 'registration_number'));
        $this->assertNull($this->column('properties', $blank, 'registration_number'));
        $this->assertNull($this->column('properties', $deleted, 'deleted_at'));
        $this->assertSame([], $this->foundBy('properties.registration-format'));
        $this->assertSame([], $this->foundBy('properties.soft-deleted'));
    }

    public function test_restoring_a_live_property_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        $this->preview('properties.restore', ['subject_id' => $this->property()]);
    }

    public function test_text_corrections(): void
    {
        $property = $this->property();
        $mojibake = $this->owner($property, 2024, ['name' => 'MuÃ±oz', 'order' => 1]);
        $padded = $this->owner($property, 2024, ['name' => "  Ana\u{00A0} Maria ", 'order' => 2]);
        $typed = $this->owner($property, 2024, ['name' => 'Wrong', 'order' => 3]);

        $this->apply('text.decode-mojibake', ['subject_type' => 'property_owners', 'subject_id' => "{$mojibake}:name"]);
        $this->apply('text.clean', ['subject_type' => 'property_owners', 'subject_id' => "{$padded}:name"]);
        $this->apply('text.set-value', ['subject_type' => 'property_owners', 'subject_id' => "{$typed}:name", 'value' => ' Luis Gómez ']);

        $this->assertSame('Muñoz', $this->column('property_owners', $mojibake, 'name'));
        $this->assertSame('Ana Maria', $this->column('property_owners', $padded, 'name'));
        $this->assertSame('Luis Gómez', $this->column('property_owners', $typed, 'name'));
        $this->assertSame(0, (new CheckRegistry)->find('text.mojibake')->count());
        $this->assertSame(0, (new CheckRegistry)->find('text.whitespace')->count());
    }

    public function test_text_correction_converts_windows_1252_bytes_and_is_limited_to_scanned_columns(): void
    {
        $this->assertSame('Muñoz', mb_convert_encoding("Mu\xF1oz", 'UTF-8', 'Windows-1252'));

        $property = $this->property();
        $owner = $this->owner($property, 2024);

        $this->expectException(ValidationException::class);

        $this->preview('text.set-value', ['subject_type' => 'property_owners', 'subject_id' => "{$owner}:order", 'value' => '5']);
    }

    public function test_cleaning_a_cadastral_code_that_would_collide_is_refused(): void
    {
        $this->property(['cadastral_code' => '0101']);
        $variant = $this->property(['cadastral_code' => ' 0101']);

        try {
            $this->preview('text.clean', ['subject_type' => 'properties', 'subject_id' => "{$variant}:cadastral_code"]);
            $this->fail('A colliding cadastral code was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Merge', $e->errors()['mode'][0]);
        }
    }

    public function test_a_repair_can_be_reverted(): void
    {
        $property = $this->property();
        $owner = $this->owner($property, 2024, ['identification_type' => 'CC']);

        $run = $this->apply('owners.set-type', ['subject_id' => $owner, 'type' => 'cc']);
        (new RevertRunner)->revert($run, $this->admin, 'Reverting the type correction');

        $this->assertSame('CC', $this->column('property_owners', $owner, 'identification_type'));
    }

    public function test_every_offered_repair_exists_and_belongs_to_a_known_check(): void
    {
        $catalog = new RepairCatalog;
        $checks = (new CheckRegistry)->all();

        foreach ($catalog->offers() as $checkKey => $repairKeys) {
            $this->assertArrayHasKey($checkKey, $checks);

            foreach ($repairKeys as $repairKey) {
                $this->assertArrayHasKey($repairKey, $catalog->actions(), "{$checkKey} offers {$repairKey}");
            }
        }
    }

    public function test_dismissing_hides_a_finding_and_restoring_brings_it_back(): void
    {
        $property = $this->property(['deleted_at' => now()]);
        $check = (new CheckRegistry)->find('properties.soft-deleted');
        $store = new DismissalStore;
        $evidence = $check->find($property)['evidence'];

        $store->dismiss($check->key(), 'properties', $property, 'Deleted on purpose in 2019', $this->admin, $evidence);

        $this->assertSame(0, $check->count());
        $this->assertSame(1, $check->count(dismissed: true));
        $this->assertSame($property, $check->findings(1, 25, dismissed: true)->items()[0]['subject_id']);
        $this->assertNotNull($check->find($property));

        $annotated = $store->annotate($check->key(), $check->findings(1, 25, dismissed: true))->items()[0]['dismissal'];
        $this->assertSame('Deleted on purpose in 2019', $annotated['reason']);
        $this->assertFalse($annotated['changed_since']);

        DB::table('properties')->where('id', $property)->update(['cadastral_code' => 'CHANGED']);
        $changed = $store->annotate($check->key(), $check->findings(1, 25, dismissed: true))->items()[0]['dismissal'];
        $this->assertTrue($changed['changed_since']);

        $store->restore($check->key(), $property);

        $this->assertSame(1, $check->count());
        $this->assertSame(0, $check->count(dismissed: true));
    }

    public function test_dismissing_needs_a_reason(): void
    {
        $this->expectException(ValidationException::class);

        (new DismissalStore)->dismiss('properties.soft-deleted', 'properties', 'x', 'no', $this->admin, []);
    }

    public function test_dismissing_a_text_finding_hides_only_that_column(): void
    {
        $property = $this->property();
        $owner = $this->owner($property, 2024, ['name' => ' Ana']);
        $check = (new CheckRegistry)->find('text.whitespace');

        (new DismissalStore)->dismiss($check->key(), 'property_owners', "{$owner}:name", 'Leading space is intended here', $this->admin, []);

        $this->assertSame(0, $check->count());
        $this->assertSame(1, $check->count(dismissed: true));
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function preview(string $repair, array $params): string
    {
        $action = (new RepairCatalog)->actions()[$repair];

        return (new RepairRunner)->preview($action, $params)->token();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function apply(string $repair, array $params): PropertyRepairRun
    {
        $action = (new RepairCatalog)->actions()[$repair];

        return (new RepairRunner)->apply($action, $params, $this->admin, 'Correcting the data after review', $this->preview($repair, $params));
    }

    /**
     * @return list<string>
     */
    private function foundBy(string $checkKey): array
    {
        return array_column((new CheckRegistry)->find($checkKey)->findings(1, 100)->items(), 'subject_id');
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
            'id' => $id,
            'cadastral_code' => str_pad((string) ++$this->codeCounter, 25, '0', STR_PAD_LEFT),
            'registration_number' => null,
            'created_at' => now(),
            'updated_at' => now(),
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
}

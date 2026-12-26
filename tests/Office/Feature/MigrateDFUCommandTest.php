<?php

namespace Tests\Office\Feature;

use App\Console\Commands\MigrateDFU;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use Illuminate\Console\OutputStyle;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TenantTestCase;

/**
 * Integration test for the migrate:dfu Artisan command.
 *
 * Source DB: SQLite in-memory (pre-cached under the 'dfu_source' connection key before
 * the command runs — Laravel's DatabaseManager returns the cached connection object
 * rather than rebuilding it when config() is called, so the command's own
 * configureSourceConnection() writes to the config array while our SQLite mock keeps
 * serving all source queries).
 *
 * Target DB: real tenant PostgreSQL database initialised by TenantTestCase with the
 * v0.2 schema, giving a true end-to-end dual-DB migration test without any external
 * MySQL dependency.
 */
class MigrateDFUCommandTest extends TenantTestCase
{
    // ── Setup / teardown ────────────────────────────────────────────────────

    protected function setUp(): void
    {
        parent::setUp();

        // Pre-configure and force-cache the SQLite in-memory source connection so
        // the command's configureSourceConnection() reuses it instead of connecting
        // to a real MySQL host.
        config(['database.connections.dfu_source' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::connection('dfu_source')->getPdo();

        $this->createSourceSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('dfu_source');
        parent::tearDown();
    }

    // ── Command option helper ────────────────────────────────────────────────

    private function commandOptions(array $overrides = []): array
    {
        return array_merge([
            '--source-db' => ':memory:',
            '--source-driver' => 'sqlite',
        ], $overrides);
    }

    private function src(): Connection
    {
        return DB::connection('dfu_source');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // HAPPY PATH — FULL MIGRATION
    // ═══════════════════════════════════════════════════════════════════════

    public function test_full_migration_populates_all_target_tables(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        // Reference data
        $this->assertSame(1, DB::table('property_types')->count());
        $this->assertSame('Urbano', DB::table('property_types')->first()->name);
        $this->assertSame('URB', DB::table('property_types')->first()->code);

        $this->assertSame(1, DB::table('property_tax_economic_destinations')->count());
        $this->assertSame(1, DB::table('fiscal_units')->count());
        $this->assertSame(1, DB::table('fiscal_unit_values')->count());
        $this->assertSame(1, DB::table('fiscal_unit_ranges')->count());
        $this->assertSame(1, DB::table('interest_rates')->count());

        $interestRate = DB::table('interest_rates')->first();
        $this->assertSame(2026, (int) $interestRate->applies_in_year);
        $this->assertSame(1, (int) $interestRate->applies_in_month);
        $this->assertSame('36.60', $interestRate->late_rate);

        // descuentos seed has es_nacional=1, which is an interest discount
        // (Descuento::getDescuentoIntereses, 'hasta' = year), not an incentive
        // discount — so it contributes 0 incentive discounts here.
        $this->assertSame(0, DB::table('property_tax_incentive_discounts')->count());

        // Statutes and rate settings
        $this->assertSame(1, DB::table('property_tax_statutes')->count());
        $statute = DB::table('property_tax_statutes')->first();
        $this->assertSame('Estatuto 2026', $statute->name);
        $this->assertSame(2026, (int) $statute->applies_from_year);
        $this->assertSame('5000.00', $statute->administrative_charge);

        // 3 from estatuto (bomberil, ambiental, alumbrado) + 1 from estratificacion
        $this->assertSame(4, DB::table('property_tax_concepts')->count());

        // *_tarifa = 0 (false) in v0.1 means the rate is a percentage (divisor 100),
        // not a per-mille rate (divisor 1000) — see Liquidacion::calculate_tarifa.
        $this->assertSame(100, (int) DB::table('property_tax_concept_rates')
            ->join('property_tax_concepts', 'property_tax_concepts.id', '=', 'property_tax_concept_rates.concept_id')
            ->where('property_tax_concepts.type', 'fire_department')->value('divisor'));
        $this->assertSame(100, (int) DB::table('property_tax_concept_rates')
            ->join('property_tax_concepts', 'property_tax_concepts.id', '=', 'property_tax_concept_rates.concept_id')
            ->where('property_tax_concepts.type', 'environmental')->value('divisor'));
        $this->assertSame(100, (int) DB::table('property_tax_concept_rates')
            ->join('property_tax_concepts', 'property_tax_concepts.id', '=', 'property_tax_concept_rates.concept_id')
            ->where('property_tax_concepts.type', 'street_lighting')->value('divisor'));

        // law44_of_1990 + law1995_of_2019 + norma_bomberil cap + norma_ambiental cap
        $this->assertSame(4, DB::table('property_tax_concept_caps')->count());

        // law44 → property (1) + law1995 → property (1) + norma_bomberil → fire_dept (1) + norma_ambiental → environmental (1)
        $this->assertSame(4, DB::table('property_tax_concept_applied_caps')->count());

        // 3 filter modifiers (stratum, prop_type, eco_dest from estratificacion)
        $this->assertSame(3, DB::table('property_tax_concept_rate_applied_filters')->count());

        // 1 filter per estratificacion dimension
        $this->assertSame(3, DB::table('property_tax_concept_rate_filters')->count());

        // Only the shared es_nacional=1 descuentos row — desc_intereses_bomberil/_ambiental
        // are boolean gates on the concept's has_interest_discount flag, not their own
        // percentage, so they must not create a separate property_tax_interest_discounts row.
        $this->assertSame(1, DB::table('property_tax_interest_discounts')->count());

        // Users
        $this->assertSame(1, DB::table('office_users')->count());
        $this->assertSame('admin', DB::table('office_users')->first()->username);
        $this->assertNull(DB::table('office_users')->first()->password, 'v0.1 password hashes must not be carried over');
        $this->assertTrue(
            OfficeUser::where('username', 'admin')->firstOrFail()->hasRole('super_admin'),
            'v0.1 staff could do everything, so imported users become super admins',
        );

        // Properties
        $this->assertSame(1, DB::table('properties')->count());
        $this->assertSame(1, DB::table('property_records')->count());
        $record = DB::table('property_records')->first();
        $this->assertSame('R', $record->economic_destination_code);
        $this->assertSame(1, (int) $record->economic_destination_id);
        $this->assertSame(1, DB::table('property_owners')->count());

        // Documents
        $this->assertSame(1, DB::table('property_tax_invoices')->count());
        $this->assertSame(1, DB::table('property_tax_account_statements')->count());
        $this->assertSame(1, DB::table('property_tax_clearance_certificates')->count());
        $this->assertSame(1, DB::table('property_tax_forgiveness')->count());

        $propertyId = DB::table('properties')->value('id');

        $certificate = DB::table('property_tax_clearance_certificates')->first();
        $this->assertSame($propertyId, $certificate->property_id);
        $this->assertSame(1, $certificate->consecutive);
        $this->assertSame('Venta del predio', $certificate->purpose);
        $this->assertNotNull($certificate->valid_until);

        $forgiveness = DB::table('property_tax_forgiveness')->first();
        $this->assertSame($propertyId, $forgiveness->property_id);
        $this->assertSame(1, $forgiveness->consecutive);
        $this->assertSame('Resolución 001 de 2026', $forgiveness->resolution_number);
        $this->assertSame([2024, 2026], json_decode($forgiveness->years, true));
        $this->assertEqualsWithDelta(500000, $forgiveness->amount, 0.01);
        $this->assertNull($forgiveness->document_path);

        // Payroll
        $this->assertSame(1, DB::table('payroll_sheets')->count());
        $this->assertSame(1, DB::table('payroll_sheet_entries')->count());

        $payrollSheet = DB::table('payroll_sheets')->first();
        $this->assertSame('2026', (string) $payrollSheet->fiscal_year);
        $this->assertSame(1, $payrollSheet->month);
        $this->assertSame('SOI', $payrollSheet->operator);
        $adminUserId = DB::table('office_users')->where('username', 'admin')->value('id');
        $this->assertSame($adminUserId, $payrollSheet->office_user_id);

        $payrollSheetEntry = DB::table('payroll_sheet_entries')->first();
        $this->assertSame($payrollSheet->id, $payrollSheetEntry->payroll_sheet_id);
        $this->assertSame('12345678', $payrollSheetEntry->identification_number);
        $this->assertSame('cc', $payrollSheetEntry->identification_type);
        $this->assertSame(30, $payrollSheetEntry->days);

        // Assessments: 1 per document (invoice + persuasive notice + account statement) × 1 fiscal year each
        $this->assertSame(3, DB::table('property_tax_assessments')->count());

        // Each assessment is linked via the pivot
        $stmtId = DB::table('property_tax_account_statements')->value('id');
        $stmtAssessmentId = DB::table('property_tax_assessments_documents')
            ->where('document_type', 'account_statement')
            ->where('document_id', $stmtId)
            ->value('assessment_id');
        $this->assertNotNull($stmtAssessmentId, 'Account statement has no linked assessment');

        $stmtAssessment = DB::table('property_tax_assessments')->where('id', $stmtAssessmentId)->first();
        $this->assertSame(2026, (int) $stmtAssessment->fiscal_year);
        $this->assertSame('500000.00', $stmtAssessment->total_value);

        // Import results
        $this->assertSame(1, DB::table('property_data_import_results')->count());
        $this->assertSame(1, DB::table('property_data_import_result_details')->count());
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DATA INTEGRITY
    // ═══════════════════════════════════════════════════════════════════════

    public function test_property_record_preserves_igac_economic_destination_code(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $record = DB::table('property_records')->first();
        $this->assertSame('R', $record->economic_destination_code);
        $this->assertSame(1, (int) $record->economic_destination_id);
    }

    public function test_blank_destination_code_does_not_map_to_a_destination(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('codigo_destino_economicos')->insert([
            ['id' => 2, 'codigo' => '', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'codigo' => '0', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->src()->table('predio_informacions')->update(['codigo_destino_economico_id' => 2]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $record = DB::table('property_records')->first();
        $this->assertSame('', $record->economic_destination_code);
        $this->assertNull($record->economic_destination_id, 'a blank code is no destination (v0.1 skipped it)');
    }

    public function test_numeric_destination_code_zero_only_matches_zero(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('codigo_destino_economicos')->insert(['id' => 3, 'codigo' => '0', 'destino_economico_id' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('destino_economicos')->insert(['id' => 2, 'nombre' => 'Otros', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        // The seeded record is destination 'R' (id 1); the '0' mapping must not leak onto it.
        $this->assertSame(1, (int) DB::table('property_records')->value('economic_destination_id'));
    }

    public function test_street_lighting_with_both_rural_and_urban_off_matches_no_property(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estatutos')->update(['alumbrado' => 1, 'alumbrado_tasa' => 1, 'alumbrado_tarifa' => 1, 'alumbrado_rural' => 0, 'alumbrado_urbano' => 0]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $rateId = DB::table('property_tax_concept_rates')
            ->join('property_tax_concepts', 'property_tax_concepts.id', '=', 'property_tax_concept_rates.concept_id')
            ->where('property_tax_concepts.type', 'street_lighting')
            ->value('property_tax_concept_rates.id');
        $filter = DB::table('property_tax_concept_rate_applied_filters as applied')
            ->join('property_tax_concept_rate_filters as filter', 'filter.id', '=', 'applied.concept_rate_filter_id')
            ->where('applied.concept_rate_id', $rateId)
            ->first();

        $this->assertNotNull($filter, 'a statute charging alumbrado to neither rural nor urban must not charge everybody');
        $this->assertSame('property_type_matches', $filter->type);
        $this->assertSame([], json_decode($filter->values, true));
    }

    public function test_record_property_type_follows_the_cadastral_code_prefix_like_v01(): void
    {
        $this->seedFullSourceData();
        // Types are named by the first two digits of the cadastral code; the seeded property is '01-...'.
        $this->src()->table('predio_tipos')->where('id', 1)->update(['codigo' => '00']);
        $this->src()->table('predio_tipos')->insert(['id' => 2, 'nombre' => 'Urbano', 'codigo' => '01', 'created_at' => now(), 'updated_at' => now()]);
        // The informacion row says rural although the code is urban.
        $this->src()->table('predio_informacions')->update(['predio_tipo_id' => 1]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $this->assertSame(2, (int) DB::table('property_records')->value('property_type_id'));
        $this->assertSame(1, DB::table('dfu_migration_log')->where('message', 'like', '%opposite to their cadastral code prefix%')->count());
    }

    public function test_a_disagreement_inside_the_urban_classes_keeps_the_recorded_type(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_tipos')->where('id', 1)->update(['codigo' => '01']);
        $this->src()->table('predio_tipos')->insert(['id' => 2, 'nombre' => 'Urbano 2', 'codigo' => '02', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('predio_informacions')->update(['predio_tipo_id' => 2]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(2, (int) DB::table('property_records')->value('property_type_id'), 'prefix 01 vs Urbano 2 is not a rural/urban crossing');
    }

    public function test_record_keeps_the_recorded_property_type_when_no_type_matches_the_prefix(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(1, (int) DB::table('property_records')->value('property_type_id'));
    }

    public function test_property_record_maps_stratum_from_source_lookup(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $record = DB::table('property_records')->first();
        $this->assertSame(3, (int) $record->stratum);
    }

    public function test_property_record_maps_registration_number_from_predio_informacion(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $property = DB::table('properties')->first();
        $this->assertSame('001-001', $property->registration_number);
    }

    public function test_property_owner_is_main_flag_derived_from_predio_main_propietario(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $owner = DB::table('property_owners')->first();
        $this->assertTrue((bool) $owner->is_main);
        $this->assertSame('cc', $owner->identification_type);
        $this->assertSame('12345678', $owner->identification_number);
    }

    public function test_invoice_maps_consecutive_and_barcode_from_source(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $invoice = DB::table('property_tax_invoices')->first();
        $this->assertSame(1, (int) $invoice->consecutive);
        $this->assertSame('TEST-BAR-001', $invoice->barcode_string);
        $this->assertSame(500000.0, (float) $invoice->amount);
    }

    public function test_rate_caps_linked_to_rates_via_rate_modifiers(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $capModifiers = DB::table('property_tax_concept_applied_caps')->get();

        // law44 → property (1) + law1995 → property (1) + norma_bomberil → fire_dept (1) + norma_ambiental → environmental (1)
        $this->assertCount(4, $capModifiers);

        // Each modifier points to a real concept_cap row of the correct types
        $capTypes = DB::table('property_tax_concept_caps')
            ->whereIn('id', $capModifiers->pluck('concept_cap_id')->unique())
            ->pluck('type')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['law1995_of_2019', 'law44_of_1990', 'prev_amount_percentage_increase', 'prev_amount_percentage_increase'], $capTypes);

        // Each modifier also points to a real concept row
        foreach ($capModifiers as $modifier) {
            $this->assertNotNull(
                DB::table('property_tax_concepts')->find($modifier->concept_id),
                "concept id={$modifier->concept_id} referenced by applied_cap is missing"
            );
        }
    }

    public function test_estratificacion_filter_linked_to_rate_via_rate_modifiers(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $filterModifiers = DB::table('property_tax_concept_rate_applied_filters')->get();

        $this->assertCount(3, $filterModifiers);

        $filterTypes = DB::table('property_tax_concept_rate_filters')
            ->whereIn('id', $filterModifiers->pluck('concept_rate_filter_id'))
            ->pluck('type')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            ['economic_destination_matches', 'property_type_matches', 'stratum_matches'],
            $filterTypes
        );
    }

    public function test_multiple_estratificacion_buckets_share_one_property_concept_per_statute(): void
    {
        // Two estratificacion rows under the same statute with different rates (different
        // strata) must collapse into a single 'property' Concept for that statute, each
        // becoming its own ConceptRate — not two separate Concepts.
        $this->seedFullSourceData();

        $this->src()->table('predio_estratos')->insert(['id' => 2, 'estrato' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('estratificacions')->insert([
            'id' => 2, 'vigencia' => 2026,
            'predio_tipo_id' => 1, 'destino_economico_id' => 1,
            'tarifa_type' => 'App\\Models\\Tesoreria\\PredioEstrato',
            'tarifa_id' => 2, 'tasa' => 8.0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $propertyConcepts = DB::table('property_tax_concepts')->where('type', 'property')->get();
        $this->assertCount(1, $propertyConcepts, 'both estratificacion rates must share one property concept per statute');

        $conceptRates = DB::table('property_tax_concept_rates')
            ->where('concept_id', $propertyConcepts->first()->id)
            ->orderBy('value')
            ->get();

        $this->assertCount(2, $conceptRates);
        $this->assertSame('5.50', $conceptRates[0]->value);
        $this->assertSame('8.00', $conceptRates[1]->value);

        // norma_predial_tasa (100, from seedReferenceData) must still reach the law caps,
        // attached exactly once to the single shared property concept — not once per bucket.
        $lawCaps = DB::table('property_tax_concept_caps')
            ->whereIn('type', ['law44_of_1990', 'law1995_of_2019'])
            ->get();
        $this->assertCount(2, $lawCaps);
        foreach ($lawCaps as $cap) {
            $this->assertEquals([100.0, ['R', 'S']], json_decode($cap->values, true));
        }

        $appliedCaps = DB::table('property_tax_concept_applied_caps')
            ->whereIn('concept_cap_id', $lawCaps->pluck('id'))
            ->get();
        $this->assertCount(2, $appliedCaps);
        $this->assertTrue($appliedCaps->every(fn ($applied) => $applied->concept_id === $propertyConcepts->first()->id));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DRY RUN
    // ═══════════════════════════════════════════════════════════════════════

    public function test_dry_run_writes_nothing_to_target_tables(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions(['--dry-run' => true]));

        $this->assertSame(0, DB::table('property_types')->count());
        $this->assertSame(0, DB::table('properties')->count());
        $this->assertSame(0, DB::table('property_tax_statutes')->count());
        $this->assertSame(0, DB::table('property_tax_concepts')->count());
        $this->assertSame(0, DB::table('property_tax_invoices')->count());
        $this->assertSame(0, DB::table('property_records')->count());
        $this->assertFalse(Schema::hasTable('dfu_migration_log'));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // IDEMPOTENCY
    // ═══════════════════════════════════════════════════════════════════════

    public function test_migration_is_idempotent_for_update_or_insert_tables(): void
    {
        $this->seedFullSourceData();
        $options = $this->commandOptions();

        $this->artisan('migrate:dfu', $options)->assertExitCode(0);
        $this->artisan('migrate:dfu', $options)->assertExitCode(0);

        // Tables using updateOrInsert / updateOrInsert-by-key must not duplicate
        $this->assertSame(1, DB::table('property_types')->count());
        $this->assertSame(1, DB::table('property_tax_economic_destinations')->count());
        $this->assertSame(1, DB::table('fiscal_units')->count());
        $this->assertSame(1, DB::table('fiscal_unit_values')->count());
        $this->assertSame(1, DB::table('fiscal_unit_ranges')->count());
        $this->assertSame(1, DB::table('interest_rates')->count());
        $this->assertSame(0, DB::table('property_tax_incentive_discounts')->count());
        $this->assertSame(1, DB::table('property_tax_statutes')->count());
        $this->assertSame(1, DB::table('properties')->count());
        $this->assertSame(1, DB::table('property_tax_invoices')->count());
        $this->assertSame(1, DB::table('property_data_import_results')->count());
    }

    /**
     * @return array<string, array{count: int, ids: string}>
     */
    private function tenantTableFingerprints(): array
    {
        $ignored = ['dfu_migration_log', 'migrations'];
        // Nothing references these rows, so a re-run may replace them; their count must still hold.
        $replaceable = ['property_owners', 'property_tax_assessment_details'];
        $fingerprints = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, $ignored, true) || ! Schema::hasColumn($table, 'id')) {
                continue;
            }

            $ids = DB::table($table)->orderBy('id')->pluck('id');
            $fingerprints[$table] = [
                'count' => $ids->count(),
                'ids' => in_array($table, $replaceable, true) ? null : md5($ids->implode(',')),
            ];
        }

        // The database does not always list the tables in the same order.
        ksort($fingerprints);

        return $fingerprints;
    }

    public function test_a_second_run_changes_no_row_count_and_no_id_in_any_table(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);
        $first = $this->tenantTableFingerprints();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);
        $second = $this->tenantTableFingerprints();

        $this->assertGreaterThan(10, count(array_filter($first, fn (array $f) => $f['count'] > 0)), 'The seed must populate many tables for this test to mean anything.');
        $this->assertSame($first, $second);
    }

    public function test_remigrate_drops_and_recreates_tenant_database_before_rerunning(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);
        $this->assertSame(1, DB::table('properties')->count());

        // Simulate drift that a re-migrate should wipe away.
        DB::table('dfu_migration_log')->insert([
            'section' => 'stray',
            'entity' => 'stray',
            'status' => 'ok',
            'created_at' => now(),
        ]);
        $this->assertSame(1, DB::table('dfu_migration_log')->where('section', 'stray')->count());

        // TenantTestCase already holds an open tenant connection; release it so
        // the command's DROP DATABASE isn't blocked by our own process.
        tenancy()->end();

        $this->artisan('migrate:dfu', $this->commandOptions([
            '--tenant' => $this->tenantId,
            '--remigrate' => true,
            '--force' => true,
        ]))->assertExitCode(0);

        $this->assertSame(1, DB::table('properties')->count());
        $this->assertSame(0, DB::table('dfu_migration_log')->where('section', 'stray')->count());
    }

    public function test_remigrate_drops_nothing_unless_the_operator_confirms(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);
        $this->assertSame(1, DB::table('properties')->count());

        $this->artisan('migrate:dfu', $this->commandOptions([
            '--tenant' => $this->tenantId,
            '--remigrate' => true,
        ]))
            ->expectsConfirmation('Continue?', 'no')
            ->expectsOutputToContain('nothing was dropped')
            ->assertExitCode(1);

        tenancy()->initialize($this->tenant);
        $this->assertSame(1, DB::table('properties')->count());
    }

    public function test_remigrate_keeps_the_tenant_database_when_the_source_is_not_a_v01_database(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);
        $this->assertSame(1, DB::table('properties')->count());

        Schema::connection('dfu_source')->drop('predios');
        tenancy()->end();

        $this->artisan('migrate:dfu', $this->commandOptions([
            '--tenant' => $this->tenantId,
            '--remigrate' => true,
            '--force' => true,
        ]))
            ->expectsOutputToContain("no 'predios' table")
            ->assertExitCode(1);

        tenancy()->initialize($this->tenant);
        $this->assertSame(1, DB::table('properties')->count());
    }

    public function test_central_run_keeps_going_when_one_tenant_throws_outside_a_section(): void
    {
        $directory = sys_get_temp_dir().'/dfu-central-'.Str::random(8);
        mkdir($directory);

        $central = new \PDO('sqlite:'.$directory.'/central.sqlite');
        $central->exec('create table tenants (id text, data text, created_at text)');
        $central->exec('create table domains (tenant_id text, domain text)');

        $v1Ids = [];
        foreach (['first', 'second', 'third'] as $label) {
            $v1Id = (string) Str::uuid();
            $v1Ids[$label] = $v1Id;
            $source = $directory."/{$label}.sqlite";
            new \PDO('sqlite:'.$source);

            $data = json_encode(['nombre' => "Municipio {$label}", 'departamento' => 'Antioquia', 'tenancy_db_name' => $source]);
            $central->prepare('insert into tenants values (?, ?, ?)')->execute([$v1Id, $data, null]);
            // The second tenant claims a domain that already belongs to the first one,
            // which makes its domain creation throw outside any migration section.
            $central->prepare('insert into domains values (?, ?)')->execute([
                $v1Id,
                $label === 'third' ? 'third.dfu-central.test' : 'shared.dfu-central.test',
            ]);
        }

        tenancy()->end();
        $created = [];

        try {
            $this->artisan('migrate:dfu', [
                '--central-db' => $directory.'/central.sqlite',
                '--source-driver' => 'sqlite',
                '--json' => $directory.'/results.json',
            ])
                ->expectsOutputToContain('Tenant aborted:')
                ->expectsOutputToContain('CENTRAL MIGRATION COMPLETE — 3 tenant(s)')
                ->assertExitCode(1);

            $report = json_decode(file_get_contents($directory.'/results.json'), true);
            $this->assertFalse($report['dry_run']);
            $this->assertNotEmpty($report['run_id']);
            $results = collect($report['tenants']);
            $this->assertCount(3, $results);
            $this->assertSame('FAILED', $results->firstWhere('v1', $v1Ids['second'])['status']);
            $this->assertNotNull($results->firstWhere('v1', $v1Ids['second'])['detail']);

            $created = Tenant::query()->whereIn('data->v0_1_id', array_values($v1Ids))->get();
            $this->assertNotNull($created->firstWhere('v0_1_id', $v1Ids['third']));
            $this->assertTrue(
                $created->firstWhere('v0_1_id', $v1Ids['third'])->domains()->where('domain', 'third.dfu-central.test')->exists()
            );
            $entity = $created->firstWhere('v0_1_id', $v1Ids['third'])->entityRecord;
            $this->assertSame('third', $entity?->slug);
            $this->assertTrue($entity->is_office_enabled && $entity->is_counter_enabled);
            $settings = $created->firstWhere('v0_1_id', $v1Ids['third'])->run(fn () => EntitySetting::sole());
            $this->assertSame('Antioquia', $settings->department);
        } finally {
            tenancy()->end();
            foreach (Tenant::query()->whereIn('data->v0_1_id', array_values($v1Ids))->get() as $tenant) {
                $tenant->delete();
            }
            array_map('unlink', glob($directory.'/*'));
            rmdir($directory);
        }
    }

    public function test_single_tenant_mode_without_a_tenant_never_writes_to_the_central_database(): void
    {
        tenancy()->end();

        $this->artisan('migrate:dfu', $this->commandOptions())
            ->expectsOutputToContain('needs --tenant')
            ->assertExitCode(1);

        $this->assertFalse(Schema::hasTable('dfu_migration_log'), 'the central database must not get a migration log');
    }

    public function test_an_unknown_v01_tenant_is_a_failure_not_an_empty_success(): void
    {
        $directory = sys_get_temp_dir().'/dfu-only-'.Str::random(8);
        mkdir($directory);
        $central = new \PDO('sqlite:'.$directory.'/central.sqlite');
        $central->exec('create table tenants (id text, data text, created_at text)');
        $central->exec('create table domains (tenant_id text, domain text)');
        tenancy()->end();

        try {
            $this->artisan('migrate:dfu', [
                '--central-db' => $directory.'/central.sqlite',
                '--source-driver' => 'sqlite',
                '--only-v1-tenant' => 'does-not-exist',
            ])->expectsOutputToContain('No v0.1 tenant')->assertExitCode(1);
        } finally {
            array_map('unlink', glob($directory.'/*'));
            rmdir($directory);
        }
    }

    public function test_every_version_of_a_fiscal_year_is_kept_even_when_they_span_import_chunks(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_avaluos')->insert([
            ['id' => 2, 'predio_id' => 1, 'vigencia' => 2026, 'valor_avaluo' => 110_000_000, 'pagado' => 0, 'cancelado' => 0, 'created_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'],
            ['id' => 3, 'predio_id' => 1, 'vigencia' => 2026, 'valor_avaluo' => 120_000_000, 'pagado' => 0, 'cancelado' => 0, 'created_at' => '2026-07-01 10:00:00', 'updated_at' => '2026-07-01 10:00:00'],
        ]);

        // One row per chunk: the versions of the year can never share a chunk.
        $this->artisan('migrate:dfu', $this->commandOptions(['--batch-size' => 1]))->assertExitCode(0);
        $this->assertSame(3, DB::table('property_records')->where('fiscal_year', 2026)->count());

        $before = DB::table('property_records')->orderBy('id')->pluck('id')->all();
        $this->artisan('migrate:dfu', $this->commandOptions(['--batch-size' => 1]))->assertExitCode(0);
        $this->assertSame($before, DB::table('property_records')->orderBy('id')->pluck('id')->all(), 'a re-run reuses each version\'s row');
    }

    public function test_a_charge_v01_folded_into_a_vigencia_total_is_found_even_without_its_cobro_key(): void
    {
        $this->seedFullSourceData();
        // v0.1 total_liquidacion = components + the statute's recibo_caja (2,500), cobro_recibo_caja absent.
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => ['predio_id' => 1, 'total_liquidacion' => 12500, 'vigencias' => [[
                'vigencia' => '2026', 'predial' => 7000, 'predial_descuento' => 0, 'predial_intereses' => 0,
                'predial_descuento_intereses' => 0, 'bomberil' => 2000, 'ambiental' => 1000, 'alumbrado' => 0,
                'total_liquidacion' => 12500, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
                'estatuto' => ['nombre' => 'E', 'recibo_caja' => 2500],
            ]]],
            'barcode' => ['human' => '(3900)0000012500'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $invoice = DB::table('property_tax_invoices')->where('consecutive', 1)->first();
        $assessmentTotal = DB::table('property_tax_assessments_documents as document')
            ->join('property_tax_assessments as assessment', 'assessment.id', '=', 'document.assessment_id')
            ->where('document.document_id', $invoice->id)->value('assessment.total');

        $this->assertSame('12500.00', $invoice->amount);
        $this->assertSame('10000.00', $assessmentTotal);
        $this->assertSame('2500.00', $invoice->administrative_charge, 'amount = assessments + the charge v0.1 billed, not the current statute charge');
    }

    public function test_a_document_without_a_charge_in_v01_gets_none_even_if_the_statute_has_one_now(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertNull(DB::table('property_tax_invoices')->where('consecutive', 1)->value('administrative_charge'));
        $this->assertNull(DB::table('property_tax_account_statements')->where('consecutive', 1)->value('administrative_charge'));
    }

    public function test_documents_whose_years_got_no_assessment_are_reported(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_avaluos')->delete();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'property_tax_invoices')->where('message', 'like', '%got no assessment%')->count());
        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'property_tax_account_statements')->where('message', 'like', '%got no assessment%')->count());
    }

    public function test_warnings_of_a_section_that_fails_are_still_logged(): void
    {
        $this->seedFullSourceData();
        Schema::connection('dfu_source')->drop('estado_cuentas');

        $this->artisan('migrate:dfu', $this->commandOptions(['--continue-on-error' => true]))->assertExitCode(1);

        $failure = DB::table('dfu_migration_log')->where('section', 'Account Statements')->first();
        $this->assertNotNull($failure, 'the failed section is named in the log');
        $this->assertNotNull($failure->run_id);
    }

    public function test_a_second_run_is_refused_while_one_is_in_progress(): void
    {
        $lock = Cache::lock('migrate-dfu', 60);
        $this->assertTrue($lock->get());

        try {
            $this->artisan('migrate:dfu', $this->commandOptions())
                ->expectsOutputToContain('Another migrate:dfu run is in progress')
                ->assertExitCode(1);
        } finally {
            $lock->release();
        }
    }

    public function test_contradicting_options_are_rejected_before_anything_runs(): void
    {
        $this->artisan('migrate:dfu', $this->commandOptions(['--batch-size' => 0]))
            ->expectsOutputToContain('--batch-size must be at least 1')
            ->assertExitCode(1);

        $this->artisan('migrate:dfu', $this->commandOptions(['--central-db' => 'x', '--tenant' => 'y']))
            ->expectsOutputToContain('cannot be combined')
            ->assertExitCode(1);

        $this->artisan('migrate:dfu', $this->commandOptions(['--central-db' => 'x', '--remigrate' => true]))
            ->expectsOutputToContain('use --remigrate-all')
            ->assertExitCode(1);

        $this->artisan('migrate:dfu', $this->commandOptions(['--only-v1-tenant' => 'z']))
            ->expectsOutputToContain('--only-v1-tenant requires --central-db')
            ->assertExitCode(1);
    }

    public function test_a_failed_section_stops_the_run_unless_continue_on_error_is_passed(): void
    {
        $this->seedFullSourceData();
        Schema::connection('dfu_source')->drop('estatutos');

        $this->artisan('migrate:dfu', $this->commandOptions())
            ->expectsOutputToContain('Stopping after the failed section')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('properties')->count());

        $this->artisan('migrate:dfu', $this->commandOptions(['--continue-on-error' => true]))
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('properties')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function v1TenantWithProductionFinancieroCredentials(): array
    {
        return ['nombre' => 'Municipio de Prueba', 'departamento' => 'Antioquia', 'financiero_db' => ['host' => 'prod-financiero.internal', 'password' => 'secret']];
    }

    private function migrateV1Tenant(array $options): Tenant
    {
        $command = app(MigrateDFU::class);
        $command->setLaravel($this->app);
        $input = new ArrayInput($options, $command->getDefinition());

        (function () use ($input) {
            $this->input = $input;
            $this->output = new OutputStyle($input, new NullOutput);
            $this->dryRun = false;
        })->call($command);

        $method = new \ReflectionMethod($command, 'findOrCreateV2Tenant');

        return $method->invoke($command, (string) Str::uuid(), $this->v1TenantWithProductionFinancieroCredentials(), null);
    }

    public function test_production_financiero_credentials_are_not_copied_by_default(): void
    {
        $tenant = $this->migrateV1Tenant([]);

        try {
            $this->assertEmpty($tenant->fresh()->legacy_database_credentials);
        } finally {
            $tenant->delete();
        }
    }

    public function test_financiero_credentials_are_copied_when_explicitly_requested(): void
    {
        $tenant = $this->migrateV1Tenant(['--copy-legacy-credentials' => true]);

        try {
            $this->assertSame('prod-financiero.internal', $tenant->fresh()->legacy_database_credentials['host']);
        } finally {
            $tenant->delete();
        }
    }

    public function test_remigrate_requires_tenant_option(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions(['--remigrate' => true]))
            ->assertExitCode(1);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // EDGE CASES AND WARNINGS
    // ═══════════════════════════════════════════════════════════════════════

    public function test_cancelado_predio_without_deleted_at_receives_deleted_at(): void
    {
        $this->seedReferenceData();

        $this->src()->table('predios')->insert([
            'id' => 1,
            'codigo_catastro' => 'CANCEL-001',
            'cancelado' => 1,
            'main_propietario' => 1,
            'deleted_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $property = DB::table('properties')->where('cadastral_code', 'CANCEL-001')->first();
        $this->assertNotNull($property);
        $this->assertNotNull($property->deleted_at, 'cancelado predio should have deleted_at set');
    }

    public function test_duplicate_active_cadastral_code_is_skipped_with_warning(): void
    {
        $this->seedReferenceData();

        $this->src()->table('predios')->insert([
            ['id' => 1, 'codigo_catastro' => 'DUP-001', 'cancelado' => 0, 'main_propietario' => 1, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'codigo_catastro' => 'DUP-001', 'cancelado' => 0, 'main_propietario' => 1, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Duplicate cadastral code emits a warning → the run finishes, with the warnings exit code
        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        // Only the first predio should be migrated
        $this->assertSame(1, DB::table('properties')->where('cadastral_code', 'DUP-001')->count());
    }

    public function test_unknown_tipo_documento_defaults_to_blank(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioBase();
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('predio_propietarios')->insert([
            'id' => 1,
            'predio_id' => 1,
            'nombre_propietario' => 'Desconocido',
            'tipo_documento' => 'XX',   // unknown type — resolves to blank placeholder
            'documento' => '999',
            'orden' => 1,
            'vigencia_anio' => 2026,
            'cancelado' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The blank placeholder is the outcome for an unresolvable document type, and the run says so.
        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $owner = DB::table('property_owners')->first();
        $this->assertNotNull($owner);
        $this->assertSame('x', $owner->identification_type);
    }

    public function test_rate_per_mille_is_populated_from_tasa_por_mil(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioBase();
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'tasa_por_mil' => 7.5, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $record = DB::table('property_records')->first();
        $this->assertNotNull($record);
        $this->assertSame('7.5000', $record->rate_per_mille);
    }

    public function test_rate_per_mille_is_null_when_tasa_por_mil_is_absent(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioBase();
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        // No tasa_por_mil column value — defaults to NULL
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $record = DB::table('property_records')->first();
        $this->assertNotNull($record);
        $this->assertNull($record->rate_per_mille);
    }

    public function test_avaluo_with_sentinel_tasa_por_mil_triggers_warning(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioBase();

        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 50000000, 'pagado' => 0, 'tasa_por_mil' => -1, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        // Record still migrated despite warning
        $record = DB::table('property_records')->first();
        $this->assertNotNull($record);
        $this->assertNull($record->rate_per_mille);
    }

    public function test_rate_per_mille_of_zero_is_preserved_when_informacion_exists(): void
    {
        // 0 is a real, already-observed rate — only the -1 sentinel means "missing".
        $this->seedReferenceData();
        $this->seedOnePredioBase();
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'tasa_por_mil' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $record = DB::table('property_records')->first();
        $this->assertNotNull($record);
        $this->assertSame('0.0000', $record->rate_per_mille);
    }

    public function test_rate_per_mille_of_zero_is_preserved_when_no_informacion_exists(): void
    {
        // Same as above, but exercising the minimal-record insert path (no matching
        // predio_informacions row), which maps tasa_por_mil with the same >= 0 guard.
        $this->seedReferenceData();
        $this->seedOnePredioBase();
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'tasa_por_mil' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $record = DB::table('property_records')->first();
        $this->assertNotNull($record);
        $this->assertSame('0.0000', $record->rate_per_mille);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DIAGNOSTIC (temporary — helps surface warning causes during development)
    // ═══════════════════════════════════════════════════════════════════════

    public function test_migration_log_contains_no_unexpected_warnings(): void
    {
        $this->seedFullSourceData();
        $this->artisan('migrate:dfu', $this->commandOptions());

        $warnings = DB::table('dfu_migration_log')
            ->where('status', 'warning')
            ->get(['section', 'entity', 'v0_1_id', 'message'])
            ->toArray();

        $this->assertEmpty($warnings, 'Unexpected warnings: '.json_encode($warnings, JSON_PRETTY_PRINT));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // ADMINISTRATIVE CHARGE POPULATION
    // ═══════════════════════════════════════════════════════════════════════

    public function test_invoice_administrative_charge_is_the_one_v01_billed(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioWithAvaluo();

        $this->src()->table('factura_predials')->insert([
            'id' => 1,
            'data' => json_encode([
                'liquidacion' => [
                    'predio_id' => 1,
                    'total_liquidacion' => 500000,
                    'vigencias' => [[
                        'vigencia' => '2026',
                        'avaluo_id' => 1,
                        'predial' => 300000,
                        'predial_descuento' => 0,
                        'predial_intereses' => 0,
                        'predial_descuento_intereses' => 0,
                        'bomberil' => 100000,
                        'bomberil_intereses' => 0,
                        'bomberil_descuento_intereses' => 0,
                        'ambiental' => 100000,
                        'ambiental_intereses' => 0,
                        'ambiental_descuento_intereses' => 0,
                        'alumbrado' => 0,
                        'cobro_recibo_caja' => 5000,
                        'total_liquidacion' => 505000,
                        'total_intereses' => 0,
                        'descuento_intereses' => 0,
                        'dias_mora' => 0,
                    ]],
                ],
                'barcode' => ['human' => 'TEST-BAR-001'],
                'pague_hasta' => '2026-03-31T05:00:00.000000Z',
                'factura_pagada' => false,
            ]),
            'ip' => '127.0.0.1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $invoice = DB::table('property_tax_invoices')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('5000.00', $invoice->administrative_charge);
    }

    public function test_statement_administrative_charge_is_the_one_v01_billed(): void
    {
        $this->seedFullSourceData();

        $this->src()->table('estado_cuentas')->where('id', 1)->update([
            'data' => json_encode(['id' => 1, 'liquidacion' => ['vigencias' => [[
                'predio_id' => 1, 'vigencia' => '2026', 'predial' => 7000, 'bomberil' => 2000, 'ambiental' => 1000, 'alumbrado' => 0,
                'cobro_recibo_caja' => 5000, 'total_liquidacion' => 15000, 'total_intereses' => 0,
            ]]]]),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $statement = DB::table('property_tax_account_statements')->first();
        $this->assertNotNull($statement);
        $this->assertSame('5000.00', $statement->administrative_charge);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // SOURCE SCHEMA SETUP
    // ═══════════════════════════════════════════════════════════════════════

    private function createSourceSchema(): void
    {
        $s = Schema::connection('dfu_source');

        $s->create('predio_tipos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('codigo');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('destino_economicos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('unidad_monetarias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('vigencia_unidad_monetarias', function (Blueprint $table) {
            $table->id();
            $table->decimal('valor', 29, 2);
            $table->integer('vigencia');
            $table->foreignId('unidad_monetaria_id');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('rango_avaluos', function (Blueprint $table) {
            $table->id();
            $table->decimal('desde', 29, 2)->nullable();
            $table->decimal('hasta', 29, 2)->nullable();
            $table->foreignId('unidad_monetaria_id');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('interes', function (Blueprint $table) {
            $table->id();
            $table->integer('vigencia');
            $table->integer('mes');
            $table->decimal('moratorio', 8, 2);
            $table->decimal('corriente', 8, 2);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('descuentos', function (Blueprint $table) {
            $table->id();
            $table->decimal('porcentaje', 8, 2);
            $table->integer('hasta');
            $table->boolean('es_nacional')->default(true);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('estatutos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->integer('vigencia_desde');
            $table->integer('vigencia_hasta');
            $table->decimal('recibo_caja', 10, 2)->default(0);
            $table->boolean('descuento_incentivo_deuda')->default(true);
            $table->integer('inicio_anio')->nullable();
            $table->boolean('redondeo_miles')->default(false);
            $table->decimal('min_predial', 10, 2)->nullable();
            // bomberil
            $table->boolean('bomberil')->default(false);
            $table->decimal('bomberil_tasa', 8, 2)->nullable();
            $table->boolean('bomberil_tarifa')->default(false);
            $table->decimal('min_bomberil', 10, 2)->nullable();
            $table->boolean('intereses_bomberil')->default(true);
            $table->decimal('desc_intereses_bomberil', 8, 2)->nullable();
            $table->boolean('bomberil_predial')->default(false);
            $table->boolean('norma_bomberil')->default(false);
            $table->decimal('norma_bomberil_tasa', 8, 2)->nullable();
            // ambiental
            $table->boolean('ambiental')->default(false);
            $table->decimal('ambiental_tasa', 8, 2)->nullable();
            $table->boolean('ambiental_tarifa')->default(false);
            $table->boolean('ambiental_predial')->default(false);
            $table->decimal('desc_intereses_ambiental', 8, 2)->nullable();
            $table->boolean('norma_ambiental')->default(false);
            $table->decimal('norma_ambiental_tasa', 8, 2)->nullable();
            // alumbrado
            $table->boolean('alumbrado')->default(false);
            $table->decimal('alumbrado_tasa', 8, 2)->nullable();
            $table->boolean('alumbrado_tarifa')->default(false);
            $table->boolean('alumbrado_rural')->nullable();
            $table->boolean('alumbrado_urbano')->nullable();
            // norma predial
            $table->boolean('norma_predial')->default(false);
            $table->decimal('norma_predial_tasa', 8, 2)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('predio_estratos', function (Blueprint $table) {
            $table->id();
            $table->integer('estrato');
            $table->timestamps();
        });

        $s->create('codigo_destino_economicos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->foreignId('destino_economico_id')->nullable();
            $table->timestamps();
        });

        $s->create('estratificacions', function (Blueprint $table) {
            $table->id();
            $table->integer('vigencia');
            $table->foreignId('predio_tipo_id');
            $table->foreignId('destino_economico_id');
            $table->string('tarifa_type');
            $table->foreignId('tarifa_id');
            $table->decimal('tasa', 8, 2);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('name');
            $table->string('password');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        $s->create('predios', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_catastro');
            $table->boolean('cancelado')->default(false);
            $table->integer('main_propietario')->default(1);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('predio_informacions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predio_id');
            $table->foreignId('predio_tipo_id');
            $table->foreignId('predio_estrato_id')->nullable();
            $table->foreignId('codigo_destino_economico_id')->nullable();
            $table->string('matricula_inmobiliaria')->nullable(); // optional cap detected
            $table->text('direccion');
            $table->decimal('hectareas', 11, 2)->default(0);
            $table->decimal('metros_cuadrados', 11, 2)->default(0);
            $table->decimal('area_construida', 11, 2)->default(0);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('predio_avaluos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predio_id');
            $table->integer('vigencia');
            $table->decimal('valor_avaluo', 29, 2);
            $table->boolean('pagado')->default(false);
            $table->decimal('tasa_por_mil', 8, 2)->nullable();
            $table->boolean('cancelado')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('predio_propietarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predio_id');
            $table->string('nombre_propietario');
            $table->string('tipo_documento');
            $table->string('documento');
            $table->integer('orden');
            $table->integer('vigencia_anio')->nullable();
            $table->boolean('cancelado')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('factura_predials', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->string('ip')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('estado_cuentas', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        $s->create('paz_y_salvos', function (Blueprint $table) {
            $table->id();
            $table->text('data')->nullable();
            $table->string('ip')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('prescripcions', function (Blueprint $table) {
            $table->id();
            $table->string('resolucion');
            $table->text('data')->nullable();
            $table->string('ip')->nullable();
            $table->date('fecha')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('raw_planillas', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('path');
            $table->year('vigencia');
            $table->integer('mes');
            $table->string('operador');
            $table->boolean('aprobada')->default(false);
            $table->foreignId('user_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('hum_operadores_planillas_det', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_planilla_id');
            $table->string('documento');
            $table->integer('dia_inicio')->nullable();
            $table->integer('dia_fin')->nullable();
            $table->integer('dias');
            $table->boolean('vacaciones');
            $table->boolean('incapacidad');
            $table->double('ibc', 32, 2);
            $table->double('arl', 32, 2);
            $table->double('ibc_arl', 32, 2);
            $table->double('pension_empleado', 32, 2);
            $table->double('pension_empresa', 32, 2);
            $table->double('pension_total', 32, 2);
            $table->double('fondo_solidaridad', 32, 2);
            $table->double('salud_empleado', 32, 2);
            $table->double('salud_empresa', 32, 2);
            $table->double('salud_total', 32, 2);
            $table->double('ibc_parafiscales', 32, 2);
            $table->double('cajacf', 32, 2);
            $table->double('sena', 32, 2);
            $table->double('icbf', 32, 2);
            $table->double('instecnicos', 32, 2);
            $table->double('esap', 32, 2);
        });

        $s->create('predial_igac_updates', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('status')->nullable();
            $table->string('filename');
            $table->string('file');
            $table->text('exception')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        $s->create('facturas_persuasivas', function (Blueprint $table) {
            $table->id();
            $table->integer('consecutivo')->nullable();
            $table->string('ip')->nullable();
            $table->longText('data')->nullable();
            $table->date('fecha_factura')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        $s->create('predial_transactions', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('status')->default('pending');
            $table->double('amount')->default(0);
            $table->foreignId('factura_predial_id');
            $table->string('payment_provider')->nullable();
            $table->longText('data_transaction')->nullable();
            $table->longText('data_webhook')->nullable();
            $table->timestamps();
        });

        // Same columns as the real v0.1 table.
        $s->create('predial_igac_update_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predial_igac_update_id');
            $table->integer('line')->default(0);
            $table->string('codigo_catastro')->nullable();
            $table->string('tipo_predio')->nullable();
            $table->string('orden')->nullable();
            $table->string('total')->nullable();
            $table->string('estrato')->nullable();
            $table->string('nombre_propietario')->nullable();
            $table->string('tipo_documento')->nullable();
            $table->string('documento')->nullable();
            $table->string('direccion')->nullable();
            $table->string('codigo_destino_economico')->nullable();
            $table->double('hectareas')->nullable();
            $table->double('metros_cuadrados')->nullable();
            $table->double('area_construida')->nullable();
            $table->double('valor_avaluo')->nullable();
            $table->date('vigencia')->nullable();
            $table->longText('exception')->nullable();
            $table->timestamps();
        });
    }

    // ═══════════════════════════════════════════════════════════════════════
    // SEED HELPERS
    // ═══════════════════════════════════════════════════════════════════════

    /** Seed every v0.1 section with one representative row each. */
    private function seedFullSourceData(): void
    {
        $this->seedReferenceData();
        $this->seedOnePredioWithAvaluo();
        $this->seedDocuments();
        $this->seedImportResult();
        $this->seedPayrollSheet();
    }

    private function seedReferenceData(): void
    {
        $this->src()->table('predio_tipos')->insert(['id' => 1, 'nombre' => 'Urbano', 'codigo' => 'URB', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('destino_economicos')->insert(['id' => 1, 'nombre' => 'Residencial', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('unidad_monetarias')->insert(['id' => 1, 'nombre' => 'UVT', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('vigencia_unidad_monetarias')->insert(['id' => 1, 'valor' => 47065, 'vigencia' => 2026, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('rango_avaluos')->insert(['id' => 1, 'desde' => 0, 'hasta' => 1_000_000_000, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('interes')->insert(['id' => 1, 'vigencia' => 2026, 'mes' => 1, 'moratorio' => 36.6, 'corriente' => 20.0, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('descuentos')->insert(['id' => 1, 'porcentaje' => 10, 'hasta' => 3, 'es_nacional' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->src()->table('estatutos')->insert([
            'id' => 1, 'nombre' => 'Estatuto 2026',
            'vigencia_desde' => 2026, 'vigencia_hasta' => 2026,
            'recibo_caja' => 5000, 'descuento_incentivo_deuda' => 1, 'inicio_anio' => 1, 'redondeo_miles' => 0,
            'min_predial' => 250000,
            'bomberil' => 1, 'bomberil_tasa' => 0.5, 'bomberil_tarifa' => 0, 'min_bomberil' => 1000,
            'intereses_bomberil' => 1, 'desc_intereses_bomberil' => 10, 'bomberil_predial' => 0,
            'norma_bomberil' => 1, 'norma_bomberil_tasa' => 80,
            'ambiental' => 1, 'ambiental_tasa' => 0.3, 'ambiental_tarifa' => 0, 'ambiental_predial' => 0,
            'desc_intereses_ambiental' => 0, 'norma_ambiental' => 1, 'norma_ambiental_tasa' => 90,
            'alumbrado' => 1, 'alumbrado_tasa' => 1.5, 'alumbrado_tarifa' => 0, 'alumbrado_rural' => 1, 'alumbrado_urbano' => 1,
            'norma_predial' => 1, 'norma_predial_tasa' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('predio_estratos')->insert(['id' => 1, 'estrato' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('codigo_destino_economicos')->insert(['id' => 1, 'codigo' => 'R', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->src()->table('estratificacions')->insert([
            'id' => 1, 'vigencia' => 2026,
            'predio_tipo_id' => 1, 'destino_economico_id' => 1,
            'tarifa_type' => 'App\\Models\\Tesoreria\\PredioEstrato',
            'tarifa_id' => 1, 'tasa' => 5.5,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('users')->insert(['id' => 1, 'username' => 'admin', 'name' => 'Administrador', 'password' => 'hashed', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function seedOnePredioWithAvaluo(): void
    {
        $this->seedOnePredioBase();
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'pagado' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('predio_propietarios')->insert([
            'id' => 1, 'predio_id' => 1, 'nombre_propietario' => 'Juan Pérez',
            'tipo_documento' => 'CC', 'documento' => '12345678', 'orden' => 1,
            'vigencia_anio' => 2026, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedOnePredioBase(): void
    {
        $this->src()->table('predios')->insert([
            'id' => 1, 'codigo_catastro' => '01-02-0001-0000-000',
            'cancelado' => 0, 'main_propietario' => 1,
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedDocuments(): void
    {
        // JSON structure mirrors the real v0.1 factura_predials.data shape.
        // Key paths used by migrateInvoices(): liquidacion.predio_id, liquidacion.total_liquidacion,
        // liquidacion.vigencias[*], barcode.human, pague_hasta, factura_pagada.
        $this->src()->table('factura_predials')->insert([
            'id' => 1,
            'data' => json_encode([
                'liquidacion' => [
                    'predio_id' => 1,
                    'total_liquidacion' => 500000,
                    'vigencias' => [[
                        'vigencia' => '2026',
                        'avaluo_id' => 1,
                        'predial' => 300000,
                        'predial_descuento' => 0,
                        'predial_intereses' => 0,
                        'predial_descuento_intereses' => 0,
                        'bomberil' => 100000,
                        'bomberil_intereses' => 0,
                        'bomberil_descuento_intereses' => 0,
                        'ambiental' => 100000,
                        'ambiental_intereses' => 0,
                        'ambiental_descuento_intereses' => 0,
                        'alumbrado' => 0,
                        'total_liquidacion' => 500000,
                        'total_intereses' => 0,
                        'descuento_intereses' => 0,
                        'dias_mora' => 0,
                    ]],
                ],
                'barcode' => ['human' => 'TEST-BAR-001'],
                'pague_hasta' => '2026-03-31T05:00:00.000000Z',
                'factura_pagada' => false,
            ]),
            'ip' => '127.0.0.1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('facturas_persuasivas')->insert([
            'id' => 1, 'consecutivo' => 7, 'ip' => '127.0.0.1', 'fecha_factura' => '2026-03-01',
            'data' => json_encode(['liquidacion' => ['predio_id' => 1, 'vigencias' => [[
                'vigencia' => '2026', 'selected' => true, 'predial' => 300000, 'predial_descuento' => 0, 'predial_intereses' => 0,
                'predial_descuento_intereses' => 0, 'bomberil' => 100000, 'bomberil_intereses' => 0, 'bomberil_descuento_intereses' => 0,
                'ambiental' => 100000, 'ambiental_intereses' => 0, 'ambiental_descuento_intereses' => 0, 'alumbrado' => 0,
                'total_liquidacion' => 500000, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
            ]]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('estado_cuentas')->insert([
            'id' => 1,
            'data' => json_encode([
                'id' => 1,
                'liquidacion' => [
                    'vigencias' => [[
                        'vigencia' => '2026',
                        'predial' => 300000,
                        'predial_descuento' => 0,
                        'predial_intereses' => 0,
                        'predial_descuento_intereses' => 0,
                        'bomberil' => 100000,
                        'bomberil_intereses' => 0,
                        'bomberil_descuento_intereses' => 0,
                        'ambiental' => 100000,
                        'ambiental_intereses' => 0,
                        'ambiental_descuento_intereses' => 0,
                        'alumbrado' => 0,
                        'total_liquidacion' => 500000,
                        'total_intereses' => 0,
                        'descuento_intereses' => 0,
                        'dias_mora' => 0,
                    ]],
                ],
            ]),
            'ip' => '127.0.0.1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('paz_y_salvos')->insert([
            'id' => 1,
            'data' => json_encode([
                'id' => 1,
                'codigo_catastro' => '01-02-0001-0000-000',
                'documento' => '12345678',
                'nombre_propietario' => 'Juan Pérez',
                'hasta' => '2026-12-31T05:00:00.000000Z',
                'concepto' => 'Venta del predio',
            ]),
            'ip' => '127.0.0.1', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('prescripcions')->insert([
            'id' => 1,
            'resolucion' => 'Resolución 001 de 2026',
            'data' => json_encode([
                'id' => 1,
                'totales' => ['liquidacion' => 500000],
                'liquidacion' => [
                    'vigencias' => [
                        ['vigencia' => '2024', 'selected' => true],
                        ['vigencia' => '2025', 'selected' => false],
                        ['vigencia' => '2026', 'selected' => true],
                    ],
                ],
            ]),
            'ip' => '192.168.1.1', 'fecha' => '2026-01-15', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedPayrollSheet(): void
    {
        $this->src()->table('raw_planillas')->insert([
            'id' => 1,
            'filename' => 'planilla.xlsx',
            'path' => 'planillas/planilla.xlsx',
            'vigencia' => 2026,
            'mes' => 1,
            'operador' => 'SOI',
            'aprobada' => false,
            'user_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('hum_operadores_planillas_det')->insert([
            'id' => 1,
            'raw_planilla_id' => 1,
            'documento' => '12345678',
            'dia_inicio' => null,
            'dia_fin' => null,
            'dias' => 30,
            'vacaciones' => false,
            'incapacidad' => false,
            'ibc' => 1000000,
            'arl' => 5220,
            'ibc_arl' => 1000000,
            'pension_empleado' => 40000,
            'pension_empresa' => 120000,
            'pension_total' => 160000,
            'fondo_solidaridad' => 0,
            'salud_empleado' => 40000,
            'salud_empresa' => 85000,
            'salud_total' => 125000,
            'ibc_parafiscales' => 1000000,
            'cajacf' => 40000,
            'sena' => 20000,
            'icbf' => 30000,
            'instecnicos' => 0,
            'esap' => 0,
        ]);
    }

    private function seedImportResult(): void
    {
        $this->src()->table('predial_igac_updates')->insert([
            'id' => 1, 'type' => 'predio', 'filename' => 'igac_2026.csv',
            'file' => 'imports/igac_2026.csv', 'finished_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('predial_igac_update_details')->insert([
            'id' => 1, 'predial_igac_update_id' => 1,
            'codigo_catastro' => '01-02-0001-0000-000',
            'nombre_propietario' => 'Juan Pérez',
            'line' => 4, 'tipo_predio' => '00', 'orden' => '2', 'total' => '3',
            'codigo_destino_economico' => 'D', 'valor_avaluo' => 24076000, 'vigencia' => '2025-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makePredioInformacion(array $overrides = []): array
    {
        return array_merge([
            'id' => 1, 'predio_id' => 1, 'predio_tipo_id' => 1,
            'predio_estrato_id' => 1, 'codigo_destino_economico_id' => 1,
            'matricula_inmobiliaria' => '001-001',
            'direccion' => 'Calle 1 # 2-3',
            'hectareas' => 0.05, 'metros_cuadrados' => 500, 'area_construida' => 200,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // LAW CAPS
    // ═══════════════════════════════════════════════════════════════════════

    public function test_law_caps_are_attached_to_rates(): void
    {
        $this->seedReferenceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        // Two cap rows must exist with the correct types
        $this->assertSame(1, DB::table('property_tax_concept_caps')->where('type', 'law44_of_1990')->count());
        $this->assertSame(1, DB::table('property_tax_concept_caps')->where('type', 'law1995_of_2019')->count());

        // Cap modifier rows must exist linking the law caps to concepts
        $capIds = DB::table('property_tax_concept_caps')
            ->whereIn('type', ['law44_of_1990', 'law1995_of_2019'])
            ->pluck('id');

        $linkedConceptIds = DB::table('property_tax_concept_applied_caps')
            ->whereIn('concept_cap_id', $capIds)
            ->pluck('concept_id')
            ->unique()
            ->values();

        $this->assertNotEmpty($linkedConceptIds, 'Law caps must be linked to at least one concept');

        // Every linked concept_id must point to a real concept row
        foreach ($linkedConceptIds as $conceptId) {
            $this->assertNotNull(
                DB::table('property_tax_concepts')->find($conceptId),
                "concept id={$conceptId} referenced by law cap modifier is missing"
            );
        }

        // Both caps must link to the same set of concepts
        foreach ($capIds as $capId) {
            $conceptsForCap = DB::table('property_tax_concept_applied_caps')
                ->where('concept_cap_id', $capId)
                ->pluck('concept_id')
                ->sort()
                ->values()
                ->all();

            $this->assertSame(
                $linkedConceptIds->sort()->values()->all(),
                $conceptsForCap,
                "Cap id={$capId} does not link to the same concepts as the other law cap"
            );
        }
    }

    public function test_property_rate_setting_min_value_migrated_from_min_predial(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $propertyRate = DB::table('property_tax_concepts')->where('type', 'property')->first();

        $this->assertNotNull($propertyRate);
        $this->assertSame('250000.00', $propertyRate->min_value);
    }

    public function test_law_caps_carry_norma_predial_tasa_as_percentage(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $caps = DB::table('property_tax_concept_caps')
            ->whereIn('type', ['law44_of_1990', 'law1995_of_2019'])
            ->get();

        $this->assertCount(2, $caps);

        foreach ($caps as $cap) {
            $this->assertEquals([100.0, ['R', 'S']], json_decode($cap->values, true), "cap id={$cap->id} should carry norma_predial_tasa and the exempt destinations");
        }
    }

    public function test_every_statute_gets_a_property_concept_even_without_estratificaciones(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estratificacions')->delete();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $propertyConcept = DB::table('property_tax_concepts')->where('type', 'property')->where('statute_id', 1)->first();

        $this->assertNotNull($propertyConcept);
        $this->assertSame(0, DB::table('property_tax_concept_rates')->where('concept_id', $propertyConcept->id)->count());
        $this->assertSame(
            2,
            DB::table('property_tax_concept_applied_caps')->where('concept_id', $propertyConcept->id)->count(),
            'The law caps attach to the property concept even though it has no rates yet.'
        );
    }

    public function test_law_caps_run_in_order_law44_first(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions());

        $priorities = DB::table('property_tax_concept_caps')->whereIn('type', ['law44_of_1990', 'law1995_of_2019'])->pluck('priority', 'type');
        $this->assertLessThan($priorities['law1995_of_2019'], $priorities['law44_of_1990']);
    }

    public function test_statute_starting_interest_after_the_incentive_window_stores_the_following_month(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estatutos')->update(['inicio_anio' => 0]);
        $this->src()->table('descuentos')->insert([
            ['es_nacional' => 0, 'hasta' => 3, 'porcentaje' => 15, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['es_nacional' => 0, 'hasta' => 6, 'porcentaje' => 5, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()],
            // v0.1 ignores soft-deleted discounts when it finds the last window.
            ['es_nacional' => 0, 'hasta' => 9, 'porcentaje' => 1, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $statute = DB::table('property_tax_statutes')->first();
        $this->assertSame(7, (int) $statute->interest_start_month);
        $this->assertSame((int) $statute->applies_from_year, (int) $statute->interest_start_year);
    }

    public function test_statute_without_an_incentive_window_keeps_interest_starting_in_january(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estatutos')->update(['inicio_anio' => 0]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $statute = DB::table('property_tax_statutes')->first();
        $this->assertSame(1, (int) $statute->interest_start_month);
        $this->assertNull($statute->interest_start_year);
    }

    public function test_settings_deleted_in_v01_are_imported_inactive_not_live(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('descuentos')->insert([
            ['es_nacional' => 1, 'hasta' => 2026, 'porcentaje' => 80, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['es_nacional' => 0, 'hasta' => 3, 'porcentaje' => 15, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['es_nacional' => 0, 'hasta' => 6, 'porcentaje' => 5, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->src()->table('rango_avaluos')->update(['deleted_at' => now()]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $interest = DB::table('property_tax_interest_discounts')->where('value', 80)->first();
        $this->assertFalse((bool) $interest->is_active);
        $this->assertNull($interest->deleted_at);
        // v0.1's `hasta` is the first year the national discount is in force; it has no end.
        $this->assertSame(2026, (int) $interest->applies_from_year);
        $this->assertNull($interest->applies_to_year);

        $this->assertSame(1, DB::table('property_tax_incentive_discounts')->where('is_active', true)->count());
        $this->assertSame(1, DB::table('property_tax_incentive_discounts')->where('is_active', false)->count());
        $this->assertSame(0, DB::table('fiscal_unit_ranges')->where('is_active', true)->count());
    }

    public function test_imported_details_do_not_subtract_the_incentive_discount_twice(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => [
                'predio_id' => 1,
                'total_liquidacion' => 91000,
                'vigencias' => [[
                    'vigencia' => '2026',
                    // v0.1 stores predial already net of the discount: 92,680 - 18,536.
                    'predial' => 74144,
                    'predial_descuento' => 18536,
                    'predial_intereses' => 3000,
                    'predial_descuento_intereses' => 1000,
                    'bomberil' => 10000,
                    'bomberil_intereses' => 500,
                    'bomberil_descuento_intereses' => 0,
                    'ambiental' => 5000,
                    'ambiental_intereses' => 0,
                    'ambiental_descuento_intereses' => 0,
                    'alumbrado' => 0,
                    'intereses_totales_sin_descuento' => 3500,
                    'total_intereses' => 2500,
                    'descuento_intereses' => 1000,
                    'total_liquidacion' => 91644,
                    'dias_mora' => 0,
                ]],
            ],
            'barcode' => ['human' => 'TEST-BAR-001'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $property = DB::table('property_tax_assessment_details')->where('type', 'property')->first();
        $this->assertSame('92680.00', $property->value);
        $this->assertSame('74144.00', $property->net_value);
        $this->assertSame('18536.00', $property->incentive_discount);
        $this->assertSame('76144.00', $property->total, 'net value + interest - interest discount');

        $assessment = DB::table('property_tax_assessments')->where('fiscal_year', 2026)->first();
        $this->assertSame('107680.00', $assessment->total_value, 'predial before discount + bomberil + ambiental');
        $this->assertSame('3500.00', $assessment->total_interest, 'interest stays gross; its discount is kept separately');
        $this->assertSame('18536.00', $assessment->total_incentive_discount);
    }

    public function test_a_vigencia_that_stored_predial_before_its_discount_still_adds_up(): void
    {
        $this->seedFullSourceData();
        // Older v0.1 vigencias: total_liquidacion = predial - descuento + bomberil + ambiental (predial is gross).
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => ['predio_id' => 1, 'total_liquidacion' => 90000, 'vigencias' => [[
                'vigencia' => '2026', 'predial' => 100000, 'predial_descuento' => 20000, 'predial_intereses' => 0,
                'predial_descuento_intereses' => 0, 'bomberil' => 6000, 'ambiental' => 4000, 'alumbrado' => 0,
                'total_liquidacion' => 90000, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
            ]]],
            'barcode' => ['human' => '(3900)0000090000'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $property = DB::table('property_tax_assessment_details')->where('type', 'property')
            ->join('property_tax_assessments_documents as document', 'document.assessment_id', '=', 'property_tax_assessment_details.assessment_id')
            ->join('property_tax_invoices as invoice', 'invoice.id', '=', 'document.document_id')
            ->where('invoice.consecutive', 1)->first();

        $this->assertSame('100000.00', $property->value, 'predial before the discount');
        $this->assertSame('80000.00', $property->net_value);
        $this->assertSame('20000.00', $property->incentive_discount);
        $this->assertSame('80000.00', $property->total);
    }

    public function test_surcharge_details_without_a_configured_concept_are_kept(): void
    {
        $this->seedFullSourceData();
        DB::table('property_tax_concepts')->whereIn('type', ['fire_department', 'environmental'])->delete();
        $this->src()->table('estatutos')->update(['bomberil' => 0, 'ambiental' => 0]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $fireDepartment = DB::table('property_tax_assessment_details')->where('type', 'fire_department')->first();
        $this->assertNotNull($fireDepartment, 'the v0.1 amount must not be dropped');
        $this->assertNull($fireDepartment->concept_rate_id);
        $this->assertSame('100000.00', $fireDepartment->value);
    }

    public function test_invoice_covers_only_the_vigencias_v01_flagged_as_selected(): void
    {
        $this->seedFullSourceData();
        $vigencia = fn (string $year, int $total, ?bool $selected) => [
            'vigencia' => $year, 'predial' => $total, 'predial_descuento' => 0, 'predial_intereses' => 0,
            'predial_descuento_intereses' => 0, 'bomberil' => 0, 'ambiental' => 0, 'alumbrado' => 0,
            'total_liquidacion' => $total, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
            'selected' => $selected,
        ];
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => [
                'predio_id' => 1,
                // v0.1 sums every vigencia here even though only 2026 was billed.
                'total_liquidacion' => 1500,
                'vigencias' => [$vigencia('2025', 1000, null), $vigencia('2026', 500, true)],
            ],
            'barcode' => ['human' => '(415)7709998105867(8020)010000000001(3900)0000000500(96)20260331'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $invoice = DB::table('property_tax_invoices')->where('consecutive', 1)->first();
        $this->assertSame([2026], json_decode($invoice->years, true));
        $this->assertSame('500.00', $invoice->amount);
        $this->assertSame(1, DB::table('property_tax_assessments_documents')->where('document_id', $invoice->id)->count());
        $this->assertSame(0, DB::table('dfu_migration_log')->where('entity', 'property_tax_invoices')->count(), 'the total now matches the barcode');
    }

    public function test_invoice_total_that_disagrees_with_its_barcode_is_reported_once(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => ['predio_id' => 1, 'total_liquidacion' => 500000, 'vigencias' => []],
            'barcode' => ['human' => '(415)7709998105867(8020)010000000001(3900)0000123456(96)20260331'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'property_tax_invoices')->where('message', 'like', '%differs from the amount in their barcode%')->count());
    }

    public function test_clearance_and_forgiveness_keep_the_numbers_v01_issued(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('paz_y_salvos')->where('id', 1)->update(['id' => 5217]);
        $this->src()->table('prescripcions')->where('id', 1)->update(['id' => 605]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame([5217], DB::table('property_tax_clearance_certificates')->pluck('consecutive')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([605], DB::table('property_tax_forgiveness')->pluck('consecutive')->map(fn ($n) => (int) $n)->all());
    }

    public function test_forgiven_years_are_settled_by_the_forgiveness_instead_of_paid(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_avaluos')->where('id', 1)->update(['pagado' => 1]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $forgiveness = DB::table('property_tax_forgiveness')->first();
        $record = DB::table('property_records')->where('fiscal_year', 2026)->first();
        $this->assertNull($record->paid_at, 'v0.1 recorded the prescribed year as paid; it was settled, not paid');
        $this->assertSame((new Forgiveness)->getMorphClass(), $record->settled_by_type);
        $this->assertSame($forgiveness->id, $record->settled_by_id);
        $this->assertNotNull($record->settled_at);
    }

    public function test_an_annulled_forgiveness_settles_nothing(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('prescripcions')->where('id', 1)->update(['deleted_at' => now()]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(0, DB::table('property_records')->whereNotNull('settled_by_id')->count());
    }

    public function test_legacy_exemptions_are_imported_from_financiero_and_settle_their_years(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_avaluos')->where('id', 1)->update(['pagado' => 1]);
        $this->src()->table('prescripcions')->delete();
        $this->useLegacyFinancieroDatabase(function (Connection $legacy): void {
            $legacy->table('tesoexoneracion')->insert([
                ['id' => 7, 'fecha' => '2025-03-10', 'resolucion' => 'Acuerdo 12 de 2025', 'cedulacatastral' => '01-02-0001-0000-000', 'estado' => 'S'],
                ['id' => 8, 'fecha' => '2025-04-01', 'resolucion' => 'Anulada', 'cedulacatastral' => '01-02-0001-0000-000', 'estado' => 'N'],
            ]);
            $legacy->table('tesoexoneracion_det')->insert([
                ['fecha' => '2025-03-10', 'cedulacatastral' => '01-02-0001-0000-000', 'estado' => 'S', 'vigencia' => 2026, 'detalle' => 'EXONERACION PREDIAL', 'valor' => 100],
                ['fecha' => '2025-04-01', 'cedulacatastral' => '01-02-0001-0000-000', 'estado' => 'N', 'vigencia' => 2025, 'detalle' => 'EXONERACION PREDIAL', 'valor' => 100],
            ]);
            $legacy->table('tesoexentos')->insert([
                ['id' => 3, 'fecha' => '2024-01-20', 'resolucion' => '', 'cedulacatastral' => '99-99-9999-0000-000', 'estado' => 'S'],
            ]);
            $legacy->table('tesoexentos_det')->insert([
                ['id_cab' => 3, 'fecha' => '2024-01-20', 'cedulacatastral' => '99-99-9999-0000-000', 'estado' => 'S', 'vigencia' => 2024, 'detalle' => 'EXENTO PREDIAL', 'avaluo' => 100],
            ]);
        });

        // The exento without a matching property is a warning, so the run ends WARN.
        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $exemption = DB::table('property_tax_exemptions')->sole();
        $this->assertSame('exoneration', $exemption->kind);
        $this->assertSame(7, (int) $exemption->consecutive);
        $this->assertSame('Acuerdo 12 de 2025', $exemption->resolution_number);
        $this->assertNull($exemption->document_path);

        $record = DB::table('property_records')->where('fiscal_year', 2026)->first();
        $this->assertNull($record->paid_at, 'legacy recorded the exonerated year as paid; it was settled, not paid');
        $this->assertSame((new Exemption)->getMorphClass(), $record->settled_by_type);
        $this->assertSame($exemption->id, $record->settled_by_id);
        $this->assertSame([2026], Exemption::findOrFail($exemption->id)->years, 'imported rows have no assessments, so years come from the settled records');
        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'tesoexentos')->count(), 'the exento without a matching property is reported');
    }

    public function test_legacy_exemptions_are_skipped_without_financiero_credentials(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(0, DB::table('property_tax_exemptions')->count());
        $this->assertSame(0, DB::table('dfu_migration_log')->where('entity', 'property_tax_exemptions')->count(), 'a tenant without legacy credentials is the default, not a warning');
    }

    /**
     * Points the tenant's legacy Financiero credentials at a SQLite file
     * holding the legacy exemption tables.
     *
     * @param  callable(Connection): void  $seed
     */
    private function useLegacyFinancieroDatabase(callable $seed): void
    {
        $path = tempnam(sys_get_temp_dir(), 'financiero');
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        $this->tenant->update(['legacy_database_credentials' => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        $legacy = $this->tenant->legacyDatabase();
        $schema = $legacy->getSchemaBuilder();

        foreach (['tesoexoneracion', 'tesoexentos'] as $header) {
            $schema->create($header, function (Blueprint $table) {
                $table->integer('id');
                $table->date('fecha');
                $table->string('resolucion')->nullable();
                $table->string('cedulacatastral');
                $table->string('estado', 1);
            });
        }

        $schema->create('tesoexoneracion_det', function (Blueprint $table) {
            $table->date('fecha');
            $table->string('cedulacatastral');
            $table->string('estado', 1);
            $table->integer('vigencia');
            $table->string('detalle');
            $table->decimal('valor', 20, 2);
        });

        $schema->create('tesoexentos_det', function (Blueprint $table) {
            $table->integer('id_cab');
            $table->date('fecha');
            $table->string('cedulacatastral');
            $table->string('estado', 1);
            $table->integer('vigencia');
            $table->string('detalle');
            $table->decimal('avaluo', 20, 2);
        });

        $seed($legacy);
        $this->tenant->legacyDatabaseClose();
    }

    public function test_import_result_details_carry_the_columns_v01_actually_has(): void
    {
        $this->seedFullSourceData();

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $detail = DB::table('property_data_import_result_details')->first();
        $this->assertSame(4, (int) $detail->line);
        $this->assertSame('2025-01-01', $detail->date);
        $this->assertSame('2', $detail->owner_order);
        $this->assertSame('3', $detail->owner_total);
        $this->assertSame('D', $detail->economic_destination);
        $this->assertSame('24076000.00', $detail->appraisal_value);
    }

    public function test_administrative_charge_folded_into_a_vigencia_total_is_not_charged_twice(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('factura_predials')->where('id', 1)->update(['data' => json_encode([
            'liquidacion' => [
                'predio_id' => 1,
                'total_liquidacion' => 10000,
                'vigencias' => [[
                    'vigencia' => '2026', 'predial' => 7400, 'predial_descuento' => 0, 'predial_intereses' => 0,
                    'predial_descuento_intereses' => 0, 'bomberil' => 0, 'ambiental' => 0, 'alumbrado' => 0,
                    'cobro_recibo_caja' => 2600, 'total_liquidacion' => 10000, 'total_intereses' => 0,
                    'descuento_intereses' => 0, 'dias_mora' => 0,
                ]],
            ],
            'barcode' => ['human' => '(415)7709998105867(8020)010000000001(3900)0000010000(96)20260331'],
            'pague_hasta' => '2026-03-31T05:00:00.000000Z',
            'factura_pagada' => false,
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $invoice = DB::table('property_tax_invoices')->where('consecutive', 1)->first();
        $assessmentTotal = DB::table('property_tax_assessments_documents as document')
            ->join('property_tax_assessments as assessment', 'assessment.id', '=', 'document.assessment_id')
            ->where('document.document_id', $invoice->id)
            ->value('assessment.total');

        $this->assertSame('10000.00', $invoice->amount);
        $this->assertSame('7400.00', $assessmentTotal, 'invoice amount = assessments + administrative_charge');
    }

    public function test_payment_history_is_imported_for_reference_without_touching_paid_status(): void
    {
        $this->seedFullSourceData();
        $transaction = fn (int $id, string $status, string $ticket) => [
            'id' => $id, 'uuid' => (string) Str::uuid(), 'status' => $status, 'amount' => 24637,
            'factura_predial_id' => 1, 'payment_provider' => 'ecollect',
            'data_transaction' => json_encode(['ReturnCode' => 'SUCCESS', 'TicketId' => $ticket]),
            'data_webhook' => json_encode(['TicketId' => $ticket, 'TranState' => 'OK']),
            'created_at' => '2025-01-12 10:00:00', 'updated_at' => '2025-01-12 10:05:00',
        ];
        $this->src()->table('predial_transactions')->insert([
            $transaction(1, 'success', '111'), $transaction(2, 'failed', '222'), $transaction(3, 'pending', '333'),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $payments = DB::table('electronic_payments')->orderBy('service_transaction_id')->get();
        $this->assertSame(['succeeded', 'declined', 'expired'], $payments->pluck('status')->all());
        $this->assertSame('111', $payments[0]->service_transaction_id);
        $this->assertSame('ecollect', $payments[0]->provider);
        $this->assertSame('24637.00', $payments[0]->amount);

        // The invoice was not paid in v0.1 and the successful transaction does not change that.
        $this->assertNull(DB::table('property_tax_invoices')->where('consecutive', 1)->value('paid_at'));
    }

    public function test_legacy_deadlines_become_the_end_of_the_bogota_day(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estado_cuentas')->delete();
        $this->src()->table('factura_predials')->delete();
        $invoice = fn (int $id, string $paidUntil) => [
            'id' => $id, 'ip' => '127.0.0.1', 'created_at' => now(), 'updated_at' => now(),
            'data' => json_encode([
                'liquidacion' => ['predio_id' => 1, 'total_liquidacion' => 0, 'vigencias' => []],
                'barcode' => ['human' => ''], 'pague_hasta' => $paidUntil, 'factura_pagada' => false,
            ]),
        ];
        $this->src()->table('factura_predials')->insert([
            // 04:59:59Z is 23:59:59 of the previous day in Bogota.
            $invoice(1, '2026-03-31T04:59:59.999999Z'),
            // Bogota midnight of a day.
            $invoice(2, '2026-03-31T05:00:00.000000Z'),
            // An instant in the afternoon (UTC) is the same day in Bogota.
            $invoice(3, '2026-03-31T14:05:32.000000Z'),
            // v0.1 wrote an impossible date once.
            $invoice(4, '2026-04-31T04:59:59.999999Z'),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $due = fn (int $consecutive) => DB::table('property_tax_invoices')->where('consecutive', $consecutive)->value('due_date');
        $this->assertSame('2026-03-30 23:59:59', $due(1));
        $this->assertSame('2026-03-31 23:59:59', $due(2));
        $this->assertSame('2026-03-31 23:59:59', $due(3));
        $this->assertNotSame('2026-05-01 23:59:59', $due(4), 'an impossible date must not roll over into the next month');
    }

    public function test_imported_statements_have_no_expiry_and_follow_the_selected_years(): void
    {
        $this->seedFullSourceData();
        $vigencia = fn (string $year, int $total, ?bool $selected) => [
            'vigencia' => $year, 'predial' => $total, 'predial_descuento' => 0, 'predial_intereses' => 0,
            'predial_descuento_intereses' => 0, 'bomberil' => 0, 'ambiental' => 0, 'alumbrado' => 0,
            'total_liquidacion' => $total, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
            'selected' => $selected,
        ];
        $this->src()->table('estado_cuentas')->where('id', 1)->update(['data' => json_encode([
            'id' => 1,
            'liquidacion' => ['vigencias' => [$vigencia('2025', 1000, false), $vigencia('2026', 500, true)]],
        ])]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $statement = DB::table('property_tax_account_statements')->where('consecutive', 1)->first();
        $this->assertNull($statement->valid_before);
        $this->assertSame([2026], json_decode($statement->years, true));
        $this->assertSame(1, DB::table('property_tax_assessments_documents')->where('document_id', $statement->id)->count());
    }

    public function test_a_clearance_purpose_longer_than_the_column_is_cut_and_reported(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('paz_y_salvos')->delete();
        $this->src()->table('paz_y_salvos')->insert([
            'id' => 1, 'ip' => '127.0.0.1', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now(),
            'data' => json_encode(['id' => 1, 'hasta' => '2025-12-31T23:59:59.999999-05:00', 'concepto' => str_repeat('á', 400)]),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $this->assertSame(255, mb_strlen(DB::table('property_tax_clearance_certificates')->value('purpose')));
        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'paz_y_salvos')->count());
    }

    public function test_owner_document_types_unknown_to_v02_are_reported_once_with_counts(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_propietarios')->update(['tipo_documento' => '0']);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $this->assertSame('x', DB::table('property_owners')->value('identification_type'));
        $this->assertSame(1, DB::table('dfu_migration_log')->where('entity', 'predio_propietarios')->where('message', 'like', "%'0' x1%")->count());
    }

    public function test_clearance_validity_is_normalised_to_the_end_of_the_year_in_bogota_time(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('paz_y_salvos')->delete();
        $certificate = fn (int $id, string $until) => [
            'id' => $id, 'ip' => '127.0.0.1', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now(),
            'data' => json_encode(['id' => 1, 'hasta' => $until, 'concepto' => 'Venta']),
        ];
        $this->src()->table('paz_y_salvos')->insert([
            $certificate(1, '2024-12-31T23:59:59.999999-05:00'),
            $certificate(2, '2025-01-01T04:59:59.999999Z'),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(
            ['2024-12-31 23:59:59', '2024-12-31 23:59:59'],
            DB::table('property_tax_clearance_certificates')->orderBy('consecutive')->pluck('valid_until')->all()
        );
    }

    public function test_clearance_certificates_keep_the_legacy_cash_receipt_number(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('paz_y_salvos')->delete();
        $certificate = fn (int $id, int $receipt) => [
            'id' => $id, 'ip' => '127.0.0.1', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now(),
            'data' => json_encode(['id' => 1, 'hasta' => '2026-12-31T05:00:00.000000Z', 'concepto' => 'Venta', 'tesorecibocaja_id' => $receipt]),
        ];
        $this->src()->table('paz_y_salvos')->insert([$certificate(1, 321), $certificate(2, 0)]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(
            ['321', null],
            DB::table('property_tax_clearance_certificates')->orderBy('consecutive')->pluck('cash_receipt_number')->all()
        );
    }

    public function test_event_timestamps_are_converted_by_the_era_they_were_written_in(): void
    {
        $this->seedFullSourceData();
        $user = fn (int $id, string $createdAt) => ['id' => $id, 'username' => "user{$id}", 'name' => "User {$id}", 'password' => 'x', 'created_at' => $createdAt, 'updated_at' => $createdAt];
        $this->src()->table('users')->insert([
            $user(10, '2024-06-01 12:00:00'),   // Bogota wall-clock until the 2025-03-05 server migration
            $user(11, '2025-03-04 23:59:59'),   // last second of that era
            $user(12, '2025-03-05 00:00:00'),   // true UTC from here
            $user(13, '2025-06-01 12:00:00'),
            $user(14, '2026-05-08 23:59:59'),   // last second of the UTC era
            $user(15, '2026-05-09 00:00:00'),   // Bogota wall-clock again after the move to Docker
            $user(16, '2026-08-01 12:00:00'),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $created = fn (int $id) => DB::table('office_users')->where('username', "user{$id}")->value('created_at');
        $this->assertSame('2024-06-01 17:00:00', $created(10));
        $this->assertSame('2025-03-05 04:59:59', $created(11));
        $this->assertSame('2025-03-05 00:00:00', $created(12));
        $this->assertSame('2025-06-01 12:00:00', $created(13));
        $this->assertSame('2026-05-08 23:59:59', $created(14));
        $this->assertSame('2026-05-09 05:00:00', $created(15));
        $this->assertSame('2026-08-01 17:00:00', $created(16));
    }

    public function test_an_invoice_written_with_another_offset_than_its_era_is_corrected_by_its_own_deadline(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('estado_cuentas')->delete();
        $this->src()->table('factura_predials')->delete();
        $invoice = fn (int $id, string $createdAt, string $paidUntil) => [
            'id' => $id, 'ip' => '127.0.0.1', 'created_at' => $createdAt, 'updated_at' => $createdAt,
            'data' => json_encode([
                'liquidacion' => ['predio_id' => 1, 'total_liquidacion' => 0, 'vigencias' => []],
                'barcode' => ['human' => ''], 'pague_hasta' => $paidUntil, 'factura_pagada' => false,
            ]),
        ];
        $this->src()->table('factura_predials')->insert([
            // UTC era (standard offset 0), but this write was Bogota wall-clock: pague_hasta is 17:00:03Z.
            $invoice(1, '2025-06-01 12:00:00', '2025-06-01T17:00:03.000000Z'),
            // UTC era and consistent with its own deadline: untouched.
            $invoice(2, '2025-06-01 12:00:00', '2025-06-01T12:00:03.000000Z'),
            // End-of-day deadline proves nothing: the era rule applies (UTC era => kept).
            $invoice(3, '2025-06-01 12:00:00', '2025-06-30T04:59:59.999999Z'),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions());

        $created = fn (int $id) => DB::table('property_tax_invoices')->where('consecutive', $id)->value('created_at');
        $this->assertSame('2025-06-01 17:00:00', $created(1));
        $this->assertSame('2025-06-01 12:00:00', $created(2));
        $this->assertSame('2025-06-01 12:00:00', $created(3));
    }

    public function test_business_dates_are_not_shifted_into_the_previous_fiscal_year(): void
    {
        $this->seedFullSourceData();
        $this->src()->table('predio_propietarios')->update(['created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00']);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $owner = DB::table('property_owners')->first();
        $this->assertSame(2025, (int) $owner->fiscal_year);
        $this->assertSame('2025-01-01 00:00:00', $owner->created_at);
    }

    public function test_persuasive_notices_keep_what_v01_billed_and_stay_staff_only(): void
    {
        $this->seedFullSourceData();
        $vigencia = fn (string $year, int $total, ?bool $selected) => [
            'vigencia' => $year, 'predial' => $total, 'predial_descuento' => 0, 'predial_intereses' => 0,
            'predial_descuento_intereses' => 0, 'bomberil' => 0, 'ambiental' => 0, 'alumbrado' => 0,
            'total_liquidacion' => $total, 'total_intereses' => 0, 'descuento_intereses' => 0, 'dias_mora' => 0,
            'selected' => $selected,
        ];
        $this->src()->table('facturas_persuasivas')->delete();
        $this->src()->table('facturas_persuasivas')->insert([
            // Billed 2026 only; 2025 was on the property's debt but not selected.
            ['id' => 10, 'consecutivo' => 5, 'ip' => '10.0.0.1', 'fecha_factura' => '2026-03-01', 'created_at' => now(), 'updated_at' => now(),
                'data' => json_encode(['liquidacion' => ['predio_id' => 1, 'vigencias' => [$vigencia('2025', 1000, false), $vigencia('2026', 500, true)]]])],
            // Written before v0.1 numbered its notices.
            ['id' => 11, 'consecutivo' => null, 'ip' => '10.0.0.1', 'fecha_factura' => '2026-03-01', 'created_at' => now(), 'updated_at' => now(),
                'data' => json_encode(['liquidacion' => ['predio_id' => 1, 'vigencias' => [$vigencia('2026', 700, true)]]])],
            // A property that was never migrated.
            ['id' => 12, 'consecutivo' => 6, 'ip' => '10.0.0.1', 'fecha_factura' => '2026-03-01', 'created_at' => now(), 'updated_at' => now(),
                'data' => json_encode(['liquidacion' => ['predio_id' => 999, 'vigencias' => [$vigencia('2026', 300, true)]]])],
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(2);

        $notices = DB::table('property_tax_persuasive_invoices')->orderBy('consecutive')->get()->keyBy('consecutive');
        $this->assertSame([5, 6, 7], $notices->keys()->map(fn ($key) => (int) $key)->all(), 'unnumbered notice is numbered after the last v0.1 one');

        $first = $notices[5];
        $this->assertSame('500.00', $first->amount, 'only the selected vigencia was billed');
        $this->assertSame([2026], json_decode($first->years, true));
        $this->assertNull($first->due_date);
        $this->assertNull($first->persuasive_invoice_generation_id);
        $this->assertNull($first->paid_at);
        $this->assertNull($first->administrative_charge);
        $this->assertNull($first->barcode_string);
        $this->assertSame(
            1,
            DB::table('property_tax_assessments_documents')->where('document_id', $first->id)->count(),
            'one assessment for the billed year, none for the unselected one'
        );

        $this->assertNull($notices[6]->property_id);
        $this->assertSame(
            3,
            DB::table('dfu_migration_log')->where('entity', 'facturas_persuasivas')->count(),
            'one aggregated warning per kind of problem'
        );
    }

    public function test_law_caps_are_skipped_when_norma_predial_disabled(): void
    {
        // seedReferenceData() always sets norma_predial=1; build a minimal standalone
        // source with norma_predial=0 to verify the cap is skipped entirely rather than
        // attached with an empty (permanently no-op) percentage.
        $this->src()->table('predio_tipos')->insert(['id' => 1, 'nombre' => 'Urbano', 'codigo' => 'URB', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('destino_economicos')->insert(['id' => 1, 'nombre' => 'Residencial', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('unidad_monetarias')->insert(['id' => 1, 'nombre' => 'UVT', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('vigencia_unidad_monetarias')->insert(['id' => 1, 'valor' => 47065, 'vigencia' => 2026, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('rango_avaluos')->insert(['id' => 1, 'desde' => 0, 'hasta' => 1_000_000_000, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('interes')->insert(['id' => 1, 'vigencia' => 2026, 'mes' => 1, 'moratorio' => 36.6, 'corriente' => 20.0, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('users')->insert(['id' => 1, 'username' => 'admin', 'name' => 'Administrador', 'password' => 'hashed', 'created_at' => now(), 'updated_at' => now()]);

        $this->src()->table('estatutos')->insert([
            'id' => 1, 'nombre' => 'Estatuto 2026',
            'vigencia_desde' => 2026, 'vigencia_hasta' => 2026,
            'recibo_caja' => 5000, 'descuento_incentivo_deuda' => 1, 'inicio_anio' => 1, 'redondeo_miles' => 0,
            'min_predial' => null,
            'bomberil' => 0, 'bomberil_tasa' => null, 'bomberil_tarifa' => 0, 'min_bomberil' => null,
            'intereses_bomberil' => 0, 'desc_intereses_bomberil' => null, 'bomberil_predial' => 0,
            'norma_bomberil' => 0, 'norma_bomberil_tasa' => null,
            'ambiental' => 0, 'ambiental_tasa' => null, 'ambiental_tarifa' => 0, 'ambiental_predial' => 0,
            'desc_intereses_ambiental' => null, 'norma_ambiental' => 0, 'norma_ambiental_tasa' => null,
            'alumbrado' => 0, 'alumbrado_tasa' => null, 'alumbrado_tarifa' => 0,
            'norma_predial' => 0, 'norma_predial_tasa' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('predio_estratos')->insert(['id' => 1, 'estrato' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('codigo_destino_economicos')->insert(['id' => 1, 'codigo' => 'R', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('estratificacions')->insert([
            'id' => 1, 'vigencia' => 2026,
            'predio_tipo_id' => 1, 'destino_economico_id' => 1,
            'tarifa_type' => 'App\\Models\\Tesoreria\\PredioEstrato',
            'tarifa_id' => 1, 'tasa' => 5.5,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(0, DB::table('property_tax_concept_caps')->whereIn('type', ['law44_of_1990', 'law1995_of_2019'])->count());
    }

    public function test_historical_property_detail_migrates_without_rate_id_when_no_rate_setting_matches(): void
    {
        // No estratificacions row at all → no real property rate_setting exists for this
        // year, and findOrCreateImpliedRateSetting() was removed — the detail must still
        // migrate (its value/interest are already-resolved absolute amounts from v0.1)
        // but with rate_id left null instead of a fabricated placeholder rate setting.
        $this->src()->table('predio_tipos')->insert(['id' => 1, 'nombre' => 'Urbano', 'codigo' => 'URB', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('destino_economicos')->insert(['id' => 1, 'nombre' => 'Residencial', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('unidad_monetarias')->insert(['id' => 1, 'nombre' => 'UVT', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('vigencia_unidad_monetarias')->insert(['id' => 1, 'valor' => 47065, 'vigencia' => 2026, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('rango_avaluos')->insert(['id' => 1, 'desde' => 0, 'hasta' => 1_000_000_000, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('interes')->insert(['id' => 1, 'vigencia' => 2026, 'mes' => 1, 'moratorio' => 36.6, 'corriente' => 20.0, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('users')->insert(['id' => 1, 'username' => 'admin', 'name' => 'Administrador', 'password' => 'hashed', 'created_at' => now(), 'updated_at' => now()]);

        $this->src()->table('estatutos')->insert([
            'id' => 1, 'nombre' => 'Estatuto 2026',
            'vigencia_desde' => 2026, 'vigencia_hasta' => 2026,
            'recibo_caja' => 5000, 'descuento_incentivo_deuda' => 1, 'inicio_anio' => 1, 'redondeo_miles' => 0,
            'min_predial' => null,
            'bomberil' => 0, 'bomberil_tasa' => null, 'bomberil_tarifa' => 0, 'min_bomberil' => null,
            'intereses_bomberil' => 0, 'desc_intereses_bomberil' => null, 'bomberil_predial' => 0,
            'norma_bomberil' => 0, 'norma_bomberil_tasa' => null,
            'ambiental' => 0, 'ambiental_tasa' => null, 'ambiental_tarifa' => 0, 'ambiental_predial' => 0,
            'desc_intereses_ambiental' => null, 'norma_ambiental' => 0, 'norma_ambiental_tasa' => null,
            'alumbrado' => 0, 'alumbrado_tasa' => null, 'alumbrado_tarifa' => 0,
            'norma_predial' => 0, 'norma_predial_tasa' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('predio_estratos')->insert(['id' => 1, 'estrato' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('codigo_destino_economicos')->insert(['id' => 1, 'codigo' => 'R', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        // Intentionally no estratificacions row for this year/destino/predio_tipo.

        $this->src()->table('predios')->insert([
            'id' => 1, 'codigo_catastro' => '01-02-0003-0000-000',
            'cancelado' => 0, 'main_propietario' => 1,
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('predio_informacions')->insert($this->makePredioInformacion());
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2026,
            'valor_avaluo' => 100_000_000, 'tasa_por_mil' => 5.5, 'pagado' => 0, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('predio_propietarios')->insert([
            'id' => 1, 'predio_id' => 1, 'nombre_propietario' => 'Juan Pérez',
            'tipo_documento' => 'CC', 'documento' => '12345678', 'orden' => 1,
            'vigencia_anio' => 2026, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('factura_predials')->insert([
            'id' => 1,
            'data' => json_encode([
                'liquidacion' => [
                    'predio_id' => 1,
                    'total_liquidacion' => 300000,
                    'vigencias' => [[
                        'vigencia' => '2026',
                        'avaluo_id' => 1,
                        'predial' => 300000,
                        'predial_descuento' => 0,
                        'predial_intereses' => 0,
                        'predial_descuento_intereses' => 0,
                        'bomberil' => 0,
                        'bomberil_intereses' => 0,
                        'bomberil_descuento_intereses' => 0,
                        'ambiental' => 0,
                        'ambiental_intereses' => 0,
                        'ambiental_descuento_intereses' => 0,
                        'alumbrado' => 0,
                        'total_liquidacion' => 300000,
                        'total_intereses' => 0,
                        'descuento_intereses' => 0,
                        'dias_mora' => 0,
                    ]],
                ],
                'barcode' => ['human' => 'TEST-BAR-002'],
                'pague_hasta' => '2026-03-31T05:00:00.000000Z',
                'factura_pagada' => false,
            ]),
            'ip' => '127.0.0.1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        // The statute has its property concept, but no real (or fabricated) rate exists for this year.
        $this->assertSame(1, DB::table('property_tax_concepts')->where('type', 'property')->count());
        $this->assertSame(0, DB::table('property_tax_concept_rates')->count());

        $detail = DB::table('property_tax_assessment_details')->where('type', 'property')->first();
        $this->assertNotNull($detail, 'the historical predial detail must still be migrated');
        $this->assertSame('300000.00', $detail->value);
        $this->assertNull($detail->concept_rate_id);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DUE DATE RESOLVER FALLBACK
    // ═══════════════════════════════════════════════════════════════════════

    public function test_due_date_falls_back_to_resolver_when_pague_hasta_null(): void
    {
        // Seed reference data with a statute covering 2022 with interest starting in April
        $this->src()->table('predio_tipos')->insert(['id' => 1, 'nombre' => 'Urbano', 'codigo' => 'URB', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('destino_economicos')->insert(['id' => 1, 'nombre' => 'Residencial', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('unidad_monetarias')->insert(['id' => 1, 'nombre' => 'UVT', 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('vigencia_unidad_monetarias')->insert(['id' => 1, 'valor' => 38004, 'vigencia' => 2022, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('rango_avaluos')->insert(['id' => 1, 'desde' => 0, 'hasta' => 1_000_000_000, 'unidad_monetaria_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('interes')->insert(['id' => 1, 'vigencia' => 2022, 'mes' => 1, 'moratorio' => 24.0, 'corriente' => 12.0, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('descuentos')->insert(['id' => 1, 'porcentaje' => 10, 'hasta' => 3, 'es_nacional' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('users')->insert(['id' => 1, 'username' => 'admin', 'name' => 'Administrador', 'password' => 'hashed', 'created_at' => now(), 'updated_at' => now()]);

        // Statute for 2022 with interest_start_month = 4 (April)
        $this->src()->table('estatutos')->insert([
            'id' => 1, 'nombre' => 'Estatuto 2022',
            'vigencia_desde' => 2022, 'vigencia_hasta' => 2022,
            'recibo_caja' => 5000, 'descuento_incentivo_deuda' => 0, 'inicio_anio' => 4, 'redondeo_miles' => 0,
            'bomberil' => 0, 'bomberil_tasa' => null, 'bomberil_tarifa' => 0, 'min_bomberil' => null,
            'intereses_bomberil' => 0, 'desc_intereses_bomberil' => null, 'bomberil_predial' => 0,
            'norma_bomberil' => 0, 'norma_bomberil_tasa' => null,
            'ambiental' => 0, 'ambiental_tasa' => null, 'ambiental_tarifa' => 0, 'ambiental_predial' => 0,
            'desc_intereses_ambiental' => null, 'norma_ambiental' => 0, 'norma_ambiental_tasa' => null,
            'alumbrado' => 0, 'alumbrado_tasa' => null, 'alumbrado_tarifa' => 0,
            'norma_predial' => 0, 'norma_predial_tasa' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->src()->table('predio_estratos')->insert(['id' => 1, 'estrato' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->src()->table('codigo_destino_economicos')->insert(['id' => 1, 'codigo' => 'R', 'destino_economico_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->src()->table('estratificacions')->insert([
            'id' => 1, 'vigencia' => 2022,
            'predio_tipo_id' => 1, 'destino_economico_id' => 1,
            'tarifa_type' => 'App\\Models\\Tesoreria\\PredioEstrato',
            'tarifa_id' => 1, 'tasa' => 5.0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Seed predio + avaluo for year 2022
        $this->src()->table('predios')->insert([
            'id' => 1, 'codigo_catastro' => '01-02-0002-0000-000',
            'cancelado' => 0, 'main_propietario' => 1,
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->src()->table('predio_informacions')->insert([
            'id' => 1, 'predio_id' => 1, 'predio_tipo_id' => 1,
            'predio_estrato_id' => 1, 'codigo_destino_economico_id' => 1,
            'matricula_inmobiliaria' => null,
            'direccion' => 'Calle 5 # 1-1',
            'hectareas' => 0.02, 'metros_cuadrados' => 200, 'area_construida' => 100,
            'created_at' => '2022-01-01 00:00:00', 'updated_at' => now(),
        ]);
        $this->src()->table('predio_avaluos')->insert([
            'id' => 1, 'predio_id' => 1, 'vigencia' => 2022,
            'valor_avaluo' => 80_000_000, 'pagado' => 0, 'cancelado' => 0,
            'created_at' => '2022-01-01 00:00:00', 'updated_at' => now(),
        ]);
        $this->src()->table('predio_propietarios')->insert([
            'id' => 1, 'predio_id' => 1, 'nombre_propietario' => 'María García',
            'tipo_documento' => 'CC', 'documento' => '87654321', 'orden' => 1,
            'vigencia_anio' => 2022, 'cancelado' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Invoice with pague_hasta = null (omitted from JSON)
        $this->src()->table('factura_predials')->insert([
            'id' => 1,
            'data' => json_encode([
                'liquidacion' => [
                    'predio_id' => 1,
                    'total_liquidacion' => 400000,
                    'vigencias' => [[
                        'vigencia' => '2022',
                        'avaluo_id' => 1,
                        'predial' => 400000,
                        'predial_descuento' => 0,
                        'predial_intereses' => 0,
                        'predial_descuento_intereses' => 0,
                        'bomberil' => 0,
                        'bomberil_intereses' => 0,
                        'bomberil_descuento_intereses' => 0,
                        'ambiental' => 0,
                        'ambiental_intereses' => 0,
                        'ambiental_descuento_intereses' => 0,
                        'alumbrado' => 0,
                        'total_liquidacion' => 400000,
                        'total_intereses' => 0,
                        'descuento_intereses' => 0,
                        'dias_mora' => 0,
                    ]],
                ],
                'barcode' => ['human' => 'TEST-BAR-2022'],
                'factura_pagada' => false,
                // pague_hasta intentionally omitted
            ]),
            'ip' => '127.0.0.1', 'created_at' => '2022-01-15 00:00:00', 'updated_at' => now(),
        ]);

        $this->artisan('migrate:dfu', $this->commandOptions())->assertExitCode(0);

        $invoice = DB::table('property_tax_invoices')->where('consecutive', 1)->first();
        $this->assertNotNull($invoice);
        $this->assertNotNull($invoice->due_date, 'due_date should be resolver-computed when pague_hasta is null');

        // Resolver: min(fiscalYears)=2022 < now->year=2026 → prior debt path: due = end of today
        // in the user timezone, stored in UTC (which can already be tomorrow's date).
        $expected = now()->setTimezone(config('app.user_timezone'))->endOfDay()->utc()->toDateString();
        $this->assertSame($expected, substr($invoice->due_date, 0, 10));
    }
}

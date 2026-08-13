<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Renames RateSetting/RateFilter/RateCap to Concept/ConceptRateFilter/ConceptCap,
 * extracts the time-windowed value/period columns of RateSetting into a new
 * one-to-many `property_tax_concept_rates` table, and un-polymorphs the
 * shared `property_tax_rate_modifiers` pivot into two plain pivots — since
 * caps stay scoped to Concept but filters move to be scoped to ConceptRate.
 *
 * All existing data is preserved: table/column renames keep row ids intact,
 * and the value/period columns and modifier-pivot rows are copied into their
 * new homes before the old columns/table are dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Drop FKs that would otherwise reference tables/columns about to be renamed.
        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->dropForeign(['rate_id']);
        });

        Schema::table('property_tax_rate_modifiers', function (Blueprint $table) {
            $table->dropForeign(['rate_id']);
        });

        Schema::rename('property_tax_rate_settings', 'property_tax_concepts');
        Schema::rename('property_tax_rate_filters', 'property_tax_concept_rate_filters');
        Schema::rename('property_tax_rate_caps', 'property_tax_concept_caps');

        Schema::table('property_tax_concepts', function (Blueprint $table) {
            $table->renameColumn('parent_rate_id', 'parent_concept_id');
            $table->renameColumn('parent_rate_type', 'parent_concept_type');
        });

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->renameColumn('rate_id', 'concept_id');
        });

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->foreign('concept_id')->references('id')->on('property_tax_concepts')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('property_tax_concept_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 8, 2);
            $table->decimal('divisor', 8, 2)->nullable();
            $table->year('applies_from_year');
            $table->year('applies_to_year')->nullable();
            $table->smallInteger('applies_from_month');
            $table->smallInteger('applies_to_month')->nullable();
            $table->foreignId('concept_id')->constrained('property_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::table('property_tax_concepts')
            ->orderBy('id')
            ->select(['id', 'value', 'divisor', 'applies_from_year', 'applies_to_year', 'applies_from_month', 'applies_to_month', 'created_at', 'updated_at'])
            ->chunkById(500, function ($rows) {
                $rowsToInsert = $rows->map(fn ($row) => [
                    'value' => $row->value,
                    'divisor' => $row->divisor,
                    'applies_from_year' => $row->applies_from_year,
                    'applies_to_year' => $row->applies_to_year,
                    'applies_from_month' => $row->applies_from_month,
                    'applies_to_month' => $row->applies_to_month,
                    'concept_id' => $row->id,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ])->all();

                if ($rowsToInsert !== []) {
                    DB::table('property_tax_concept_rates')->insert($rowsToInsert);
                }
            });

        Schema::table('property_tax_concepts', function (Blueprint $table) {
            $table->dropColumn([
                'value',
                'divisor',
                'applies_from_year',
                'applies_to_year',
                'applies_from_month',
                'applies_to_month',
            ]);
        });

        Schema::create('property_tax_concept_applied_caps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_id')->constrained('property_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('concept_cap_id')->constrained('property_tax_concept_caps')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_rate_applied_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_rate_id')
                ->constrained('property_tax_concept_rates')
                ->name('concept_rate_applied_filters_rate_id_foreign')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('concept_rate_filter_id')
                ->constrained('property_tax_concept_rate_filters')
                ->name('concept_rate_applied_filters_filter_id_foreign')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        // Migrate the old polymorphic pivot into the two new plain pivots.
        // Caps stay keyed by the Concept's own id; filters now key off the
        // single ConceptRate row just created for that Concept above.
        DB::table('property_tax_rate_modifiers')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                $capRows = [];
                $filterRows = [];

                foreach ($rows as $row) {
                    if ($row->modifier_type === 'App\\Private\\Models\\Treasury\\PropertyTax\\RateCap') {
                        $capRows[] = [
                            'concept_id' => $row->rate_id,
                            'concept_cap_id' => $row->modifier_id,
                            'created_at' => $row->created_at,
                            'updated_at' => $row->updated_at,
                        ];
                    } elseif ($row->modifier_type === 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter') {
                        $conceptRateId = DB::table('property_tax_concept_rates')
                            ->where('concept_id', $row->rate_id)
                            ->value('id');

                        if ($conceptRateId !== null) {
                            $filterRows[] = [
                                'concept_rate_id' => $conceptRateId,
                                'concept_rate_filter_id' => $row->modifier_id,
                                'created_at' => $row->created_at,
                                'updated_at' => $row->updated_at,
                            ];
                        }
                    }
                }

                if ($capRows !== []) {
                    DB::table('property_tax_concept_applied_caps')->insert($capRows);
                }

                if ($filterRows !== []) {
                    DB::table('property_tax_concept_rate_applied_filters')->insert($filterRows);
                }
            });

        Schema::dropIfExists('property_tax_rate_modifiers');
    }

    /**
     * Best-effort, lossy rollback. Once a Concept legitimately owns more than
     * one ConceptRate (or a ConceptRate owns more than one filter set shared
     * across periods), the old single-row-per-concept shape can't be fully
     * reconstructed — we keep only the earliest ConceptRate per Concept and
     * log a warning for any Concept left without one to backfill from.
     */
    public function down(): void
    {
        Schema::create('property_tax_rate_modifiers', function (Blueprint $table) {
            $table->id();
            $table->morphs('modifier');
            $table->foreignId('rate_id')->constrained('property_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::table('property_tax_concept_applied_caps')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                $modifierRows = $rows->map(fn ($row) => [
                    'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateCap',
                    'modifier_id' => $row->concept_cap_id,
                    'rate_id' => $row->concept_id,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ])->all();

                if ($modifierRows !== []) {
                    DB::table('property_tax_rate_modifiers')->insert($modifierRows);
                }
            });

        DB::table('property_tax_concept_rate_applied_filters')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $conceptId = DB::table('property_tax_concept_rates')
                        ->where('id', $row->concept_rate_id)
                        ->value('concept_id');

                    if ($conceptId === null) {
                        continue;
                    }

                    DB::table('property_tax_rate_modifiers')->insert([
                        'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter',
                        'modifier_id' => $row->concept_rate_filter_id,
                        'rate_id' => $conceptId,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            });

        Schema::dropIfExists('property_tax_concept_rate_applied_filters');
        Schema::dropIfExists('property_tax_concept_applied_caps');

        Schema::table('property_tax_concepts', function (Blueprint $table) {
            $table->decimal('value', 8, 2)->nullable()->after('type');
            $table->decimal('divisor', 8, 2)->nullable()->after('min_value');
            $table->year('applies_from_year')->nullable()->after('divisor');
            $table->year('applies_to_year')->nullable()->after('applies_from_year');
            $table->smallInteger('applies_from_month')->nullable()->after('applies_to_year');
            $table->smallInteger('applies_to_month')->nullable()->after('applies_from_month');
        });

        DB::table('property_tax_concepts')
            ->orderBy('id')
            ->chunkById(500, function ($concepts) {
                foreach ($concepts as $concept) {
                    $rate = DB::table('property_tax_concept_rates')
                        ->where('concept_id', $concept->id)
                        ->orderBy('applies_from_year')
                        ->orderBy('created_at')
                        ->orderBy('id')
                        ->first();

                    if ($rate === null) {
                        Log::warning("Migration rollback: Concept #{$concept->id} has no ConceptRate to backfill value columns from.");

                        continue;
                    }

                    DB::table('property_tax_concepts')->where('id', $concept->id)->update([
                        'value' => $rate->value,
                        'divisor' => $rate->divisor,
                        'applies_from_year' => $rate->applies_from_year,
                        'applies_to_year' => $rate->applies_to_year,
                        'applies_from_month' => $rate->applies_from_month,
                        'applies_to_month' => $rate->applies_to_month,
                    ]);
                }
            });

        Schema::dropIfExists('property_tax_concept_rates');

        Schema::table('property_tax_concepts', function (Blueprint $table) {
            $table->decimal('value', 8, 2)->nullable(false)->change();
            $table->year('applies_from_year')->nullable(false)->change();
            $table->smallInteger('applies_from_month')->nullable(false)->change();
        });

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->dropForeign(['concept_id']);
            $table->renameColumn('concept_id', 'rate_id');
        });

        Schema::table('property_tax_concepts', function (Blueprint $table) {
            $table->renameColumn('parent_concept_id', 'parent_rate_id');
            $table->renameColumn('parent_concept_type', 'parent_rate_type');
        });

        Schema::rename('property_tax_concepts', 'property_tax_rate_settings');
        Schema::rename('property_tax_concept_rate_filters', 'property_tax_rate_filters');
        Schema::rename('property_tax_concept_caps', 'property_tax_rate_caps');

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->foreign('rate_id')->references('id')->on('property_tax_rate_settings')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::table('property_tax_rate_modifiers', function (Blueprint $table) {
            $table->dropForeign(['rate_id']);
            $table->foreign('rate_id')->references('id')->on('property_tax_rate_settings')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }
};

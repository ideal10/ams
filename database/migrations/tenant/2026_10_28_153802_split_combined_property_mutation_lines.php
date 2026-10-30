<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Property mutation lines used to have a combined `cancel_inscribe` operation,
 * since replaced by a separate `cancel` line and `inscribe` line for the same
 * cadastral code and fiscal year. Splits any combined line saved before that
 * change: the line becomes the `inscribe` one and a `cancel` line is added just
 * before it, taking over the line's `cancelled` effects so an applied mutation
 * still shows and annuls what it cancelled. Drafts lose their stored validation
 * and must be validated again. A no-op when there are no combined lines.
 *
 * Plain queries on purpose: the models no longer accept the old operation.
 */
return new class extends Migration
{
    public function up(): void
    {
        $combinedLines = DB::table('property_mutation_lines')->where('operation', 'cancel_inscribe')->get();

        if ($combinedLines->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($combinedLines): void {
            foreach ($combinedLines as $line) {
                $cancelLineId = (string) Str::ulid();

                DB::table('property_mutation_lines')->insert([
                    'id' => $cancelLineId,
                    'mutation_id' => $line->mutation_id,
                    'position' => $line->position,
                    'operation' => 'cancel',
                    'cadastral_code' => $line->cadastral_code,
                    'fiscal_year' => $line->fiscal_year,
                    'property_id' => $line->property_id,
                    'expected_record_id' => $line->expected_record_id,
                    'expected_record_updated_at' => $line->expected_record_updated_at,
                    'created_at' => $line->created_at,
                    'updated_at' => now(),
                ]);

                DB::table('property_mutation_lines')->where('id', $line->id)->update([
                    'operation' => 'inscribe',
                    'updated_at' => now(),
                ]);

                DB::table('property_mutation_effects')
                    ->where('line_id', $line->id)
                    ->where('action', 'cancelled')
                    ->update(['line_id' => $cancelLineId]);
            }

            $mutationIds = $combinedLines->pluck('mutation_id')->unique();

            foreach ($mutationIds as $mutationId) {
                // Renumber so each new cancel line sits right before its inscribe line.
                DB::table('property_mutation_lines')
                    ->where('mutation_id', $mutationId)
                    ->orderBy('position')
                    ->orderByRaw("operation = 'cancel' desc")
                    ->orderBy('id')
                    ->pluck('id')
                    ->each(fn (string $id, int $index) => DB::table('property_mutation_lines')
                        ->where('id', $id)
                        ->update(['position' => $index + 1]));
            }

            $draftIds = DB::table('property_mutations')
                ->whereIn('id', $mutationIds)
                ->where('status', 'draft')
                ->pluck('id');

            DB::table('property_mutation_issues')->whereIn('mutation_id', $draftIds)->delete();
            DB::table('property_mutations')->whereIn('id', $draftIds)->update(['validated_at' => null]);
        });
    }

    /**
     * Not reversible: the combined operation no longer exists in the code.
     */
    public function down(): void {}
};

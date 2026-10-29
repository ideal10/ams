<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per-mille rate an Inscribe line gives its new property record, entered
 * by staff (prefilled from the current record). Null leaves the record without
 * one, so the calculation resolves the rate from the configured concept rates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_mutation_lines', function (Blueprint $table) {
            $table->decimal('rate_per_mille', 10, 4)->nullable()->after('stratum');
        });
    }

    public function down(): void
    {
        Schema::table('property_mutation_lines', function (Blueprint $table) {
            $table->dropColumn('rate_per_mille');
        });
    }
};

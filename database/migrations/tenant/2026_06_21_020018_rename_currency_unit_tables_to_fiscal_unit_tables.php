<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('currency_units')) {
            Schema::rename('currency_units', 'fiscal_units');
        }

        if (Schema::hasTable('currency_unit_values')) {
            Schema::rename('currency_unit_values', 'fiscal_unit_values');
        }

        if (Schema::hasTable('currency_unit_ranges')) {
            Schema::rename('currency_unit_ranges', 'fiscal_unit_ranges');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('fiscal_units')) {
            Schema::rename('fiscal_units', 'currency_units');
        }

        if (Schema::hasTable('fiscal_unit_values')) {
            Schema::rename('fiscal_unit_values', 'currency_unit_values');
        }

        if (Schema::hasTable('fiscal_unit_ranges')) {
            Schema::rename('fiscal_unit_ranges', 'currency_unit_ranges');
        }
    }
};

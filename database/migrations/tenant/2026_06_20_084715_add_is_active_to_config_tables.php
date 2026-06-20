<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrates config/settings resources from SoftDeletes to is_active boolean lifecycle.
 * Existing trashed records (deleted_at IS NOT NULL) are converted to is_active = false.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $configTables = [
        'currency_units',
        'currency_unit_ranges',
        'currency_unit_values',
        'interest_rates',
        'property_types',
        'property_tax_statutes',
        'property_tax_rate_settings',
        'property_tax_interest_discounts',
        'property_tax_incentive_discounts',
    ];

    public function up(): void
    {
        foreach ($this->configTables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->boolean('is_active')->default(true)->after('id');
            });

            DB::table($table)
                ->whereNotNull('deleted_at')
                ->update(['is_active' => false]);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropSoftDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->configTables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->softDeletes();
            });

            DB::table($table)
                ->where('is_active', false)
                ->update(['deleted_at' => now()]);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('is_active');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds is_active boolean to config/settings tables alongside existing soft deletes.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $configTables = [
        'fiscal_units',
        'fiscal_unit_ranges',
        'fiscal_unit_values',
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

        }
    }

    public function down(): void
    {
        foreach ($this->configTables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('is_active');
            });
        }
    }
};

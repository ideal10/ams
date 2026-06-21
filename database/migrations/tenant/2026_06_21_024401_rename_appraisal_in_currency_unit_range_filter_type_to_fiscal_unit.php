<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('property_tax_rate_filters')
            ->where('type', 'appraisal_in_currency_unit_range')
            ->update(['type' => 'appraisal_in_fiscal_unit_range']);
    }

    public function down(): void
    {
        DB::table('property_tax_rate_filters')
            ->where('type', 'appraisal_in_fiscal_unit_range')
            ->update(['type' => 'appraisal_in_currency_unit_range']);
    }
};

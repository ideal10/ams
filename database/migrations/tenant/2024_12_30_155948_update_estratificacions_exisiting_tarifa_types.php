<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('estratificacions')
            ->where('tarifa_type', '\\App\\Models\\RangoAvaluo')
            ->update(['tarifa_type' => '\\App\\Models\\Tesoreria\\RangoAvaluo']);

        DB::table('estratificacions')
            ->where('tarifa_type', '\\App\\Models\\PredioEstrato')
            ->update(['tarifa_type' => '\\App\\Models\\Tesoreria\\PredioEstrato']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('estratificacions')
            ->where('tarifa_type', '\\App\\Models\\Tesoreria\\RangoAvaluo')
            ->update(['tarifa_type' => '\\App\\Models\\RangoAvaluo']);

        DB::table('estratificacions')
            ->where('tarifa_type', '\\App\\Models\\Tesoreria\\PredioEstrato')
            ->update(['tarifa_type' => '\\App\\Models\\PredioEstrato']);
    }
};

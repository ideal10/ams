<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->decimal('gross_value', 29, 2)->nullable()->after('value');
            $table->decimal('net_value', 29, 2)->nullable()->after('gross_value');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->dropColumn(['gross_value', 'net_value']);
        });
    }
};

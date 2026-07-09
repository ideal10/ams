<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_records', function (Blueprint $table) {
            $table->decimal('rate_per_mille', 10, 4)->nullable()->after('built_area');
        });

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->dropForeign(['rate_id']);
            $table->unsignedBigInteger('rate_id')->nullable()->change();
            $table->foreign('rate_id')->references('id')->on('property_tax_rate_settings')->cascadeOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('property_records', function (Blueprint $table) {
            $table->dropColumn('rate_per_mille');
        });

        Schema::table('property_tax_assessment_details', function (Blueprint $table) {
            $table->dropForeign(['rate_id']);
            $table->unsignedBigInteger('rate_id')->nullable(false)->change();
            $table->foreignId('rate_id')->constrained('property_tax_rate_settings')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.1 never had a due date offset, and no screen or import ever set it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->dropColumn('due_date_offset');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->smallInteger('due_date_offset')->nullable()->after('interest_start_month');
        });
    }
};

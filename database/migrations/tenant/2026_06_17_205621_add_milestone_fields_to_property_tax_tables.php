<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_rate_caps', function (Blueprint $table) {
            $table->smallInteger('priority')->default(100)->after('values');
        });

        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->smallInteger('due_date_offset')->nullable()->after('interest_start_month');
        });

        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->decimal('administrative_charge', 10, 2)->nullable()->after('amount');
        });

        Schema::table('property_tax_account_statements', function (Blueprint $table) {
            $table->decimal('administrative_charge', 10, 2)->nullable()->after('years');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_rate_caps', function (Blueprint $table) {
            $table->dropColumn('priority');
        });

        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->dropColumn('due_date_offset');
        });

        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->dropColumn('administrative_charge');
        });

        Schema::table('property_tax_account_statements', function (Blueprint $table) {
            $table->dropColumn('administrative_charge');
        });
    }
};

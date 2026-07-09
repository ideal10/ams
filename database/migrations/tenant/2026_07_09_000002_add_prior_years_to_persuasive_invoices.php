<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->decimal('prior_years_amount', 29, 2)->nullable()->after('administrative_charge');
            $table->integer('prior_years_from')->nullable()->after('prior_years_amount');
            $table->integer('prior_years_to')->nullable()->after('prior_years_from');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->dropColumn(['prior_years_amount', 'prior_years_from', 'prior_years_to']);
        });
    }
};

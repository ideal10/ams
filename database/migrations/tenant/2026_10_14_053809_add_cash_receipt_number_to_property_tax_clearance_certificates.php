<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_clearance_certificates', function (Blueprint $table) {
            $table->string('cash_receipt_number', 50)->nullable()->index()->after('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_clearance_certificates', function (Blueprint $table) {
            $table->dropIndex(['cash_receipt_number']);
            $table->dropColumn('cash_receipt_number');
        });
    }
};

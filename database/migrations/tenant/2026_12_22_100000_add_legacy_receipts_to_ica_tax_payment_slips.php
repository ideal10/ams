<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financiero's ICA cash receipts become paid ICA payment slips when
 * `dfu:ica-tax` imports them. They keep their receipt id and take no slip
 * number: slip numbers are AMS's own, above every imported declaration
 * number, and an old receipt must not use one up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ica_tax_payment_slips', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->nullable()->change();
            $table->unsignedBigInteger('legacy_receipt_id')->nullable()->unique()->after('number');
        });
    }

    public function down(): void
    {
        Schema::table('ica_tax_payment_slips', function (Blueprint $table) {
            $table->dropUnique(['legacy_receipt_id']);
            $table->dropColumn('legacy_receipt_id');
        });
    }
};

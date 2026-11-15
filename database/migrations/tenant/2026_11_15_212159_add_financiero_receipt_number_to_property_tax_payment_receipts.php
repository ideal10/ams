<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Financiero cash receipt (`tesoreciboscaja.id_recibos`) a payment receipt
 * was recorded from, so either side can find the other's record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_payment_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('financiero_receipt_number')->nullable()->after('amount');
            $table->index('financiero_receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_payment_receipts', function (Blueprint $table) {
            $table->dropIndex(['financiero_receipt_number']);
            $table->dropColumn('financiero_receipt_number');
        });
    }
};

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
        Schema::table('property_tax_agreement_payments', function (Blueprint $table) {
            $table->string('payment_method', 10)->nullable()->after('amount');
            $table->string('bank_account')->nullable()->after('payment_method');
            $table->date('paid_on')->nullable()->after('bank_account');
            $table->string('concept')->nullable()->after('paid_on');
            // Fiscal years this payment brought to fully covered; Financiero books a receipt for each.
            $table->json('settled_years')->nullable()->after('concept');
            $table->json('financiero_receipt_ids')->nullable()->after('settled_years');
            $table->timestamp('financiero_synced_at')->nullable()->after('financiero_receipt_ids');
            $table->text('financiero_sync_error')->nullable()->after('financiero_synced_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('property_tax_agreement_payments', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method',
                'bank_account',
                'paid_on',
                'concept',
                'settled_years',
                'financiero_receipt_ids',
                'financiero_synced_at',
                'financiero_sync_error',
            ]);
        });
    }
};

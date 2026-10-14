<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ica_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('financiero_liquidation_id');
            $table->string('taxpayer_identification');
            $table->year('fiscal_year');
            $table->unsignedSmallInteger('installment');
            $table->unsignedSmallInteger('installments');
            $table->decimal('amount', 29, 2);
            $table->json('snapshot')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('financiero_receipt_id')->nullable();
            $table->timestamps();

            $table->unique(['financiero_liquidation_id', 'installment']);
            $table->index('taxpayer_identification');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ica_payments');
    }
};

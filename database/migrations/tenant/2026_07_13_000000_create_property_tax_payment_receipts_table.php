<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_payment_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->integer('consecutive');
            $table->ulidMorphs('payable');
            $table->decimal('amount', 29, 2);
            $table->string('ip')->nullable();
            $table->ulid('private_user_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->foreign('private_user_id')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_payment_receipts');
    }
};

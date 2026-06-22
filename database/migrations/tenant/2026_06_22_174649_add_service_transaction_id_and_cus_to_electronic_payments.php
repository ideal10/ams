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
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('service_transaction_id')->nullable();
            $table->string('cus')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->dropColumn(['service_transaction_id', 'cus']);
        });
    }
};

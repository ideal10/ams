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
            $table->string('redirect_url')->nullable()->after('status');
            $table->string('payment_url')->nullable()->after('redirect_url');
        });
    }

    public function down(): void
    {
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->dropColumn(['redirect_url', 'payment_url']);
        });
    }
};

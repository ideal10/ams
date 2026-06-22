<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Map legacy status strings to TransactionStatus enum values
        DB::table('electronic_payments')->where('status', 'pending')->update(['status' => 'processing']);
        DB::table('electronic_payments')->where('status', 'paid')->update(['status' => 'succeeded']);
        DB::table('electronic_payments')->where('status', 'failed')->update(['status' => 'error']);

        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('status')->default('created')->change();
        });
    }

    public function down(): void
    {
        DB::table('electronic_payments')->where('status', 'processing')->update(['status' => 'pending']);
        DB::table('electronic_payments')->where('status', 'succeeded')->update(['status' => 'paid']);
        DB::table('electronic_payments')->where('status', 'error')->update(['status' => 'failed']);

        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('status')->default('pending')->change();
        });
    }
};

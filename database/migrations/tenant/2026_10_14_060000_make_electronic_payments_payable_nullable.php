<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An eCollect ERP Agent notification is kept as an electronic payment even
 * when it is rejected, and a rejected one may not match any payable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('payable_type')->nullable()->change();
            $table->char('payable_id', 26)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('electronic_payments')->whereNull('payable_id')->delete();

        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('payable_type')->nullable(false)->change();
            $table->char('payable_id', 26)->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predial_transactions', function (Blueprint $table) {
            $table->dropPrimary('uuid');

            $table->id('id')->first();

            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('predial_transactions', function (Blueprint $table) {
            $table->dropPrimary('id');
            $table->dropColumn('id');

            $table->dropUnique('uuid');
            $table->primary('uuid');
        });
    }
};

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
        Schema::table('prescripcions', function (Blueprint $table) {
            $table->dropForeign('prescripcions_factura_predial_id_foreign');
            $table->dropColumn('factura_predial_id');
            $table->text('data')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prescripcions', function (Blueprint $table) {
            $table->bigInteger('factura_predial_id')->unsigned()->nullable();
            $table->dropColumn('data');
        });
    }
};

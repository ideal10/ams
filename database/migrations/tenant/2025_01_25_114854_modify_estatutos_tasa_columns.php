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
        Schema::table('estatutos', function (Blueprint $table) {
            $table->double('norma_predial_tasa')->nullable()->change();
            $table->double('min_predial')->nullable()->change();
            $table->double('bomberil_tasa')->nullable()->change();
            $table->double('ambiental_tasa')->nullable()->change();
            $table->double('alumbrado_tasa')->nullable()->change();
            $table->double('min_bomberil')->nullable()->change();
            $table->double('desc_intereses_bomberil')->nullable()->change();
            $table->double('desc_intereses_ambiental')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('estatutos', function (Blueprint $table) {
            $table->integer('norma_predial_tasa')->nullable()->change();
            $table->integer('min_predial')->nullable()->change();
            $table->integer('bomberil_tasa')->nullable()->change();
            $table->integer('ambiental_tasa')->nullable()->change();
            $table->integer('alumbrado_tasa')->nullable()->change();
            $table->integer('min_bomberil')->nullable()->change();
            $table->integer('desc_intereses_bomberil')->nullable()->change();
            $table->integer('desc_intereses_ambiental')->nullable()->change();
        });
    }
};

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
            $table->double('norma_predial_tasa')->change();
            $table->double('min_predial')->change();
            $table->double('bomberil_tasa')->change();
            $table->double('ambiental_tasa')->change();
            $table->double('alumbrado_tasa')->change();
            $table->double('min_bomberil')->change();
            $table->double('desc_intereses_bomberil')->change();
            $table->double('desc_intereses_ambiental')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('estatutos', function (Blueprint $table) {
            $table->integer('norma_predial_tasa')->change();
            $table->integer('min_predial')->change();
            $table->integer('bomberil_tasa')->change();
            $table->integer('ambiental_tasa')->change();
            $table->integer('alumbrado_tasa')->change();
            $table->integer('min_bomberil')->change();
            $table->integer('desc_intereses_bomberil')->change();
            $table->integer('desc_intereses_ambiental')->change();
        });
    }
};

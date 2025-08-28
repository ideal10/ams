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
            $table->boolean('norma_bomberil')->default(false);
            $table->decimal('norma_bomberil_tasa', 5, 2)->default(100);
            $table->boolean('intereses_bomberil')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('estatutos', function (Blueprint $table) {
            $table->dropColumn(['norma_bomberil', 'norma_bomberil_tasa', 'intereses_bomberil']);
        });
    }
};

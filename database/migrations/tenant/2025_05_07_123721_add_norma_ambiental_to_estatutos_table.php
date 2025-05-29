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
            // Campo booleano para activar/desactivar la norma ambiental
            $table->boolean('norma_ambiental')->default(false)
                ->comment('Indica si aplica norma de límite de aumento al impuesto ambiental');
            
            // Tasa máxima de aumento anual (porcentaje)
            $table->decimal('norma_ambiental_tasa', 5, 2)->default(100)
                ->comment('Tasa máxima de aumento anual para el impuesto ambiental (porcentaje)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('estatutos', function (Blueprint $table) {
            Schema::table('estatutos', function (Blueprint $table) {
                $table->dropColumn(['norma_ambiental', 'norma_ambiental_tasa']);
            });
        });
    }
};

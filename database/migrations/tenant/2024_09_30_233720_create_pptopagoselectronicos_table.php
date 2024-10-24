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
        Schema::create('pptopagoselectronicos', function (Blueprint $table) {
            $table->id();
            $table->string('cuenta');
            $table->integer('idrecibo');
            $table->double('valor', 16, 2);
            $table->integer('vigencia');
            $table->string('tipo');
            $table->string('ingreso');
            $table->string('fuente');
            $table->string('seccion_presupuestal');
            $table->string('medio_pago');
            $table->string('vigencia_gasto');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(table: 'pptopagoselectronicos');
    }
};

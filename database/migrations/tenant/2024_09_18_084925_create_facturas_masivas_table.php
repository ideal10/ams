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
        Schema::create('facturas_masivas', function (Blueprint $table) {
            $table->id();
            $table->integer('resolucion');
            $table->integer('predio_id');
            $table->string('cedula_catastral', 30);
            $table->string('direccion', 100);
            $table->string('documento', 30);
            $table->string('nombre_propietario', 100)->nullable();
            $table->integer('vigencia');
            $table->double('valor_avaluo', 16, 2);
            $table->double('tasa_por_mil', 16, 2);
            $table->double('predial', 16, 2);
            $table->double('predial_descuento', 16, 2);
            $table->double('bomberil', 16, 2);
            $table->double('ambiental', 16, 2);
            $table->double('alumbrado', 16, 2);
            $table->double('predial_intereses', 16, 2);
            $table->double('predial_descuento_intereses', 16, 2);
            $table->double('bomberil_intereses', 16, 2);
            $table->double('bomberil_descuento_intereses', 16, 2);
            $table->double('ambiental_intereses', 16, 2);
            $table->double('ambiental_descuento_intereses', 16, 2);
            $table->double('descuento_intereses', 16, 2);
            $table->double('total_intereses', 16, 2);
            $table->double('total_liquidacion', 16, 2);
            $table->date('fecha_factura')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(table: 'facturas_masivas');
    }
};

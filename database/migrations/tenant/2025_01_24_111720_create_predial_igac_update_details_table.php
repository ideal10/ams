<?php

use App\Organization\Models\Tesoreria\PredialIgacUpdate;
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
        Schema::create('predial_igac_update_details', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(PredialIgacUpdate::class)->constrained()->cascadeOnDelete();
            $table->integer('line');
            $table->string('codigo_catastro')->nullable();
            $table->string('tipo_predio')->nullable();
            $table->string('orden')->nullable();
            $table->string('total')->nullable();
            $table->string('estrato')->nullable();
            $table->string('nombre_propietario')->nullable();
            $table->string('tipo_documento')->nullable();
            $table->string('documento')->nullable();
            $table->string('direccion')->nullable();
            $table->string('codigo_destino_economico')->nullable();
            $table->double('hectareas')->nullable();
            $table->double('metros_cuadrados')->nullable();
            $table->double('area_construida')->nullable();
            $table->double('valor_avaluo')->nullable();
            $table->date('vigencia')->nullable();
            $table->longText('exception')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('predial_igac_update_details');
    }
};

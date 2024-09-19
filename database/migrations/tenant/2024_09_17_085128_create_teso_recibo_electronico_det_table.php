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
        Schema::create('tesoreciboelectronico_det', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tesoreciboelectronico_id')->constrained('tesoreciboelectronico')->onDelete('cascade');
            $table->string('codigo_ingreso');
            $table->string('vigencia');
            $table->double('valor', 16, 2);
            //$table->foreignId('tesoreciboelectronico_id')->constrained('tesoreciboelectronico')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(table: 'tesoreciboelectronico_det');
    }
};

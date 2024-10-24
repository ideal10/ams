<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use App\Models\User;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tesoreciboelectronicos', function (Blueprint $table) {
            $table->id();
            $table->string('ip');
            $table->json('data');
            $table->integer('factura_id');
            $table->string('cuentabanco');
            $table->double('total', 16, 2);
            $table->enum('estado', ['S', 'N'])->default('S');
            $table->string('descripcion');
            $table->string('tercero');
            $table->foreignIdFor(User::class)->nullable()->default(null);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(table: 'tesoreciboelectronico');
    }
};

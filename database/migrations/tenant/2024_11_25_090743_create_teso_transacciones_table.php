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
        Schema::create('teso_transacciones', function (Blueprint $table) {
            $table->id();
            $table->string('UUID');
            $table->string('returnCode');
            $table->string('tokenId');
            $table->string('returnURL');
            $table->string('status');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teso_transacciones');
    }
};

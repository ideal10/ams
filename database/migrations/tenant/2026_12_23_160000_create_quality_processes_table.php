<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The processes of the entity (MIPG). AMS owns them; Financiero keeps a copy
 * in `calprocesos` for its quality documents, with the same number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_processes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('number')->unique()->comment('calprocesos.id in Financiero, which gives it');
            $table->string('name', 100);
            $table->string('classification', 2);
            $table->string('prefix', 100)->comment('Starts the code of its quality documents');
            $table->boolean('is_active')->default(true);
            // Only AMS keeps who answers for it.
            $table->unsignedInteger('dependency_code')->nullable()->comment('planacareas.codarea in Financiero');
            $table->string('dependency_name', 150)->default('');
            $table->string('owner_identification', 30)->default('');
            $table->string('owner_name', 200)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_processes');
    }
};

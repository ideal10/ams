<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_persuasive_notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('consecutive');
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 29, 2)->nullable();
            $table->json('years');
            $table->date('notice_date');
            $table->string('ip')->nullable();
            $table->char('property_id', 26);
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_persuasive_notices');
    }
};

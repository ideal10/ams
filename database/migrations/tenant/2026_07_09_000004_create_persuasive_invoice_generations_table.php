<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->nullable();
            $table->unsignedInteger('from_consecutive')->default(1);
            $table->string('state')->default('pending');
            $table->decimal('minimum_debt', 29, 2)->nullable();
            $table->decimal('maximum_debt', 29, 2)->nullable();
            $table->year('from_year')->nullable();
            $table->year('to_year')->nullable();
            $table->json('property_type_ids')->nullable();
            $table->string('folder')->nullable();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('processed_count')->default(0);
            $table->json('log_entries')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_persuasive_invoice_generations');
    }
};

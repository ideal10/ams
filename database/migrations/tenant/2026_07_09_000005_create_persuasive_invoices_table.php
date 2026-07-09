<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('persuasive_invoice_generation_id');
            $table->integer('consecutive');
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->decimal('prior_years_amount', 29, 2)->nullable();
            $table->integer('prior_years_from')->nullable();
            $table->integer('prior_years_to')->nullable();
            $table->decimal('prior_years_predial', 29, 2)->nullable();
            $table->decimal('prior_years_interest', 29, 2)->nullable();
            $table->decimal('prior_years_sobretasa', 29, 2)->nullable();
            $table->decimal('prior_years_descuento', 29, 2)->nullable();
            $table->json('years');
            $table->timestamp('due_date');
            $table->string('barcode_string')->nullable();
            $table->binary('barcode_bytes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')
                ->references('id')->on('properties')
                ->nullOnDelete()->cascadeOnUpdate();

            $table->foreign('persuasive_invoice_generation_id', 'pt_persuasive_invs_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_persuasive_invoices');
    }
};

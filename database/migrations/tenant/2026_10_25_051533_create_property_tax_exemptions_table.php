<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exoneraciones and exentos: documents that end selected fiscal years' property
 * tax debt by administrative act, authorized by an uploaded proof document. The
 * years and amounts come from their linked assessments
 * (`property_tax_assessments_documents`); `resolution_number` is only filled for
 * rows imported from the legacy Financiero tables, which carry no proof document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_exemptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind');
            $table->ulid('property_id')->nullable();
            $table->integer('consecutive');
            $table->decimal('amount', 29, 2)->nullable();
            $table->string('resolution_number')->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_filename')->nullable();
            $table->string('ip')->nullable();
            $table->ulid('created_by')->nullable();
            $table->unsignedBigInteger('financiero_voucher_number')->nullable();
            $table->timestamp('financiero_synced_at')->nullable();
            $table->text('financiero_sync_error')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['kind', 'consecutive']);
            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('created_by')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_exemptions');
    }
};

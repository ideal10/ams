<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the daily comparison found that AMS and Financiero do not say alike
 * (see `FinancieroComparison`). One open row per kind and document; the closed
 * ones stay, as its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financiero_differences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 40);
            $table->string('document_type', 40);
            $table->string('document_number', 191);
            $table->json('ams')->nullable();
            $table->json('financiero')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignUlid('posting_id')
                ->nullable()
                ->constrained('financiero_postings')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->foreignUlid('resolved_by')
                ->nullable()
                ->constrained('office_users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_seen_at']);
            $table->index(['document_type', 'document_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financiero_differences');
    }
};

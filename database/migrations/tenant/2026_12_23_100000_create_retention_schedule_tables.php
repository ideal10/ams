<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retention tables (TRD, Acuerdo AGN 001 de 2024): each version with the
 * series and subseries of every dependency and their document types. A series
 * keeps the name of its dependency because Financiero's catalogue changes and
 * an approved version must not change with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_schedules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('number')->unique();
            $table->string('name', 150);
            $table->string('approval_act', 200)->nullable();
            $table->date('approval_date')->nullable();
            $table->string('validation_act', 200)->nullable();
            $table->date('validation_date')->nullable();
            $table->string('registry_number', 100)->nullable()->comment('Registro Único de Series Documentales (RUSD)');
            $table->date('registry_date')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('retention_series', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('retention_schedule_id')->constrained('retention_schedules')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('dependency_code')->comment('planacareas.codarea in Financiero');
            $table->string('dependency_name', 150);
            $table->string('office_code', 20)->comment('The code the TRD gives the dependency');
            $table->string('series_code', 20);
            $table->string('series_name', 200);
            $table->string('subseries_code', 20)->default('');
            $table->string('subseries_name', 200)->default('');
            $table->string('support', 20);
            $table->unsignedSmallInteger('management_years');
            $table->unsignedSmallInteger('central_years');
            $table->string('disposition', 2);
            $table->text('procedure')->nullable();
            $table->timestamps();

            $table->unique(['retention_schedule_id', 'dependency_code', 'series_code', 'subseries_code'], 'retention_series_code_unique');
        });

        Schema::create('retention_document_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('retention_series_id')->constrained('retention_series')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 200);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_document_types');
        Schema::dropIfExists('retention_series');
        Schema::dropIfExists('retention_schedules');
    }
};

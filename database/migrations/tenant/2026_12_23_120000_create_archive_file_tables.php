<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The files of the archive, their documents and who else may read them. A
 * file keeps the code and the names its series, dependency and third party
 * had: the last two live in Financiero and may change there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_files', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 12)->unique()->comment('year-sequence, as people write it');
            $table->foreignUlid('retention_series_id')->constrained('retention_series')->restrictOnUpdate()->restrictOnDelete();
            $table->string('series_code', 62);
            $table->string('series_name', 403);
            $table->unsignedInteger('dependency_code')->index()->comment('planacareas.codarea in Financiero');
            $table->string('dependency_name', 150);
            $table->string('subject', 300);
            $table->string('party_identification', 50)->default('');
            $table->string('party_name', 200)->default('');
            $table->string('support', 20);
            $table->string('access_level', 20)->comment('Ley 1712 de 2014');
            $table->string('access_reason', 300)->default('');
            $table->foreignUlid('location_id')->nullable()->constrained('archive_locations')->restrictOnUpdate()->restrictOnDelete();
            $table->string('folder', 20)->default('');
            $table->string('notes', 1000)->default('');
            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->string('status', 20)->default('open');
            $table->string('stage', 20)->default('management');
            // What the table in force on the closing day gave it.
            $table->unsignedSmallInteger('management_years')->nullable();
            $table->unsignedSmallInteger('central_years')->nullable();
            $table->string('disposition', 2)->nullable();
            $table->date('management_until')->nullable();
            $table->date('central_until')->nullable();
            $table->char('index_hash', 64)->default('');
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['year', 'sequence']);
            $table->index(['status', 'stage']);
        });

        Schema::create('archive_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('archive_file_id')->constrained('archive_files')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->string('type', 200);
            $table->string('name', 300);
            $table->date('date');
            $table->string('support', 20);
            $table->unsignedInteger('folios')->default(0);
            $table->string('path', 200)->default('')->comment('In the private disk of the tenant');
            $table->string('original_name', 200)->default('');
            $table->string('mime_type', 150)->default('');
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64)->default('');
            $table->foreignUlid('registered_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->string('withdrawn_reason', 300)->default('');
            $table->timestamps();

            $table->unique(['archive_file_id', 'position']);
        });

        Schema::create('archive_file_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('archive_file_id')->constrained('archive_files')->restrictOnUpdate()->restrictOnDelete();
            $table->string('identification_number', 50)->comment('An employee of Financiero, who may not have a user yet');
            $table->string('name', 200);
            $table->foreignUlid('granted_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['archive_file_id', 'identification_number']);
            $table->index('identification_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_file_grants');
        Schema::dropIfExists('archive_documents');
        Schema::dropIfExists('archive_files');
    }
};

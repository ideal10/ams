<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The quality documents of the entity (MIPG): procedures, formats, manuals
 * and policies of its processes, with every version they had.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_document_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('number')->unique();
            $table->string('name', 100);
            $table->string('prefix', 5)->unique()->comment('Third part of the code of its documents');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quality_policies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('number')->unique();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quality_document_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('entity_code', 10)->comment('DANE code of the municipality, second part of every code');
            $table->timestamps();
        });

        Schema::create('quality_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 40)->unique();
            $table->unsignedSmallInteger('sequence')->comment('Within its process and type');
            $table->foreignUlid('quality_process_id')->nullable()->constrained('quality_processes')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('legacy_process')->nullable()->comment('calgestiondoc.proceso in Financiero, of the ones brought from there');
            $table->foreignUlid('quality_document_type_id')->constrained('quality_document_types')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('quality_policy_id')->nullable()->constrained('quality_policies')->restrictOnUpdate()->restrictOnDelete();
            $table->string('alternate_code', 50)->default('');
            $table->string('title', 200);
            $table->string('status', 20)->default('current');
            $table->date('status_on')->nullable();
            $table->string('status_reason', 500)->default('');
            $table->timestamps();
        });

        Schema::create('quality_document_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('quality_document_id')->constrained('quality_documents')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number')->comment('1, 2, 3… in the order they were added');
            $table->string('version', 10)->default('')->comment('Empty when Financiero lost it');
            $table->date('approved_on')->nullable();
            $table->boolean('is_change')->default(false)->comment('An improvement or change of the document');
            $table->text('changes')->nullable();
            $table->string('responsible_identification', 30)->default('');
            $table->string('responsible_name', 200)->default('');
            $table->string('path', 200)->nullable();
            $table->string('original_name', 200)->default('');
            $table->string('mime_type', 150)->default('');
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64)->default('');
            $table->string('legacy_file', 200)->nullable()->comment('Its file in Financiero while it has not been copied');
            $table->foreignUlid('created_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['quality_document_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_document_versions');
        Schema::dropIfExists('quality_documents');
        Schema::dropIfExists('quality_document_settings');
        Schema::dropIfExists('quality_policies');
        Schema::dropIfExists('quality_document_types');
    }
};

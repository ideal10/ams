<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Property mutations: staff-entered IGAC-style Cancela/Inscribe edits of property
 * records and owners, authorized by an uploaded proof document. A mutation is a
 * draft of lines (one cadastral code + fiscal year each) until it is validated and
 * applied; applying cancels (soft-deletes) the year's current record and owners
 * and inscribes new ones. `property_mutation_issues` keeps the last validation and
 * `property_mutation_effects` the exact rows each line touched, so an applied
 * mutation can be inspected and annulled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_mutations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->integer('consecutive')->unique();
            $table->string('status');
            $table->string('document_path')->nullable();
            $table->string('document_filename')->nullable();
            $table->string('ip')->nullable();
            $table->ulid('created_by')->nullable();
            $table->ulid('applied_by')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->ulid('annulled_by')->nullable();
            $table->timestamp('annulled_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('applied_by')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('annulled_by')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_mutation_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('mutation_id');
            $table->unsignedSmallInteger('position');
            $table->string('operation');
            $table->string('cadastral_code');
            $table->year('fiscal_year');
            $table->ulid('property_id')->nullable();
            $table->text('address')->nullable();
            $table->decimal('appraisal_value', 29, 2)->nullable();
            $table->decimal('hectares', 11, 2)->nullable();
            $table->decimal('square_meters', 11, 2)->nullable();
            $table->decimal('built_area', 11, 2)->nullable();
            $table->unsignedSmallInteger('stratum')->nullable();
            $table->unsignedBigInteger('property_type_id')->nullable();
            $table->string('economic_destination_code')->nullable();
            $table->unsignedBigInteger('economic_destination_id')->nullable();
            $table->ulid('expected_record_id')->nullable();
            $table->timestamp('expected_record_updated_at')->nullable();
            $table->timestamps();

            $table->foreign('mutation_id')->references('id')->on('property_mutations')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('property_type_id')->references('id')->on('property_types')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('economic_destination_id')->references('id')->on('property_tax_economic_destinations')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_mutation_line_owners', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('line_id');
            $table->smallInteger('order');
            $table->tinyText('name');
            $table->string('identification_type');
            $table->string('identification_number');
            $table->boolean('is_main')->default(false);
            $table->timestamps();

            $table->foreign('line_id')->references('id')->on('property_mutation_lines')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_mutation_issues', function (Blueprint $table) {
            $table->id();
            $table->ulid('mutation_id');
            $table->ulid('line_id')->nullable();
            $table->string('severity');
            $table->string('code');
            $table->text('message');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->foreign('mutation_id')->references('id')->on('property_mutations')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('line_id')->references('id')->on('property_mutation_lines')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_mutation_effects', function (Blueprint $table) {
            $table->id();
            $table->ulid('line_id');
            $table->string('action');
            $table->ulidMorphs('subject');
            $table->ulid('from_record_id')->nullable();
            $table->timestamps();

            $table->foreign('line_id')->references('id')->on('property_mutation_lines')->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_mutation_effects');
        Schema::dropIfExists('property_mutation_issues');
        Schema::dropIfExists('property_mutation_line_owners');
        Schema::dropIfExists('property_mutation_lines');
        Schema::dropIfExists('property_mutations');
    }
};

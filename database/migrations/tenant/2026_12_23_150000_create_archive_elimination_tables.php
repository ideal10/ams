<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The eliminations of files, by the steps of the Acuerdo AGN 001 de 2024,
 * art. 4.5.4, with the observations people made to the published inventory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_eliminations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 12)->unique()->comment('year-sequence, as people write it');
            $table->string('reason', 500);
            $table->string('status', 20)->default('proposed')->index();
            $table->date('published_from')->nullable();
            $table->date('published_until')->nullable()->comment('60 business days later');
            $table->string('published_at_place', 300)->default('')->comment('Its address in the website of the entity');
            $table->string('record_number', 50)->default('')->comment('Of the committee that approved it');
            $table->date('record_date')->nullable();
            $table->string('method', 300)->default('')->comment('How the paper and the files were destroyed');
            $table->string('annulment_reason', 300)->default('');
            $table->foreignUlid('proposed_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('finished_by')->nullable()->comment('Who executed it, or annulled it')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'sequence']);
        });

        Schema::create('archive_elimination_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('archive_elimination_id')->constrained('archive_eliminations')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('archive_file_id')->constrained('archive_files')->restrictOnUpdate()->restrictOnDelete();
            // Where it was when it was proposed: an eliminated file has no place.
            $table->string('box', 100)->default('');
            $table->string('folder', 20)->default('');
            $table->string('excluded_reason', 300)->default('')->comment('Why it stays in the archive after all');
            $table->timestamps();

            $table->unique(['archive_elimination_id', 'archive_file_id'], 'archive_elimination_items_file_unique');
        });

        Schema::create('archive_elimination_observations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('archive_elimination_id')->constrained('archive_eliminations', indexName: 'archive_elimination_observations_elimination_foreign')->restrictOnUpdate()->restrictOnDelete();
            $table->date('date');
            $table->string('person', 200);
            $table->string('text', 1000);
            $table->string('answer', 1000)->default('');
            $table->foreignUlid('registered_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_elimination_observations');
        Schema::dropIfExists('archive_elimination_items');
        Schema::dropIfExists('archive_eliminations');
    }
};

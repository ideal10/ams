<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The transfers of files to the central archive and to the historical one.
 * `is_accepted` is null until the archive receives the transfer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_transfers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 12)->unique()->comment('year-sequence, as people write it');
            $table->string('kind', 20);
            $table->unsignedInteger('dependency_code')->comment('planacareas.codarea in Financiero');
            $table->string('dependency_name', 150);
            $table->string('status', 20)->default('sent');
            $table->string('notes', 500)->default('');
            $table->foreignUlid('sent_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('finished_by')->nullable()->comment('Who received it, or annulled it')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->string('finishing_note', 500)->default('');
            $table->timestamps();

            $table->unique(['year', 'sequence']);
            $table->index(['dependency_code', 'status']);
        });

        Schema::create('archive_transfer_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('archive_transfer_id')->constrained('archive_transfers')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('archive_file_id')->constrained('archive_files')->restrictOnUpdate()->restrictOnDelete();
            $table->boolean('is_accepted')->nullable();
            $table->string('reason', 300)->default('')->comment('Why it was returned');
            // Where it was put when it was received.
            $table->foreignUlid('location_id')->nullable()->constrained('archive_locations')->restrictOnUpdate()->restrictOnDelete();
            $table->string('folder', 20)->default('');
            $table->timestamps();

            $table->unique(['archive_transfer_id', 'archive_file_id'], 'archive_transfer_items_file_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_transfer_items');
        Schema::dropIfExists('archive_transfers');
    }
};

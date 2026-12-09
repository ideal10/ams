<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookkeeping for the dev-admin "property data health" tool: every correction
 * applied to the property tables is a run, with a complete before/after JSON
 * snapshot of each row it touched so it can be reverted; dismissals record
 * findings a reviewer decided to leave alone.
 *
 * `admin_id` points at the central `admin_users` table, so it is a plain
 * column, not a foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_repair_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('admin_id');
            $table->string('admin_name');
            $table->string('action_key');
            $table->text('reason');
            $table->json('summary')->nullable();
            $table->string('status', 16)->default('applied');
            $table->timestamp('reverted_at')->nullable();
            $table->string('reverted_by_name')->nullable();
            $table->text('revert_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('property_repair_snapshots', function (Blueprint $table) {
            $table->id();
            $table->char('run_id', 26);
            $table->unsignedInteger('sequence');
            $table->string('table_name');
            $table->string('row_id');
            $table->string('operation', 8);
            $table->longText('before')->nullable();
            $table->longText('after')->nullable();

            $table->foreign('run_id')->references('id')->on('property_repair_runs')->cascadeOnDelete();
            $table->unique(['run_id', 'sequence']);
        });

        Schema::create('property_repair_dismissals', function (Blueprint $table) {
            $table->id();
            $table->string('check_key');
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('fingerprint', 64);
            $table->text('reason');
            $table->unsignedBigInteger('admin_id');
            $table->string('admin_name');
            $table->timestamps();

            $table->unique(['check_key', 'subject_type', 'subject_id'], 'property_repair_dismissals_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_repair_dismissals');
        Schema::dropIfExists('property_repair_snapshots');
        Schema::dropIfExists('property_repair_runs');
    }
};

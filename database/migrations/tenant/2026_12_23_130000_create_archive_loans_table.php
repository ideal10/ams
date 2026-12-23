<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who has each paper file, from the request until it comes back. The borrower
 * is an employee of Financiero, who may not have a user here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_loans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 12)->unique()->comment('year-sequence, as people write it');
            $table->foreignUlid('archive_file_id')->constrained('archive_files')->restrictOnUpdate()->restrictOnDelete();
            $table->string('borrower_identification', 50)->index();
            $table->string('borrower_name', 200);
            $table->string('reason', 300);
            $table->date('due_on');
            $table->string('status', 20)->default('requested');
            $table->unsignedInteger('folios')->default(0)->comment('The ones handed over');
            $table->foreignUlid('requested_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('delivered_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignUlid('finished_by')->nullable()->comment('Who received it back, or refused it')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->string('note', 300)->default('');
            $table->timestamps();

            $table->unique(['year', 'sequence']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_loans');
    }
};

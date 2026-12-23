<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reports the law asks of internal control: which ones, and the calendar
 * of each year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_report_kinds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('number')->unique();
            $table->string('name', 200);
            $table->string('legal_basis', 300)->default('');
            $table->string('addressee', 200)->default('');
            $table->string('frequency', 20);
            $table->json('due_days')->comment('One for each period: MM-DD, MM-V3 for the third Friday, or empty');
            $table->boolean('is_published')->default(false)->comment('The entity publishes it on its site');
            $table->string('notes', 500)->default('');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('legal_reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('legal_report_kind_id')->constrained('legal_report_kinds')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('year')->comment('When it is due');
            $table->string('period', 100);
            $table->date('due_on')->nullable()->comment('Null until somebody sets it');
            $table->date('done_on')->nullable();
            $table->string('url', 500)->default('')->comment('Where it was published');
            $table->string('notes', 1000)->default('');
            $table->string('not_applicable_reason', 500)->default('');
            $table->foreignUlid('delivered_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['legal_report_kind_id', 'year', 'period']);
            $table->index(['year', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_reports');
        Schema::dropIfExists('legal_report_kinds');
    }
};

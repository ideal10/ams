<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audit universe: whatever internal control may audit. The unit of a
 * process takes its name and who answers for it from the process.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_units', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('number')->unique();
            $table->string('kind', 20)->index();
            $table->foreignUlid('quality_process_id')->nullable()->unique()->constrained('quality_processes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('name', 200)->default('')->comment("'' for a process");
            $table->unsignedInteger('dependency_code')->nullable();
            $table->string('dependency_name', 150)->default('');
            $table->string('owner_identification', 30)->default('');
            $table->string('owner_name', 200)->default('');
            $table->string('legal_basis', 300)->default('')->comment('The rule that orders to audit it: it goes into the plan without being prioritized');
            $table->date('last_audited_on')->nullable();
            $table->string('notes', 1000)->default('');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_units');
    }
};

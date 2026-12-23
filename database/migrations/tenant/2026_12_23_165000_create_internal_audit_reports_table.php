<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reports of an audit. An issued one is kept as it was, and a correction
 * is another version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->text('strengths')->nullable();
            $table->string('result', 20)->default('')->comment('How effective the control of the unit is');
            $table->text('conclusion')->nullable();
            $table->text('benefit')->nullable()->comment('What the unit already corrected during the audit');
            $table->json('summaries')->nullable()->comment('finding id => its summary, for the executive report');
            $table->string('without_plan_reason', 1000)->default('')->comment('Why it is issued without an improvement plan');
            $table->string('recipients', 1000)->default('');
            $table->string('correction_reason', 1000)->default('')->comment('Why this version replaces the previous one');
            $table->json('snapshot')->nullable()->comment('Everything it says, as it was when issued');
            $table->foreignUlid('issued_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['internal_audit_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_reports');
    }
};

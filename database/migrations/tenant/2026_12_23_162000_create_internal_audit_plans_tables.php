<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The annual audit plan: how each unit was prioritized, the days the auditors
 * have and the activities of the year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('status', 20)->default('draft');
            $table->string('objective', 2000)->default('');
            $table->string('scope', 2000)->default('');
            $table->json('criteria')->comment('[{key, name, weight}], the weights sum 100');
            $table->unsignedSmallInteger('auditors')->default(1);
            $table->unsignedSmallInteger('business_days');
            $table->json('deductions')->comment('Days of each auditor that are not for audits, by reason');
            $table->string('deficit_note', 1000)->default('')->comment('What is not covered when the days are not enough');
            $table->string('approval_record', 50)->default('')->comment('Of the committee');
            $table->date('approved_on')->nullable();
            $table->timestamps();
        });

        Schema::create('internal_audit_plan_ratings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_plan_id')->constrained('internal_audit_plans')->restrictOnUpdate()->cascadeOnDelete();
            $table->foreignUlid('internal_audit_unit_id')->constrained('internal_audit_units')->restrictOnUpdate()->restrictOnDelete();
            // As they were: the plan of a year does not change with the universe.
            $table->string('unit_name', 200);
            $table->string('legal_basis', 300)->default('');
            $table->date('last_audited_on')->nullable();
            $table->json('scores')->comment('Criterion key => 1 to 5');
            $table->decimal('criticality', 4, 2)->nullable()->comment('Null while a criterion is not rated');
            $table->timestamps();

            $table->unique(['internal_audit_plan_id', 'internal_audit_unit_id'], 'internal_audit_plan_ratings_unit_unique');
        });

        Schema::create('internal_audit_plan_activities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_plan_id')->constrained('internal_audit_plans')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('kind', 20);
            $table->foreignUlid('internal_audit_unit_id')->nullable()->constrained('internal_audit_units')->restrictOnUpdate()->restrictOnDelete();
            $table->string('name', 300);
            $table->string('responsible', 200)->default('');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('auditor_days')->default(0)->comment('Auditors × days');
            $table->date('done_on')->nullable()->comment('Of what is not an audit, which has its own record');
            $table->string('result', 500)->default('');
            $table->string('cancelled_reason', 500)->default('');
            // Changes to an approved plan wait for the committee.
            $table->string('change_reason', 500)->default('');
            $table->boolean('is_change_pending')->default(false);
            $table->string('change_record', 50)->default('');
            $table->date('change_approved_on')->nullable();
            $table->timestamps();

            $table->unique(['internal_audit_plan_id', 'number'], 'internal_audit_plan_activities_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_plan_activities');
        Schema::dropIfExists('internal_audit_plan_ratings');
        Schema::dropIfExists('internal_audit_plans');
    }
};

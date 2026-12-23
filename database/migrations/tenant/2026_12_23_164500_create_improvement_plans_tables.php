<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The improvement plans, of an internal audit or of any other source, with
 * their actions and what is reported of each one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('improvement_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 15)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->string('source', 20);
            $table->foreignUlid('internal_audit_id')->nullable()->unique()->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->string('source_reference', 200)->default('')->comment('Report the plan comes from');
            $table->string('unit_name', 200);
            $table->string('responsible_identification', 30)->index();
            $table->string('responsible_name', 200);
            $table->string('delegate_identification', 30)->default('')->index();
            $table->string('delegate_name', 200)->default('');
            $table->date('formulated_on')->comment('The terms of its actions are counted from it');
            $table->string('return_reason', 2000)->default('');
            $table->text('opinion')->nullable()->comment('Of internal control, which does not approve it');
            $table->foreignUlid('opinion_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('opinion_at')->nullable();
            $table->string('approval_record', 50)->default('')->comment('Record of the committee');
            $table->date('approved_on')->nullable();
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['year', 'sequence']);
        });

        Schema::create('improvement_actions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('improvement_plan_id')->constrained('improvement_plans')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('internal_audit_finding_id')->nullable()->constrained('internal_audit_findings')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('finding_code', 30)->default('');
            $table->text('finding_description');
            $table->string('risk', 1000)->default('');
            $table->text('cause')->comment('Root cause');
            $table->string('kind', 20);
            $table->text('action');
            $table->string('goal', 1000);
            $table->string('indicator', 1000);
            $table->string('responsible_identification', 30)->default('')->index();
            $table->string('responsible_name', 200);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('long_term_reason', 1000)->default('')->comment('Why it takes over 52 weeks');
            $table->string('status', 20)->default('open')->index();
            $table->date('done_on')->nullable();
            // The only change it admits.
            $table->string('change_status', 20)->default('');
            $table->date('change_ends_on')->nullable();
            $table->text('change_action')->nullable();
            $table->string('change_reason', 1000)->default('');
            $table->string('change_record', 50)->default('');
            $table->date('original_ends_on')->nullable();
            // The verification of internal control.
            $table->unsignedTinyInteger('goal_percent')->nullable();
            $table->boolean('is_recurrent')->nullable()->comment('Whether the finding came back');
            $table->unsignedTinyInteger('effectiveness')->nullable()->comment('0 to 100');
            $table->text('verification')->nullable();
            $table->foreignUlid('verified_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['improvement_plan_id', 'number'], 'improvement_actions_number_unique');
        });

        Schema::create('improvement_action_progress', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('improvement_action_id')->constrained('improvement_actions')->restrictOnUpdate()->restrictOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('percent');
            $table->text('description');
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('improvement_action_progress');
        Schema::dropIfExists('improvement_actions');
        Schema::dropIfExists('improvement_plans');
    }
};

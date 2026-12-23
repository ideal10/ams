<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The internal audits, with their team, the risks and controls evaluated and
 * the tests of their work programme. A test is also its working paper.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 12)->unique()->comment('year-sequence, as people write it');
            $table->foreignUlid('internal_audit_plan_activity_id')->constrained('internal_audit_plan_activities')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('internal_audit_unit_id')->constrained('internal_audit_units')->restrictOnUpdate()->restrictOnDelete();
            $table->string('status', 20)->default('planning')->index();
            $table->string('title', 300);
            // As they were: the history does not change with the unit.
            $table->string('unit_name', 200);
            $table->string('dependency_name', 150)->default('');
            $table->string('auditee_identification', 30)->default('')->index()->comment('Who answers for the unit');
            $table->string('auditee_name', 200)->default('');
            $table->string('delegate_identification', 30)->default('')->index()->comment('Who else may answer');
            $table->string('delegate_name', 200)->default('');
            $table->text('objective')->nullable();
            $table->text('scope')->nullable();
            $table->text('criteria')->nullable()->comment('The rules it is evaluated against');
            $table->text('understanding')->nullable()->comment('What was learnt of the unit');
            $table->date('period_from')->nullable();
            $table->date('period_until')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('opening_on')->nullable()->comment('Opening meeting');
            $table->unsignedTinyInteger('control_threshold')->default(70)->comment('Design rating from which a control is tested');
            // The letters: accepted in the system, not signed with a certificate.
            $table->foreignUlid('commitment_signed_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('commitment_signed_at')->nullable();
            $table->foreignUlid('representation_signed_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('representation_signed_at')->nullable();
            $table->text('scope_limitation')->nullable()->comment('What could not be examined, and why');
            $table->foreignUlid('programme_approved_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('programme_approved_at')->nullable();
            $table->string('annulment_reason', 500)->default('');
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['year', 'sequence']);
        });

        Schema::create('internal_audit_members', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('office_user_id')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->boolean('is_lead')->default(false);
            $table->timestamp('declared_at')->nullable()->comment('When they declared their conflicts of interest');
            $table->string('conflict', 1000)->default('')->comment("'' when they declared none");
            $table->timestamps();

            $table->unique(['internal_audit_id', 'office_user_id']);
        });

        Schema::create('internal_audit_risks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('description', 1000);
            $table->unsignedTinyInteger('probability')->comment('1 to 5');
            $table->unsignedTinyInteger('impact')->comment('1 to 5');
            $table->string('control', 1000)->default('')->comment("'' when nothing controls it");
            $table->json('design')->nullable()->comment('Option chosen of each attribute of the control');
            $table->unsignedTinyInteger('design_rating')->default(0)->comment('0 to 100');
            $table->timestamps();

            $table->unique(['internal_audit_id', 'number']);
        });

        Schema::create('internal_audit_tests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('internal_audit_risk_id')->nullable()->constrained('internal_audit_risks')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('kind', 20);
            $table->string('name', 300);
            $table->string('criterion', 1000)->comment('What it is compared with');
            $table->text('procedure');
            $table->string('sampling', 20)->default('all');
            $table->string('population', 300)->default('');
            $table->string('sample', 300)->default('');
            $table->string('sampling_reason', 500)->default('');
            $table->foreignUlid('assigned_to')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->date('due_on')->nullable();
            // The working paper.
            $table->string('result', 20)->default('pending');
            $table->string('sources', 1000)->default('');
            $table->text('details')->nullable();
            $table->text('conclusion')->nullable();
            $table->foreignUlid('finished_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUlid('reviewed_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->default('')->comment('Why it was sent back');
            $table->timestamps();

            $table->unique(['internal_audit_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_tests');
        Schema::dropIfExists('internal_audit_risks');
        Schema::dropIfExists('internal_audit_members');
        Schema::dropIfExists('internal_audits');
    }
};

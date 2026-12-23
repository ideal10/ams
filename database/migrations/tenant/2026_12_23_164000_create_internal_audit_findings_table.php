<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The findings of an audit, with what who is audited says of each one in the
 * preliminary meeting and what internal control decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internal_audits', function (Blueprint $table) {
            $table->date('preliminary_on')->nullable()->after('programme_approved_at')->comment('Preliminary meeting');
            $table->date('answers_until')->nullable()->after('preliminary_on')->comment('Last day to answer the findings');
        });

        Schema::create('internal_audit_findings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignUlid('internal_audit_test_id')->nullable()->constrained('internal_audit_tests')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('draft');
            $table->string('title', 300);
            $table->text('criterion');
            $table->text('condition');
            $table->text('cause');
            $table->text('effect');
            $table->text('recommendation');
            $table->unsignedTinyInteger('probability')->comment('1 to 5');
            $table->unsignedTinyInteger('impact')->comment('1 to 5');
            $table->boolean('is_materialized')->default(false)->comment('Whether the risk already happened');
            $table->string('criticality', 20);
            $table->text('response')->nullable();
            $table->boolean('is_accepted')->nullable()->comment('Whether who is audited agrees');
            $table->foreignUlid('responded_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->string('decision_reason', 2000)->default('');
            $table->foreignUlid('decided_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('created_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['internal_audit_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_findings');
        Schema::table('internal_audits', fn (Blueprint $table) => $table->dropColumn(['preliminary_on', 'answers_until']));
    }
};

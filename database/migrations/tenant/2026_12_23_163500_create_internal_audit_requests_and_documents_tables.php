<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The information an audit asks for and the documents of the module: what
 * answers a request, the evidence of a test and the minutes of an audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('internal_audit_id')->constrained('internal_audits')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->text('description');
            $table->date('due_on');
            $table->string('status', 20)->default('open');
            $table->text('answer')->nullable();
            $table->foreignUlid('answered_by')->nullable()->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->string('return_reason', 1000)->default('');
            $table->foreignUlid('requested_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['internal_audit_id', 'number']);
        });

        Schema::create('internal_audit_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('subject', 'internal_audit_documents_subject_index');
            $table->string('path', 200);
            $table->string('original_name', 200);
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignUlid('uploaded_by')->constrained('office_users')->restrictOnUpdate()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_documents');
        Schema::dropIfExists('internal_audit_requests');
    }
};

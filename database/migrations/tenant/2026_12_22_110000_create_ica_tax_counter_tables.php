<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ICA on the Counter (plan, section 7.3): which Counter users act for which
 * taxpayers, the one-time access codes that prove it, the registration
 * requests staff review, and how each declaration filed on the Counter was
 * signed. A filed declaration also gets a verification code for the QR on
 * its PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ica_tax_representations', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('counter_user_id')->constrained('counter_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUlid('taxpayer_id')->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('role');
            $table->string('verified_by_method');
            $table->foreignUlid('approved_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->unique(['counter_user_id', 'taxpayer_id']);
        });

        Schema::create('ica_tax_access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('taxpayer_id')->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignUlid('used_by')->nullable()->constrained('counter_users')->cascadeOnUpdate()->nullOnDelete();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->foreignUlid('created_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->index(['taxpayer_id', 'used_at']);
        });

        Schema::create('ica_tax_registration_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('counter_user_id')->constrained('counter_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('identification');
            $table->string('name');
            $table->json('payload');
            $table->string('status');
            $table->foreignUlid('taxpayer_id')->nullable()->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUlid('reviewed_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('identification');
        });

        Schema::create('ica_tax_declaration_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUlid('counter_user_id')->nullable()->constrained('counter_users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('method');
            $table->string('signer_name');
            $table->string('signer_identification')->nullable();
            $table->string('role');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('content_hash', 64);
            $table->timestamp('signed_at');
            $table->timestamps();
        });

        Schema::table('ica_tax_declarations', function (Blueprint $table) {
            $table->string('filed_via')->default('office')->after('filed_by');
            $table->foreignUlid('counter_user_id')->nullable()->after('filed_via')->constrained('counter_users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('verification_code', 32)->nullable()->unique()->after('legacy_id');
        });
    }

    public function down(): void
    {
        Schema::table('ica_tax_declarations', function (Blueprint $table) {
            $table->dropUnique(['verification_code']);
            $table->dropConstrainedForeignId('counter_user_id');
            $table->dropColumn(['filed_via', 'verification_code']);
        });

        Schema::dropIfExists('ica_tax_declaration_signatures');
        Schema::dropIfExists('ica_tax_registration_requests');
        Schema::dropIfExists('ica_tax_access_codes');
        Schema::dropIfExists('ica_tax_representations');
    }
};

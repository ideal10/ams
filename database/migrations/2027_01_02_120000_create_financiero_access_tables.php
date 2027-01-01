<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registration by ID number and access to each entity's Financiero
 * (docs/plans/ideal10-oauth-sso.md).
 *
 * - `identity_financiero_users`: a copy of each Financiero's users, and which
 *   account each one belongs to. That link is the access.
 * - `identity_access_requests`: people who cannot prove their user with its
 *   old password and ask an operator to approve it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_accounts', function (Blueprint $table) {
            // Not unique: a unique index would tell others that a number is taken.
            $table->string('document_number', 20)->nullable()->index()->after('email_verified_at');
            $table->timestamp('password_changed_at')->nullable()->after('password');
            $table->boolean('is_support')->default(false)->after('is_active');
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->text('service_secret')->nullable()->after('secret');
            $table->timestamp('users_imported_at')->nullable()->after('revoked_at');
        });

        Schema::create('identity_financiero_users', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->unsignedInteger('financiero_user_id');
            $table->string('document', 20);
            $table->string('document_number', 20)->nullable()->index();
            $table->string('username', 50);
            $table->string('name', 100);
            $table->string('email', 200)->nullable();
            $table->boolean('is_active');
            $table->timestamp('imported_at');
            $table->foreignUlid('identity_account_id')->nullable()->constrained('identity_accounts')->nullOnDelete();
            $table->timestamp('linked_at')->nullable();
            $table->string('linked_by', 20)->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'financiero_user_id']);
            $table->unique(['identity_account_id', 'entity_id']);
        });

        Schema::create('identity_access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('identity_account_id')->constrained('identity_accounts')->cascadeOnDelete();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('message', 300)->nullable();
            $table->unsignedInteger('proved_financiero_user_id')->nullable();
            $table->string('status', 20);
            $table->timestamp('expires_at');
            $table->unsignedInteger('financiero_user_id')->nullable();
            $table->string('reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_access_requests');
        Schema::dropIfExists('identity_financiero_users');

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn(['service_secret', 'users_imported_at']);
        });

        Schema::table('identity_accounts', function (Blueprint $table) {
            $table->dropIndex(['document_number']);
            $table->dropColumn(['document_number', 'password_changed_at', 'is_support']);
        });
    }
};

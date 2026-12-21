<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The central identity store and OAuth tables of the OpenID Connect issuer
 * (docs/plans/ideal10-oauth-sso.md). Additive: nothing outside the issuer
 * reads them, and while it is disabled they stay empty.
 *
 * - `identity_accounts`: one central sign-in per person.
 * - `identity_memberships`: the entities an account may sign in for, with
 *   the tenant `office_users` row it is linked to (when the entity has a
 *   tenant) and a copy of that user's role names for the `roles` claim.
 * - `oauth_clients`: one per (entity, product), e.g. an entity's Financiero.
 * - `oauth_authorization_codes`, `oauth_access_tokens`: hashed, short-lived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('identity_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('identity_account_id')->constrained('identity_accounts')->cascadeOnDelete();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->ulid('office_user_id')->nullable();
            $table->json('roles')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['identity_account_id', 'entity_id']);
            $table->unique(['entity_id', 'office_user_id']);
        });

        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('product', 40);
            $table->string('name');
            $table->string('secret');
            $table->json('redirect_uris');
            $table->json('post_logout_redirect_uris')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'product']);
        });

        Schema::create('oauth_authorization_codes', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->foreignUlid('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignUlid('identity_account_id')->constrained('identity_accounts')->cascadeOnDelete();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->json('scopes');
            $table->string('nonce')->nullable();
            $table->string('code_challenge', 128);
            $table->timestamp('auth_time');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->foreignUlid('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignUlid('identity_account_id')->constrained('identity_accounts')->cascadeOnDelete();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('authorization_code_id', 64)->nullable()->index();
            $table->json('scopes');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_access_tokens');
        Schema::dropIfExists('oauth_authorization_codes');
        Schema::dropIfExists('oauth_clients');
        Schema::dropIfExists('identity_memberships');
        Schema::dropIfExists('identity_accounts');
    }
};

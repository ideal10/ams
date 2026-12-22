<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity accounts create or change their central password by mail (the
 * `identity_accounts` broker). Their tokens get a table of their own: the
 * Admin's `password_reset_tokens` is keyed by email too, and one person may
 * have an Admin user and an identity account with the same address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_password_reset_tokens');
    }
};

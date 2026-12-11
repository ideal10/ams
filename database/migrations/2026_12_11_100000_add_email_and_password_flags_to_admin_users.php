<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin accounts sign in by username; the optional email is only where
 * password-recovery and notification mail goes. Accounts created by another
 * admin start with a temporary password (`must_change_password`), and the
 * last sign-in is kept for the users list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->string('email')->nullable()->unique()->after('username');
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->timestamp('last_login_at')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['email', 'must_change_password', 'last_login_at']);
        });
    }
};

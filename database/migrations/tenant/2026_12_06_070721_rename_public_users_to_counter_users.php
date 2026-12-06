<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the Counter (citizen) user table, following the Public → Counter
 * portal rename. No other table references it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('public_users', 'counter_users');

        Schema::table('counter_users', function (Blueprint $table) {
            $table->renameIndex('public_users_email_unique', 'counter_users_email_unique');
        });
    }

    public function down(): void
    {
        Schema::table('counter_users', function (Blueprint $table) {
            $table->renameIndex('counter_users_email_unique', 'public_users_email_unique');
        });

        Schema::rename('counter_users', 'public_users');
    }
};

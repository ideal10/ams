<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The data policy (Ley 1581 de 2012) and the messages sent from the Site's
 * contact form, ported from ideal-10.com (its three policy migrations folded
 * into one table).
 *
 * A policy row with `number` and `published_at` is a published version and
 * never changes, except for being withdrawn once; the one row without them is
 * the draft edited in the Admin. Each contact message keeps the version its
 * sender accepted, so a version that messages point to cannot be deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->nullable()->unique();
            $table->longText('content');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by_id')->nullable()->constrained('admin_users')->nullOnDelete();
            // Names are kept as text too, in case that admin user is deleted later.
            $table->string('published_by_name')->nullable();
            $table->text('declaration')->nullable();
            $table->string('confirmed_email')->nullable();
            $table->string('published_ip', 45)->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('withdrawn_by_name')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->text('withdrawal_declaration')->nullable();
            $table->string('withdrawal_confirmed_email')->nullable();
            $table->string('withdrawn_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('organization', 150);
            $table->string('phone', 30);
            $table->string('email');
            $table->text('message')->nullable();
            $table->foreignId('privacy_policy_version_id')->nullable()
                ->constrained('privacy_policy_versions')->restrictOnDelete();
            $table->timestamp('privacy_accepted_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('privacy_policy_versions');
    }
};

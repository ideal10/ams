<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The log of what Admin users ran through the command runner, with its
 * output. Additive: nothing else reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_command_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('command')->nullable();
            $table->text('arguments')->nullable();
            $table->longText('code')->nullable();
            $table->ulid('tenant_id')->nullable();
            $table->string('status', 20);
            $table->integer('exit_code')->nullable();
            $table->longText('output')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_command_runs');
    }
};

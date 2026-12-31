<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single row with what AMS knows of the entity's Financiero (the contract it
 * speaks, what it can take) and whether messages to it are paused.
 * `paused_by_posting_id` has no foreign key: a pause whose message is gone is
 * simply lifted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financiero_bridge_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedSmallInteger('contract')->nullable();
            $table->json('capabilities')->nullable();
            $table->json('health')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('check_error')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('paused_code', 60)->nullable();
            $table->text('paused_message')->nullable();
            $table->ulid('paused_by_posting_id')->nullable();
            $table->timestamp('probe_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('worker_seen_at')->nullable();
            $table->timestamp('compared_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financiero_bridge_state');
    }
};

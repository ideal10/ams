<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the treasury ledger still has to record. A row is written in the same
 * database transaction as the payment or document it is about, and the ledger
 * after that transaction commits, so a ledger failure never undoes a payment
 * and a process that dies in between leaves the row behind for
 * `treasury:repair-ledger` to find.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_ledger_events', function (Blueprint $table) {
            $table->id();
            $table->string('stream');
            $table->string('kind');
            $table->ulidMorphs('source');
            $table->foreignUlid('posting_id')
                ->nullable()
                ->constrained('financiero_postings')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->date('occurred_on');
            $table->foreignUlid('created_by')
                ->nullable()
                ->constrained(Schema::hasTable('office_users') ? 'office_users' : 'private_users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->json('allocation')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->index(['stream', 'recorded_at']);
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_ledger_events');
    }
};

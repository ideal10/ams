<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per booking AMS owes Financiero's Contabilidad (a voucher, its
 * reversal, or a booking staff must do by hand), written in the same database
 * transaction as the payment it books, so a lost queue job never loses it.
 * `booking_cycle` counts how many times the document was booked and reversed
 * before: a voucher and its reversal share one, the next voucher has the next.
 * `idempotency_key` keeps a booking from being queued twice; each try is kept
 * in `financiero_posting_attempts`, so a failure stays visible and can be
 * retried by staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financiero_postings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('transaction_id')
                ->nullable()
                ->constrained('treasury_transactions')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->ulidMorphs('postable');
            $table->string('operation');
            $table->unsignedInteger('booking_cycle')->default(0);
            $table->string('status')->index();
            $table->string('idempotency_key')->unique();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->json('financiero_reference')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignUlid('resolved_by')
                ->nullable()
                ->constrained($this->usersTable())
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamps();
        });

        Schema::create('financiero_posting_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('posting_id')
                ->constrained('financiero_postings')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('outcome')->nullable();
            $table->text('error')->nullable();
            $table->json('response')->nullable();
            $table->foreignUlid('triggered_by')
                ->nullable()
                ->constrained($this->usersTable())
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * The staff users table. A database may have renamed `private_users` to
     * `office_users` (2026-12-06) before this migration reached it.
     */
    private function usersTable(): string
    {
        return Schema::hasTable('office_users') ? 'office_users' : 'private_users';
    }

    public function down(): void
    {
        Schema::dropIfExists('financiero_posting_attempts');
        Schema::dropIfExists('financiero_postings');
    }
};

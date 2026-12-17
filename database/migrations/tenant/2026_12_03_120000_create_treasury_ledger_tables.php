<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The treasury ledger: what each taxpayer owes and paid, per tax, fiscal year
 * and concept, kept by AMS before (and independently of) the accounting
 * Financiero books. Contabilidad only learns that an amount was paid; the
 * ledger records what that amount paid for, partial payments and balances in
 * favor included.
 *
 * Transactions are append-only: a correction is a new transaction (a reversal
 * points at the one it undoes), never an update. Line amounts are signed: a
 * positive amount increases what the taxpayer owes, a negative one reduces it,
 * so an account's balance is the sum of its lines.
 *
 * A line's `category` (sanction, interest, tax, credit) decides what a payment
 * covers first. `concept_code` and `period` tell apart the concepts each
 * municipality configures and the filings of one year (ICA); property tax
 * leaves them empty. Codes compare case-sensitively (binary collation), so `P02`
 * and `p02` are different concepts in SQL as they are in PHP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxpayer_accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('taxpayer_identification')->index();
            $table->string('tax_type');
            $table->string('taxpayer_name')->nullable();
            $table->timestamps();

            $table->unique(['taxpayer_identification', 'tax_type']);
        });

        Schema::create('treasury_transactions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('consecutive')->unique();
            $table->foreignUlid('taxpayer_account_id')
                ->constrained('taxpayer_accounts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('kind');
            $table->nullableUlidMorphs('source');
            $table->string('idempotency_key')->unique();
            $table->decimal('amount', 29, 2);
            $table->date('occurred_on');
            $table->ulid('reverses_transaction_id')->nullable()->unique();
            $table->foreignUlid('created_by')
                ->nullable()
                ->constrained($this->usersTable())
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('reverses_transaction_id', 'treasury_transactions_reverses_fk')
                ->references('id')
                ->on('treasury_transactions')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::create('treasury_transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('transaction_id')
                ->constrained('treasury_transactions')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignUlid('property_id')
                ->nullable()
                ->constrained('properties')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->foreignUlid('property_record_id')
                ->nullable()
                ->constrained('property_records')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->unsignedSmallInteger('fiscal_year')->nullable()->index();
            $table->unsignedTinyInteger('period')->nullable();
            $table->string('category');
            $table->string('concept');
            $table->string('concept_code')->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
            $table->decimal('amount', 29, 2);
            $table->timestamps();

            $table->index(['property_record_id', 'concept']);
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
        Schema::dropIfExists('treasury_transaction_lines');
        Schema::dropIfExists('treasury_transactions');
        Schema::dropIfExists('taxpayer_accounts');
    }
};

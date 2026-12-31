<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the posting log into the log of every message between AMS and
 * Financiero: which message it is, what was sent, why it failed, when it goes
 * out again and what it waits for.
 *
 * The rows there are get their type. Bookings that were left to staff because
 * the entity's Financiero could not take them (`…:manual_booking:voucher…`)
 * become the voucher or reversal they stand for, waiting until it can. What
 * had failed stays failed: past data is not sent again by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financiero_postings', function (Blueprint $table) {
            $table->string('type', 60)->nullable()->after('id')->index();
            $table->string('direction', 3)->default('out')->after('type');
            $table->string('document_number', 40)->nullable()->after('postable_id')->index();
            $table->string('postable_type')->nullable()->change();
            $table->ulid('postable_id')->nullable()->change();
            $table->string('capability', 40)->nullable()->after('status');
            $table->ulid('correlation_id')->nullable()->after('idempotency_key');
            $table->json('payload')->nullable()->after('correlation_id');
            $table->char('content_hash', 64)->nullable()->after('payload');
            $table->boolean('may_be_booked')->default(false)->after('attempts');
            $table->timestamp('next_attempt_at')->nullable()->after('last_attempted_at');
            $table->timestamp('first_failed_at')->nullable()->after('next_attempt_at');
            $table->string('error_code', 60)->nullable()->after('financiero_reference')->index();
            $table->foreignUlid('requested_by')
                ->nullable()
                ->after('last_error')
                ->constrained('office_users')
                ->cascadeOnUpdate()
                ->nullOnDelete();

            $table->index(['status', 'next_attempt_at']);
        });

        Schema::table('financiero_posting_attempts', function (Blueprint $table) {
            $table->string('error_code', 60)->nullable()->after('outcome');
            $table->unsignedSmallInteger('http_status')->nullable()->after('error_code');
            $table->json('payload')->nullable()->after('http_status');
        });

        $this->releaseWhatWasLeftToStaff();

        DB::table('financiero_postings')->update(['type' => DB::raw("concat(postable_type, '_', operation)")]);
        DB::table('financiero_postings')->where('postable_type', 'payment_receipt')->update(['type' => 'payment_receipt', 'direction' => 'in']);
        DB::table('financiero_postings')
            ->join('electronic_payments', fn (JoinClause $join) => $join
                ->on('electronic_payments.id', '=', 'financiero_postings.postable_id')
                ->where('electronic_payments.payable_type', 'ica_payment'))
            ->where('financiero_postings.postable_type', 'electronic_payment')
            ->where('financiero_postings.operation', 'voucher')
            ->update(['financiero_postings.type' => 'ica_electronic_payment_voucher']);

        // What failed without a try on record was rebuilt from older columns, which did not count them.
        DB::table('financiero_postings')
            ->where('status', '!=', 'posted')
            ->where(fn (Builder $query) => $query->where('attempts', '>', 0)->orWhere('status', 'failed'))
            ->update(['may_be_booked' => true]);
        DB::table('financiero_postings')->where('status', 'failed')->update([
            'error_code' => 'data.unclassified',
            'first_failed_at' => DB::raw('coalesce(last_attempted_at, created_at)'),
        ]);
    }

    public function down(): void
    {
        // The release before does not know the status, and would leave to staff what Financiero cannot take.
        DB::table('financiero_postings')->where('status', 'waiting')->update(['status' => 'manual_required']);

        Schema::table('financiero_posting_attempts', function (Blueprint $table) {
            $table->dropColumn(['error_code', 'http_status', 'payload']);
        });

        Schema::table('financiero_postings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropIndex(['status', 'next_attempt_at']);
            $table->dropColumn([
                'type', 'direction', 'document_number', 'capability', 'correlation_id', 'payload', 'content_hash',
                'may_be_booked', 'next_attempt_at', 'first_failed_at', 'error_code',
            ]);
            $table->string('postable_type')->nullable(false)->change();
            $table->ulid('postable_id')->nullable(false)->change();
        });
    }

    /**
     * Their key ends in the operation and the cycle they stand for. One whose
     * normal key is already taken is left as it is, and so is the reversal of
     * a payment that has succeeded again since: that release never booked it a
     * second time, so sending the reversal would leave it without a booking.
     */
    private function releaseWhatWasLeftToStaff(): void
    {
        $left = DB::table('financiero_postings')
            ->where('operation', 'manual_booking')
            ->where(fn (Builder $query) => $query
                ->where('idempotency_key', 'like', '%:manual_booking:voucher:%')
                ->orWhere(fn (Builder $query) => $query
                    ->where('idempotency_key', 'like', '%:manual_booking:voucher_reversal:%')
                    ->whereNot(fn (Builder $query) => $query
                        ->where('status', 'manual_required')
                        ->whereExists(fn (Builder $query) => $query
                            ->from('electronic_payments')
                            ->whereColumn('electronic_payments.id', 'financiero_postings.postable_id')
                            ->where('electronic_payments.status', 'succeeded')))))
            ->orderBy('id')
            ->get(['id', 'idempotency_key', 'status', 'financiero_reference']);

        foreach ($left as $posting) {
            $parts = explode(':', $posting->idempotency_key);
            $cycle = (int) (json_decode((string) $posting->financiero_reference, true)['booking_cycle'] ?? end($parts));
            $operation = $parts[count($parts) - 2];
            $key = implode(':', [...array_slice($parts, 0, -3), $operation, $cycle]);

            if (DB::table('financiero_postings')->where('idempotency_key', $key)->exists()) {
                continue;
            }

            DB::table('financiero_postings')->where('id', $posting->id)->update([
                'operation' => $operation,
                'booking_cycle' => $cycle,
                'idempotency_key' => $key,
                ...($posting->status !== 'manual_required' ? [] : [
                    'status' => 'waiting',
                    'capability' => $operation === 'voucher_reversal' ? 'electronic_reversal' : 'booking_cycles',
                ]),
            ]);
        }
    }
};

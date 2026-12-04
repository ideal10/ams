<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class ProcessFinancieroPostingTest extends TenantTestCase
{
    private AgreementPayment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $agreement = Agreement::create(['consecutive' => 3, 'total_amount' => 600, 'years' => [2024], 'agreed_at' => now()]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $this->payment = AgreementPayment::record($agreement, [$installment->id => 600], syncToFinanciero: false);

        // A payment recorded from Financiero is already booked; these tests send it as if it were not.
        FinancieroPosting::query()->delete();
    }

    public function test_a_failure_is_kept_as_an_attempt_and_a_retry_posts_it(): void
    {
        Http::fake(['*' => Http::sequence()->push(null, 500)->push(['ok' => true, 'id_recibos' => [41, 42]])]);

        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER);

        $posting->refresh();
        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->status);
        $this->assertSame(1, $posting->attempts);
        $this->assertNotNull($posting->last_error);
        $this->assertSame('failed', $posting->attemptLog()->sole()->outcome);
        $this->assertNotNull($this->payment->fresh()->financiero_sync_error);
        $this->assertTrue($posting->isRetryable());

        $user = OfficeUserFactory::new()->create();
        ProcessFinancieroPosting::dispatchSync($posting, $user->id);

        $posting->refresh();
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
        $this->assertSame([41, 42], $posting->financiero_reference['id_recibos']);
        $this->assertNull($posting->last_error);
        $this->assertSame(2, $posting->attempts);
        $this->assertSame($user->id, $posting->attemptLog()->latest('id')->first()->triggered_by);
        $this->assertSame([41, 42], $this->payment->fresh()->financiero_receipt_ids);
        $this->assertNotNull($this->payment->fresh()->financiero_synced_at);
    }

    public function test_a_posted_posting_is_never_sent_again(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [41]])]);
        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER);

        ProcessFinancieroPosting::dispatchSync($posting->fresh());

        Http::assertSentCount(1);
        $this->assertSame(1, $posting->fresh()->attempts);
    }

    public function test_asking_twice_for_the_same_booking_records_one_posting(): void
    {
        Queue::fake();
        $recorder = app(FinancieroPostingRecorder::class);

        $first = $recorder->queue($this->payment, FinancieroPostingOperation::VOUCHER);
        $second = $recorder->queue($this->payment, FinancieroPostingOperation::VOUCHER);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, FinancieroPosting::count());
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    public function test_a_voucher_after_a_reversal_is_a_new_posting(): void
    {
        Queue::fake();
        $recorder = app(FinancieroPostingRecorder::class);

        $voucher = $recorder->queue($this->payment, FinancieroPostingOperation::VOUCHER);
        $reversal = $recorder->queue($this->payment, FinancieroPostingOperation::VOUCHER_REVERSAL);
        $again = $recorder->queue($this->payment, FinancieroPostingOperation::VOUCHER);

        $this->assertStringEndsWith(':voucher:0', $voucher->idempotency_key);
        $this->assertStringEndsWith(':voucher_reversal:0', $reversal->idempotency_key);
        $this->assertStringEndsWith(':voucher:1', $again->idempotency_key);
    }

    public function test_a_job_queued_before_the_posting_log_still_books_the_voucher(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [7]])]);

        PostAgreementPaymentVoucher::dispatchSync($this->payment);

        $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::sole()->status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'agreement-payment-voucher')
            && $request['payment_consecutive'] === $this->payment->consecutive);
    }

    public function test_stalled_postings_are_queued_again(): void
    {
        Queue::fake();
        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER);
        $other = AgreementPayment::record($this->payment->agreement, [], syncToFinanciero: false);
        FinancieroPosting::query()->where('postable_id', $other->id)->delete();
        $fresh = app(FinancieroPostingRecorder::class)->queue($other, FinancieroPostingOperation::VOUCHER);
        FinancieroPosting::query()->whereKey($posting->id)->toBase()->update(['updated_at' => now()->subMinutes(30)]);
        Queue::fake();

        $this->artisan('treasury:dispatch-stalled-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($posting));
        Queue::assertNotPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($fresh));
    }

}

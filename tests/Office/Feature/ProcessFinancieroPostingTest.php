<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingHandlers;
use App\Office\Services\Treasury\Financiero\FinancieroPostingOrder;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\AgreementPaymentVoucherHandler;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TenantTestCase;

class ProcessFinancieroPostingTest extends TenantTestCase
{
    private AgreementPayment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $agreement = Agreement::create(['consecutive' => 3, 'total_amount' => 600, 'years' => [2024], 'agreed_at' => now()]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $this->payment = AgreementPayment::record($agreement, [$installment->id => 600], officeUserId: OfficeUserFactory::new()->create(['identification_number' => '1010'])->id, syncToFinanciero: false);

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
            && $request['payment_consecutive'] === $this->payment->consecutive
            && $request['user_document'] === '1010');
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

    public function test_the_queues_retry_of_a_worker_that_died_waits_until_that_is_certain(): void
    {
        Http::fake();
        Queue::fake();
        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER);
        $posting->update(['status' => FinancieroPostingStatus::PROCESSING, 'attempts' => 1, 'last_attempted_at' => now()]);

        $job = $this->runJob($posting);

        Http::assertNothingSent();
        $this->assertEqualsWithDelta(FinancieroPosting::STALE_AFTER_MINUTES * 60, $job->job->releaseDelay, 5);

        $this->travel($job->job->releaseDelay)->seconds();
        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_a_posting_no_handler_sends_fails_instead_of_staying_in_progress(): void
    {
        $posting = FinancieroPosting::create([
            'postable_type' => $this->payment->agreement->getMorphClass(),
            'postable_id' => $this->payment->agreement_id,
            'operation' => FinancieroPostingOperation::VOUCHER,
            'status' => FinancieroPostingStatus::PENDING,
            'idempotency_key' => 'unsupported',
        ]);

        ProcessFinancieroPosting::dispatchSync($posting);

        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->fresh()->status);
        $this->assertSame('failed', $posting->attemptLog()->sole()->outcome);
    }

    public function test_a_document_that_cannot_mirror_the_outcome_does_not_hide_it(): void
    {
        $this->mock(AgreementPaymentVoucherHandler::class, function ($mock): void {
            $mock->shouldReceive('supports')->andReturnTrue();
            $mock->shouldReceive('send')->once()->andThrow(new RuntimeException('Financiero refused'));
            $mock->shouldReceive('send')->once()->andReturn(['ok' => true]);
            $mock->shouldReceive('recordOutcome')->twice()->andThrow(new RuntimeException('column gone'));
        });

        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER)->refresh();
        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->status);
        $this->assertSame('Financiero refused', $posting->last_error);

        ProcessFinancieroPosting::dispatchSync($posting);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_reversing_after_a_retry_that_has_not_started_still_reverses_the_first_attempt(): void
    {
        Http::fake(['*' => Http::sequence()->push(null, 500)->push(['ok' => true])]);
        $posting = app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER);
        Queue::fake();
        $posting->refresh()->update(['status' => FinancieroPostingStatus::PENDING]);

        $this->actingAs($this->payment->officeUser, 'office');
        $this->payment->reverse();

        $reversal = FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->sole();
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $posting->fresh()->status);

        $this->travel(FinancieroPosting::STALE_AFTER_MINUTES + 1)->minutes();
        $this->runJob($posting);
        $this->runJob($reversal);

        $this->assertSame(FinancieroPostingStatus::POSTED, $reversal->fresh()->status);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'agreement-payment-voucher-reversal'));
    }

    private function runJob(FinancieroPosting $posting): ProcessFinancieroPosting
    {
        $job = (new ProcessFinancieroPosting($posting))->withFakeQueueInteractions();
        $job->handle(app(FinancieroPostingHandlers::class), app(FinancieroPostingOrder::class));

        return $job;
    }
}

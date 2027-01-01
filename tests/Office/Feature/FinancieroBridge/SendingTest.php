<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\BridgeMaintenance;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\AgreementPaymentVoucherHandler;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

/**
 * What becomes of a message when Financiero does not simply take it: when it is
 * tried again and with which content, what stops the entity, and what waits.
 * Jobs are run by hand, so each test decides when.
 */
class SendingTest extends TenantTestCase
{
    use MakesYearAmounts;

    /** @var list<array<string, mixed>> The messages Financiero received, without the health checks */
    private array $received = [];

    /** @var Closure(Request): PromiseInterface */
    private Closure $answer;

    /** @var array<string, mixed> */
    private array $health = ['ok' => true, 'outcome' => 'ready', 'status' => 'ok', 'contract' => 1, 'capabilities' => ['booking_cycles', 'electronic_reversal']];

    private int $healthChecks = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->financieroSpeaks();
        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');
        $this->updateEntitySettings(['bank_account' => '111005']);

        Queue::fake();
        $this->accepts();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/health')) {
                $this->healthChecks++;

                return Http::response($this->health);
            }

            $this->received[] = $request->data();

            return ($this->answer)($request);
        });
    }

    public function test_a_temporary_problem_is_tried_again_later_and_later_without_limit(): void
    {
        $this->freezeSecond();
        $posting = $this->voucher();
        $this->refuses('temporary.internal', 500);

        foreach ([30, 120, 600, 1800, 3600, 3600, 3600] as $attempt => $seconds) {
            Queue::fake();
            $this->runJob($posting);

            $posting->refresh();
            $this->assertSame([FinancieroPostingStatus::PENDING, $attempt + 1], [$posting->status, $posting->attempts]);
            $this->assertEqualsWithDelta($seconds, now()->diffInSeconds($posting->next_attempt_at), 1);
            $this->assertEqualsWithDelta($seconds, Queue::pushed(ProcessFinancieroPosting::class)->sole()->delay, 1);

            // A job that comes early sends nothing, and leaves one for when it is time.
            Queue::fake();
            $this->runJob($posting);
            $this->assertCount($attempt + 1, $this->received);
            Queue::assertPushed(ProcessFinancieroPosting::class, 1);

            $this->travelTo($posting->next_attempt_at);
        }

        $firstFailure = $posting->first_failed_at;
        $this->accepts();
        $this->runJob($posting);

        $posting->refresh();
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
        $this->assertNotNull($firstFailure);
        $this->assertSame([null, null, null, null], [$posting->first_failed_at, $posting->error_code, $posting->last_error, $posting->next_attempt_at]);
        $this->assertNotNull(FinancieroBridgeState::current()->last_success_at);
        $this->assertCount(1, collect(Http::recorded(fn (Request $request) => ! str_ends_with($request->url(), '/health')))->map(fn (array $call) => $call[0]->header('X-Correlation-Id')[0])->unique());
    }

    public function test_financieros_own_waiting_time_wins(): void
    {
        $this->freezeSecond();
        $posting = $this->voucher();
        $this->answer = fn () => Http::response(['ok' => false, 'code' => 'temporary.rate_limited', 'message' => 'Espere.'], 429, ['Retry-After' => '700']);

        $this->runJob($posting);

        $this->assertEqualsWithDelta(700, now()->diffInSeconds($posting->fresh()->next_attempt_at), 1);
    }

    public function test_after_an_answer_was_lost_the_same_content_goes_out_until_the_outcome_is_known(): void
    {
        $posting = $this->voucher();
        $this->answer = fn () => throw new ConnectionException('timed out');
        $this->runJob($posting);
        $this->assertSame('temporary.unreachable', $posting->fresh()->error_code);

        // What it would send now is another content, which Financiero would refuse.
        $this->updateEntitySettings(['bank_account' => '999999']);
        $this->refuses('config.token_invalid', 403);
        $this->travel(1)->minutes();
        $this->runJob($posting);
        $this->assertTrue($posting->fresh()->may_be_booked);

        $this->accepts();
        $this->travel(6)->minutes();
        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
        $this->assertCount(3, $this->received);
        $this->assertSame('111005', $this->received[0]['debit_account']);
        $this->assertSame([$this->received[0], $this->received[0]], [$this->received[1], $this->received[2]]);
    }

    public function test_a_retry_of_the_same_content_may_name_another_person(): void
    {
        $posting = $this->voucher();
        $this->answer = fn () => throw new ConnectionException('timed out');
        $this->runJob($posting);
        $hash = $posting->fresh()->content_hash;

        $this->accepts();
        $this->travel(1)->minutes();
        $this->runJob($posting, OfficeUserFactory::new()->create(['identification_number' => '2020'])->id);

        $this->assertSame(['1010', '2020'], array_column($this->received, 'user_document'));
        $this->assertSame($hash, $posting->fresh()->content_hash);
    }

    public function test_a_refused_content_is_built_again_once_it_is_corrected(): void
    {
        $posting = $this->voucher();
        $this->refuses('data.payload_invalid', 422);
        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->fresh()->status);
        $this->assertFalse($posting->fresh()->may_be_booked);

        $this->updateEntitySettings(['bank_account' => '999999']);
        $this->accepts();
        $posting->fresh()->update(['status' => FinancieroPostingStatus::PENDING]);
        $this->runJob($posting);

        $this->assertSame(['111005', '999999'], array_column($this->received, 'debit_account'));
    }

    public function test_only_an_answer_that_proves_nothing_was_booked_forgets_an_earlier_try(): void
    {
        $posting = $this->voucher();

        foreach (['data.idempotency_conflict' => true, 'data.amount_mismatch' => false, 'config.accounts_missing' => false, 'config.token_invalid' => true, 'temporary.internal' => true] as $code => $mayBeBooked) {
            $posting->fresh()->update(['status' => FinancieroPostingStatus::PENDING, 'next_attempt_at' => null, 'may_be_booked' => true]);
            FinancieroBridgeState::current()->update(['paused_at' => null, 'paused_by_posting_id' => null]);
            $this->refuses($code, 422);
            $this->runJob($posting);

            $this->assertSame($mayBeBooked, $posting->fresh()->may_be_booked, $code);
        }
    }

    public function test_an_old_financiero_compares_nothing_so_the_content_is_built_again(): void
    {
        $this->financieroSpeaks(contract: 0);
        $posting = $this->voucher();
        $this->answer = fn () => Http::response(['error' => 'La cuenta no existe'], 422);
        $this->runJob($posting);
        $this->assertTrue($posting->fresh()->may_be_booked);

        $this->updateEntitySettings(['bank_account' => '999999']);
        $this->answer = fn () => Http::response(['ok' => true, 'id_recibos' => [1]]);
        $posting->fresh()->update(['status' => FinancieroPostingStatus::PENDING]);
        $this->runJob($posting);

        $this->assertSame(['111005', '999999'], array_column($this->received, 'debit_account'));
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_what_a_dead_worker_left_is_sent_again_as_it_was(): void
    {
        $posting = $this->voucher();
        $this->answer = fn () => throw new ConnectionException('timed out');
        $this->runJob($posting);
        $posting->fresh()->update(['status' => FinancieroPostingStatus::PROCESSING, 'next_attempt_at' => null]);
        $this->updateEntitySettings(['bank_account' => '999999']);
        $this->accepts();
        $this->travel(16)->minutes();
        Queue::fake();

        app()->call([new BridgeMaintenance($this->tenant->id), 'handle']);
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
        $this->runJob($posting);

        $this->assertSame(['111005', '111005'], array_column($this->received, 'debit_account'));
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_a_misconfigured_financiero_stops_the_entity_until_the_same_message_gets_through(): void
    {
        [$first, $second] = [$this->voucher(), $this->voucher()];
        $this->refuses('config.accounts_missing', 422);
        $this->runJob($first);

        $state = FinancieroBridgeState::current();
        $this->assertTrue($state->isPaused());
        $this->assertTrue($state->isStopped());
        $this->assertSame(['config.accounts_missing', $first->id], [$state->paused_code, $state->paused_by_posting_id]);
        // Not a try of the message, though its attempt stays on record.
        $this->assertSame([FinancieroPostingStatus::PENDING, 0], [$first->fresh()->status, $first->fresh()->attempts]);
        $this->assertSame(1, $first->attemptLog()->count());
        $this->assertNotNull($first->fresh()->first_failed_at);

        $this->runJob($second);
        $this->assertCount(1, $this->received);
        $this->assertSame(0, $second->fresh()->attempts);

        // Not before its time, and nothing else with it.
        Queue::fake();
        $this->assertSame(0, app(FinancieroPostingDispatcher::class)->dispatchDue(minutes: 0));
        app(FinancieroPostingDispatcher::class)->probe();
        Queue::assertNothingPushed();

        // Financiero not answering says nothing about its accounts.
        $this->travel(5)->minutes();
        app(FinancieroPostingDispatcher::class)->probe();
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($first));
        $this->answer = fn () => throw new ConnectionException('timed out');
        $this->runJob($first);
        $this->assertTrue($state->fresh()->isPaused());

        // The probe does not wait for the message's own next try.
        $this->assertTrue($first->fresh()->next_attempt_at->isFuture());
        $this->accepts();
        Queue::fake();
        $this->runJob($first);

        $this->assertSame(FinancieroPostingStatus::POSTED, $first->fresh()->status);
        $this->assertFalse($state->fresh()->isPaused());
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($second));
        $this->runJob($second);
        $this->assertSame(FinancieroPostingStatus::POSTED, $second->fresh()->status);
    }

    public function test_a_pause_ends_when_the_message_that_caused_it_will_never_be_sent(): void
    {
        [$first, $second] = [$this->voucher(), $this->voucher()];
        $this->refuses('config.token_invalid', 403);
        $this->runJob($first);
        $first->fresh()->update(['status' => FinancieroPostingStatus::SKIPPED]);
        $this->travel(5)->minutes();
        Queue::fake();

        app(FinancieroPostingDispatcher::class)->probe();

        $this->assertFalse(FinancieroBridgeState::current()->isPaused());
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($second));

        // Still broken: the next message finds out, and loses no try either.
        $this->runJob($second);
        $this->assertSame($second->id, FinancieroBridgeState::current()->paused_by_posting_id);
        $this->assertSame(0, $second->fresh()->attempts);
    }

    public function test_what_an_old_financiero_cannot_take_waits_until_it_says_it_can(): void
    {
        $this->financieroSpeaks(contract: 0);
        $payment = $this->electronicPayment();
        $this->answer = fn () => Http::response(['ok' => true]);
        $voucher = app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);
        $this->runJob($voucher);
        $reversal = app(FinancieroPostingRecorder::class)->withdraw($payment);
        $again = app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        $this->runJob($reversal);
        $this->runJob($again);

        $this->assertCount(1, $this->received);
        $this->assertSame([FinancieroPostingStatus::WAITING, 'electronic_reversal', 0], [$reversal->fresh()->status, $reversal->fresh()->capability, $reversal->fresh()->attempts]);
        $this->assertSame([FinancieroPostingStatus::WAITING, 'booking_cycles'], [$again->fresh()->status, $again->fresh()->capability]);
        $this->assertFalse(FinancieroBridgeState::current()->isPaused());

        // The sweep notices the update by itself.
        $this->travel(6)->minutes();
        Queue::fake();
        app()->call([new BridgeMaintenance($this->tenant->id), 'handle']);

        $this->assertSame(1, FinancieroBridgeState::current()->contract);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($reversal));
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($again));

        $this->accepts();
        $this->runJob($reversal);
        $this->runJob($again);
        $this->assertSame([0, 0, 1], array_column($this->received, 'booking_cycle'));
        $this->assertSame([FinancieroPostingStatus::POSTED], FinancieroPosting::pluck('status')->unique()->all());
    }

    #[DataProvider('missingEndpoints')]
    public function test_an_endpoint_an_old_financiero_lacks_makes_the_message_wait_without_stopping_the_entity(int $status, array $headers): void
    {
        $this->financieroSpeaks(contract: 0);
        $this->health = ['status' => 'ok'];
        $posting = $this->voucher();
        $this->answer = fn () => Http::response('', $status, $headers);

        $this->runJob($posting);

        $posting->refresh();
        $this->assertSame([FinancieroPostingStatus::WAITING, 'config.endpoint_missing'], [$posting->status, $posting->error_code]);
        $this->assertFalse(FinancieroBridgeState::current()->isPaused());
        $this->assertSame(1, $this->healthChecks);

        $this->financieroSpeaks();
        $this->accepts();
        $this->assertSame(1, app(FinancieroPostingDispatcher::class)->releaseWaiting());
        $this->runJob($posting);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    /**
     * @return array<string, array{int, array<string, string>}>
     */
    public static function missingEndpoints(): array
    {
        return ['redirect' => [302, ['Location' => 'http://financiero.test/principal/inicio']], '404 page' => [404, []]];
    }

    public function test_a_financiero_nobody_asked_yet_is_asked_before_the_first_message(): void
    {
        $this->financieroSpeaks(contract: null);

        $this->runJob($this->voucher());
        $this->runJob($this->voucher());

        $this->assertSame(1, $this->healthChecks);
        $this->assertSame(1, FinancieroBridgeState::current()->contract);
        $this->assertCount(2, $this->received);
    }

    public function test_an_update_is_noticed_in_the_first_answer(): void
    {
        $this->financieroSpeaks(contract: 0);

        $posting = $this->voucher();
        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
        $this->assertSame(1, FinancieroBridgeState::current()->contract);
    }

    public function test_a_reversal_done_by_hand_lets_the_next_voucher_go(): void
    {
        $payment = $this->agreementPayment();
        $recorder = app(FinancieroPostingRecorder::class);
        $voucher = $recorder->queue($payment, FinancieroPostingOperation::VOUCHER);
        $this->runJob($voucher);
        $reversal = $recorder->withdraw($payment);
        $this->refuses('data.period_closed', 422);
        $this->runJob($reversal);
        $again = $recorder->queue($payment, FinancieroPostingOperation::VOUCHER);
        $this->accepts();
        $this->runJob($again);
        $this->assertCount(2, $this->received);
        Queue::fake();

        $this->post(route('office.treasury.financiero_postings.resolve', $reversal), ['financiero_reference' => 'NC-1'])->assertSessionHas('office.success');

        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($again));
        $this->runJob($again);
        $this->assertSame(1, last($this->received)['booking_cycle']);
        $this->assertSame(FinancieroPostingStatus::POSTED, $again->fresh()->status);
    }

    public function test_withdrawing_what_staff_booked_by_hand_asks_them_to_undo_it_by_hand(): void
    {
        $payment = $this->agreementPayment();
        $recorder = app(FinancieroPostingRecorder::class);
        $voucher = $recorder->queue($payment, FinancieroPostingOperation::VOUCHER);
        $voucher->update(['status' => FinancieroPostingStatus::RESOLVED, 'financiero_reference' => ['manual_reference' => 'RC-1']]);

        $reversal = $recorder->withdraw($payment);

        $this->assertSame([FinancieroPostingStatus::MANUAL_REQUIRED, FinancieroPostingOperation::VOUCHER_REVERSAL, 0], [$reversal->status, $reversal->operation, $reversal->booking_cycle]);
        $this->assertSame('RC-1', $reversal->financiero_reference['manual_reference']);
        $this->assertTrue($reversal->isResolvable());
        $this->assertSame([], $this->received);
    }

    public function test_a_waiting_message_nobody_sent_is_called_off_with_its_document(): void
    {
        $posting = $this->voucher();
        $posting->update(['status' => FinancieroPostingStatus::WAITING, 'capability' => 'booking_cycles']);

        $this->assertNull(app(FinancieroPostingRecorder::class)->withdraw($posting->loadPostable()));

        $this->assertSame(FinancieroPostingStatus::SKIPPED, $posting->fresh()->status);
    }

    public function test_what_takes_longer_than_an_hour_is_shown_to_staff(): void
    {
        $this->refuses('temporary.internal', 500);
        $posting = $this->voucher();
        $this->runJob($posting);
        $waiting = $this->voucher();
        $waiting->update(['status' => FinancieroPostingStatus::WAITING]);
        $this->assertSame(0, FinancieroPosting::needingAttention()->count());
        $this->assertTrue(FinancieroBridgeState::current()->isStopped(), 'No worker has ever been seen.');

        FinancieroBridgeState::current()->update(['worker_seen_at' => now()->addMinutes(61)]);
        $this->assertFalse(FinancieroBridgeState::current()->isStopped());

        $this->travel(61)->minutes();

        $this->assertEqualsCanonicalizing([$posting->id, $waiting->id], FinancieroPosting::needingAttention()->pluck('id')->all());
        $this->assertTrue(FinancieroBridgeState::current()->isStopped());
    }

    public function test_an_answer_that_comes_after_another_worker_took_over_does_not_undo_its_outcome(): void
    {
        $posting = $this->voucher();
        $this->answer = function () use ($posting) {
            $posting->fresh()->update(['status' => FinancieroPostingStatus::POSTED, 'attempts' => 2]);

            throw new ConnectionException('timed out');
        };
        Queue::fake();

        $this->runJob($posting);

        $this->assertSame([FinancieroPostingStatus::POSTED, null], [$posting->fresh()->status, $posting->fresh()->error_code]);
        $this->assertSame('temporary.unreachable', $posting->attemptLog()->sole()->error_code);
        Queue::assertNothingPushed();
    }

    /**
     * @param  Closure(): PromiseInterface  $answer
     */
    #[DataProvider('unsuccessfulAnswers')]
    public function test_a_document_withdrawn_while_its_voucher_is_being_sent_leaves_it_to_the_reversal(Closure $answer): void
    {
        $posting = $this->voucher();
        $reversal = null;
        $this->answer = function () use ($posting, $answer, &$reversal) {
            $reversal = app(FinancieroPostingRecorder::class)->withdraw($posting->loadPostable());
            Queue::fake();

            return $answer();
        };

        $this->runJob($posting);

        $this->assertSame(FinancieroPostingOperation::VOUCHER_REVERSAL, $reversal?->operation);
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $posting->fresh()->status);
        $this->assertFalse(FinancieroBridgeState::current()->isPaused());

        // The voucher may still be running in Financiero, so its reversal waits.
        $next = Queue::pushed(ProcessFinancieroPosting::class)->sole();
        $this->assertSame(FinancieroPostingOperation::VOUCHER_REVERSAL, $next->posting->operation);
        $this->assertEqualsWithDelta(FinancieroPosting::STALE_AFTER_MINUTES * 60, $next->delay, 5);
    }

    /**
     * @return array<string, array{Closure}>
     */
    public static function unsuccessfulAnswers(): array
    {
        $refusal = fn (string $code, int $status): array => [fn () => Http::response(['ok' => false, 'outcome' => null, 'code' => $code, 'message' => 'No.'], $status)];

        return [
            'lost' => [fn () => throw new ConnectionException('timed out')],
            'the reversal got there first' => $refusal('data.booking_reversed', 409),
            'not set up' => $refusal('config.token_invalid', 403),
        ];
    }

    public function test_a_message_has_thirty_seconds_and_five_to_connect(): void
    {
        $limits = [];
        Http::swap(new HttpFactory);
        Http::fake(function (Request $request, array $options) use (&$limits) {
            $limits = [$options['connect_timeout'], $options['timeout'], $options['allow_redirects']];

            return Http::response(['ok' => true, 'outcome' => 'booked', 'code' => null]);
        });

        $this->runJob($this->voucher());

        $this->assertSame([5, 30, false], $limits);
    }

    public function test_an_error_of_ams_itself_does_not_end_a_pause(): void
    {
        $posting = $this->voucher();
        $this->refuses('config.token_invalid', 403);
        $this->runJob($posting);
        Exceptions::fake();
        $this->mock(AgreementPaymentVoucherHandler::class, function ($mock): void {
            $mock->shouldReceive('supports')->andReturnTrue();
            $mock->shouldReceive('message')->andThrow(new RuntimeException('broken'));
            $mock->shouldReceive('recordOutcome');
        });

        $this->runJob($posting);

        $this->assertSame('temporary.internal', $posting->fresh()->error_code);
        $this->assertTrue(FinancieroBridgeState::current()->isPaused());
    }

    public function test_a_payment_does_not_keep_one_entry_per_failed_try(): void
    {
        $payment = $this->electronicPayment();
        $posting = app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);
        $kept = fn (): array => collect($payment->fresh()->service_data)->pluck('data')->map(fn (array $data): array => [$data['posted'], $data['error'] ?? null])->all();

        $this->refuses('temporary.internal', 500);
        foreach (range(1, 3) as $try) {
            $posting->fresh()->update(['next_attempt_at' => null]);
            $this->runJob($posting);
        }
        $this->assertSame([[false, 'No.']], $kept());

        $this->accepts();
        $posting->fresh()->update(['next_attempt_at' => null]);
        $this->runJob($posting);
        $this->assertSame([[false, 'No.'], [true, null]], $kept());
    }

    public function test_a_voucher_due_again_after_its_document_is_restored_starts_clean(): void
    {
        $payment = $this->agreementPayment();
        $recorder = app(FinancieroPostingRecorder::class);
        $voucher = $recorder->queue($payment, FinancieroPostingOperation::VOUCHER);
        $this->refuses('config.accounts_missing', 422);
        $this->runJob($voucher);
        $this->assertNull($recorder->withdraw($payment));

        $again = $recorder->queue($payment, FinancieroPostingOperation::VOUCHER)->fresh();

        $this->assertTrue($again->is($voucher));
        $this->assertSame([FinancieroPostingStatus::PENDING, null, null, null], [$again->status, $again->first_failed_at, $again->error_code, $again->last_error]);
    }

    public function test_withdrawing_what_a_rebuilt_failure_may_have_booked_takes_a_reversal_even_while_it_is_retried(): void
    {
        $payment = $this->agreementPayment();
        $recorder = app(FinancieroPostingRecorder::class);
        $voucher = $recorder->adopt($payment, FinancieroPostingOperation::VOUCHER, FinancieroPostingStatus::FAILED, ['last_error' => 'timed out']);
        $this->assertSame('data.unclassified', $voucher->error_code);

        $this->post(route('office.treasury.financiero_postings.retry', $voucher))->assertSessionHas('office.success');
        $this->assertSame(FinancieroPostingStatus::PENDING, $voucher->fresh()->status);

        $this->assertSame(FinancieroPostingOperation::VOUCHER_REVERSAL, $recorder->withdraw($payment)?->operation);
    }

    public function test_withdrawing_what_an_old_job_was_still_to_send_takes_a_reversal(): void
    {
        $payment = $this->agreementPayment();
        $recorder = app(FinancieroPostingRecorder::class);
        $recorder->adopt($payment, FinancieroPostingOperation::VOUCHER, FinancieroPostingStatus::EXTERNAL);
        $recorder->queueFromLegacyJob($payment, FinancieroPostingOperation::VOUCHER);

        $this->assertSame(FinancieroPostingOperation::VOUCHER_REVERSAL, $recorder->withdraw($payment)?->operation);
    }

    private function voucher(): FinancieroPosting
    {
        return app(FinancieroPostingRecorder::class)->queue($this->agreementPayment(), FinancieroPostingOperation::VOUCHER);
    }

    private function agreementPayment(): AgreementPayment
    {
        $agreement = Agreement::create(['consecutive' => Agreement::count() + 1, 'total_amount' => 600, 'year_amounts' => $this->yearAmounts(600), 'years' => [2024], 'agreed_at' => now()]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $payment = AgreementPayment::record($agreement, [$installment->id => 600], syncToFinanciero: false);
        FinancieroPosting::query()->where('postable_id', $payment->id)->delete();

        return $payment;
    }

    private function electronicPayment(): ElectronicPayment
    {
        $invoice = Invoice::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()]);

        return ElectronicPayment::create(['status' => 'succeeded', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass()]);
    }

    private function accepts(): void
    {
        $this->answer = fn (Request $request) => Http::response(['ok' => true, 'outcome' => str_ends_with($request->url(), '-reversal') ? 'reversed' : 'booked', 'code' => null, 'message' => 'Hecho.']);
    }

    private function refuses(string $code, int $status): void
    {
        $this->answer = fn () => Http::response(['ok' => false, 'outcome' => null, 'code' => $code, 'message' => 'No.'], $status);
    }

    private function runJob(FinancieroPosting $posting, ?string $triggeredBy = null): void
    {
        app()->call([(new ProcessFinancieroPosting($posting, $triggeredBy))->withFakeQueueInteractions(), 'handle']);
    }
}

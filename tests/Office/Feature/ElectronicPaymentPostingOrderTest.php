<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingOrder;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

/**
 * An electronic payment can leave SUCCEEDED and come back at any moment of its
 * voucher's life. Whatever happens in between, Financiero must end up holding a
 * booking exactly when the payment is succeeded.
 *
 * Financiero is played by a small stand-in that follows the booking cycle
 * contract; jobs are run by hand so each test decides when.
 */
class ElectronicPaymentPostingOrderTest extends TenantTestCase
{
    use MakesYearAmounts;

    /** The latest booking Financiero holds: its cycle and whether it was reversed. */
    private ?array $booking = null;

    /** How Financiero answers: `ok`, `error` (refuses), `config` (refuses the token), `timeout` (books, but AMS never hears), `redirect` or `html` (it is not there), or `unconfirmed` (no outcome). */
    private string $financiero = 'ok';

    /** @var list<array{Request, int}> Calls AMS gave up on that Financiero is still working on, and when they finish */
    private array $inFlight = [];

    /** @var list<string> */
    private array $calls = [];

    private ?Closure $duringCall = null;

    /** The only user with the accounting period open, when it is closed for everyone else. */
    private ?string $periodOpenFor = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();
        $this->financieroSpeaks();

        Queue::fake();
        Http::fake(function (Request $request) {
            if (! str_contains($request->url(), 'voucher')) {
                return Http::response(['ok' => true, 'outcome' => 'ready', 'contract' => 1, 'capabilities' => ['booking_cycles', 'electronic_reversal']]);
            }

            $this->finishInFlightCalls();
            $this->calls[] = (str_ends_with($request->url(), '-reversal') ? 'reversal' : 'voucher').':'.$request['booking_cycle'];
            $hook = $this->duringCall;
            $this->duringCall = null;
            $hook && $hook();

            if ($this->financiero === 'timeout') {
                $this->inFlight[] = [$request, now()->addMinutes(10)->timestamp];

                throw new ConnectionException('timed out');
            }

            if ($this->periodOpenFor !== null && str_ends_with($request->url(), '-reversal') && ($request->data()['user_document'] ?? null) !== $this->periodOpenFor) {
                return $this->refusal(422, 'data.period_closed');
            }

            return match ($this->financiero) {
                'error' => $this->refusal(422, 'data.period_closed'),
                'config' => $this->refusal(403, 'config.token_invalid'),
                'redirect' => Http::response('', 302, ['Location' => 'http://financiero.test/principal/inicio']),
                'html' => Http::response('<html><body>Login</body></html>', 200, ['Content-Type' => 'text/html']),
                'unconfirmed' => Http::response(['ok' => true]),
                default => $this->answer($this->apply($request)),
            };
        });
    }

    #[DataProvider('payables')]
    public function test_a_booked_payment_is_reversed_and_booked_again_in_the_next_cycle(string $kind): void
    {
        $payment = $this->payment($kind);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->runPending();

        $this->assertNotBooked();
        $this->assertSame(0, FinancieroPosting::where('operation', FinancieroPostingOperation::MANUAL_BOOKING)->count());

        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0', 'voucher:1'], $this->calls);
        $this->assertBooked(1);
        $this->assertSame([FinancieroPostingStatus::POSTED], $this->bookings()->pluck('status')->unique()->all());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/electronic-payment-voucher-reversal')
            && $request->data() === ['electronic_payment_id' => $payment->id, 'booking_cycle' => 0]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), $kind === 'ica' ? '/api/ica-electronic-payment-voucher' : '/api/electronic-payment-voucher')
            && $request['booking_cycle'] === 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function payables(): array
    {
        return ['invoice' => ['invoice'], 'authorized invoice' => ['authorized_invoice'], 'ICA' => ['ica']];
    }

    public function test_a_voucher_that_never_started_is_called_off_without_telling_financiero(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->runPending();

        $this->assertSame([], $this->calls);
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $this->bookings()->sole()->status);

        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();

        $this->assertSame(['voucher:0'], $this->calls);
        $this->assertBooked(0);
    }

    public function test_a_withdrawal_while_the_voucher_is_being_sent_waits_for_it(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $voucher = $this->bookings()->sole();

        $this->duringCall = function () use ($payment): void {
            $payment->updateStatus(TransactionStatus::CANCELLED);
            $this->runJob($this->reversal(0));
            $this->assertComesBackIn($this->reversal(0), FinancieroPostingOrder::IN_FLIGHT_MINUTES * 60);
        };
        $this->runJob($voucher);

        $this->assertSame(['voucher:0'], $this->calls);
        $this->assertSame(FinancieroPostingStatus::POSTED, $voucher->fresh()->status);
        $this->assertSame(FinancieroPostingStatus::PENDING, $this->reversal(0)->status);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($this->reversal(0)) && $job->delay === 0);

        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0'], $this->calls);
        $this->assertNotBooked();
    }

    public function test_success_again_while_the_voucher_is_being_sent_still_goes_through_the_reversal(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->duringCall = function () use ($payment): void {
            $payment->updateStatus(TransactionStatus::CANCELLED);
            $payment->updateStatus(TransactionStatus::SUCCEEDED);
            $this->runJob($this->voucher(1));
        };
        $this->runJob($this->voucher(0));
        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0', 'voucher:1'], $this->calls);
        $this->assertBooked(1);
    }

    public function test_a_voucher_that_timed_out_is_not_reversed_until_it_can_no_longer_land(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->financiero = 'timeout';
        $this->runJob($this->voucher(0));
        $this->financiero = 'ok';
        $payment->updateStatus(TransactionStatus::CANCELLED);

        $this->runJob($this->reversal(0));

        $this->assertSame(['voucher:0'], $this->calls);
        $this->assertComesBackIn($this->reversal(0), FinancieroPostingOrder::IN_FLIGHT_MINUTES * 60);

        $this->travel(FinancieroPostingOrder::IN_FLIGHT_MINUTES + 1)->minutes();
        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0'], $this->calls);
        $this->assertNotBooked();
    }

    public function test_a_failed_voucher_is_not_sent_again_once_the_payment_is_withdrawn(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->financiero = 'error';
        $this->runJob($this->voucher(0));
        $this->financiero = 'ok';
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        // A job of the first voucher, late.
        $this->runJob($this->voucher(0));
        $this->assertSame(['voucher:0'], $this->calls);
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $this->voucher(0)->status);

        $this->travel(20)->minutes();
        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0', 'voucher:1'], $this->calls);
        $this->assertBooked(1);
    }

    public function test_a_failed_reversal_holds_the_next_voucher_back_until_it_is_retried(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->financiero = 'error';
        $this->runJob($this->reversal(0));
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->financiero = 'ok';
        $this->runJob($this->voucher(1));

        $this->assertSame(['voucher:0', 'reversal:0'], $this->calls);
        $this->assertTrue($this->reversal(0)->isRetryable());
        $this->assertStringContainsString('data.period_closed', $this->reversal(0)->last_error);
        $this->assertSame([$this->reversal(0)->id], FinancieroPosting::needingAttention()->pluck('id')->all());

        $this->reversal(0)->update(['status' => FinancieroPostingStatus::PENDING]);
        $this->runJob($this->reversal(0));
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($this->voucher(1)));
        $this->runPending();

        $this->assertBooked(1);
    }

    public function test_a_reversal_in_a_closed_period_is_completed_by_staff_who_have_it_open(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->periodOpenFor = '1010';

        $this->runJob($this->reversal(0));
        $this->assertSame(FinancieroPostingStatus::FAILED, $this->reversal(0)->status);

        $this->retryAs(OfficeUserFactory::new()->create(['identification_number' => '2020']), $this->reversal(0));
        $this->assertSame(FinancieroPostingStatus::FAILED, $this->reversal(0)->status);

        $this->retryAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), $this->reversal(0));
        $this->assertSame(FinancieroPostingStatus::POSTED, $this->reversal(0)->status);
        $this->assertNotBooked();

        $sent = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '-reversal'))->map(fn (array $call) => $call[0]->data())->all();
        $base = ['electronic_payment_id' => $payment->id, 'booking_cycle' => 0];
        $this->assertSame([$base, [...$base, 'user_document' => '2020'], [...$base, 'user_document' => '1010']], array_values($sent));
    }

    public function test_a_retry_by_staff_without_an_identification_names_nobody(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->financiero = 'error';
        $this->runJob($this->reversal(0));
        $this->financiero = 'ok';

        $this->retryAs(OfficeUserFactory::new()->create(['identification_number' => null]), $this->reversal(0));

        $this->assertNotBooked();
        Http::assertNotSent(fn (Request $request) => array_key_exists('user_document', $request->data()));
    }

    #[DataProvider('answersThatConfirmNoReversal')]
    public function test_a_reversal_financiero_does_not_confirm_is_tried_again_and_holds_the_next_voucher_back(string $answer, string $kind): void
    {
        $payment = $this->payment($kind);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->financiero = $answer;
        $this->runJob($this->reversal(0));

        $this->assertSame(FinancieroPostingStatus::PENDING, $this->reversal(0)->status);
        $this->assertSame('temporary.unreadable', $this->reversal(0)->error_code);
        $this->assertNotEmpty($this->reversal(0)->last_error);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'principal/inicio'));
        $kind === 'ica' && $this->assertSame(900, $payment->payable->fresh()->financiero_receipt_id);

        $this->financiero = 'ok';
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();

        $this->assertSame(['voucher:0', 'reversal:0'], $this->calls);
        $this->assertSame(FinancieroPostingStatus::PENDING, $this->voucher(1)->status);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function answersThatConfirmNoReversal(): array
    {
        return [
            'redirect' => ['redirect', 'invoice'],
            'HTML page' => ['html', 'invoice'],
            'JSON without an outcome' => ['unconfirmed', 'invoice'],
            'HTML page, ICA' => ['html', 'ica'],
        ];
    }

    #[DataProvider('answersThatConfirmNoBooking')]
    public function test_a_voucher_financiero_does_not_confirm_is_tried_again(string $answer, string $kind): void
    {
        $this->payment($kind)->updateStatus(TransactionStatus::SUCCEEDED);
        $this->financiero = $answer;
        $this->runJob($this->voucher(0));

        $this->assertSame(FinancieroPostingStatus::PENDING, $this->voucher(0)->status);
        $this->assertSame('temporary.unreadable', $this->voucher(0)->error_code);

        $this->financiero = 'ok';
        $this->travel(1)->minutes();
        $this->runJob($this->voucher(0));

        $this->assertSame(FinancieroPostingStatus::POSTED, $this->voucher(0)->status);
        $this->assertBooked(0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function answersThatConfirmNoBooking(): array
    {
        return [
            'redirect' => ['redirect', 'invoice'],
            'HTML page' => ['html', 'invoice'],
            'redirect, ICA' => ['redirect', 'ica'],
            'HTML page, ICA' => ['html', 'ica'],
        ];
    }

    public function test_replays_change_nothing(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->runPending();

        foreach ($this->bookings()->get() as $posting) {
            $this->runJob($posting);
        }

        $this->assertSame(['voucher:0', 'reversal:0'], $this->calls);
        $this->assertSame(2, $this->bookings()->count());
        $this->assertNotBooked();
    }

    public function test_a_payment_booked_before_the_posting_log_is_reversed_too(): void
    {
        $payment = $this->payment();
        $payment->forceFill(['status' => TransactionStatus::SUCCEEDED])->save();
        $this->booking = ['cycle' => 0, 'reversed' => false];

        $payment->updateStatus(TransactionStatus::CANCELLED);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();

        $this->assertSame(['reversal:0', 'voucher:1'], $this->calls);
        $this->assertBooked(1);
    }

    public function test_a_voucher_financiero_says_was_reversed_is_a_failure_not_a_booking(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->booking = ['cycle' => 0, 'reversed' => true];

        $this->runJob($this->voucher(0));

        $this->assertSame(FinancieroPostingStatus::FAILED, $this->voucher(0)->status);
        $this->assertSame('data.booking_reversed', $this->voucher(0)->error_code);
    }

    public function test_a_job_from_before_the_posting_log_does_not_book_a_withdrawn_payment(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->updateStatus(TransactionStatus::CANCELLED);

        app()->call([new PostElectronicPaymentVoucher($payment), 'handle']);
        $this->runPending();

        $this->assertSame([], $this->calls);
    }

    #[DataProvider('annullableInvoices')]
    public function test_a_payment_of_an_invoice_annulled_meanwhile_is_still_booked_and_reversed(string $kind): void
    {
        $payment = $this->payment($kind);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->payable->fresh()->forceFill(['annulled_at' => now()])->save();

        $this->runJob($this->voucher(0));

        $this->assertSame(FinancieroPostingStatus::POSTED, $this->voucher(0)->status);
        $this->assertBooked(0);

        $payment->fresh()->updateStatus(TransactionStatus::CANCELLED);
        $this->runPending();

        $this->assertNotBooked();
        $this->assertNull($payment->fresh()->settledPayable()->paid_at);

        // The gateway confirms it after all, with the invoice still annulled.
        $payment->fresh()->updateStatus(TransactionStatus::SUCCEEDED);
        $this->runPending();

        $this->assertBooked(1);
        $this->assertSame(0, FinancieroPosting::needingAttention()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function annullableInvoices(): array
    {
        return ['invoice' => ['invoice'], 'authorized invoice' => ['authorized_invoice']];
    }

    public function test_a_payment_whose_invoice_is_gone_fails_instead_of_being_skipped(): void
    {
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->payable->forceDelete();

        $this->runJob($this->voucher(0));

        $this->assertSame(FinancieroPostingStatus::FAILED, $this->voucher(0)->status);
        $this->assertStringContainsString('ya no existe', $this->voucher(0)->last_error);
        $this->assertSame([], $this->calls);
    }

    /**
     * Random lives of one payment: it succeeds and is withdrawn at any moment,
     * jobs run in any order, late or twice, and Financiero answers, refuses,
     * stops the whole entity, or times out and books minutes later.
     */
    public function test_financiero_always_ends_up_agreeing_with_the_payment(): void
    {
        foreach (range(1, 60) as $seed) {
            mt_srand($seed);
            $this->booking = null;
            $this->inFlight = [];
            $this->calls = [];
            FinancieroPosting::query()->delete();
            $payment = $this->payment(consecutive: $seed);
            $history = [];

            for ($step = 0; $step < 25; $step++) {
                $this->financiero = ['ok', 'ok', 'ok', 'error', 'timeout', 'timeout', 'config', 'html'][mt_rand(0, 7)];
                $action = mt_rand(0, 9);

                if ($action <= 3) {
                    $history[] = $status = $payment->status === TransactionStatus::SUCCEEDED ? TransactionStatus::CANCELLED : TransactionStatus::SUCCEEDED;
                    $payment->updateStatus($status);
                } elseif ($action <= 7 && FinancieroPosting::exists()) {
                    $this->runJob(FinancieroPosting::orderBy('id')->get()[mt_rand(0, FinancieroPosting::count() - 1)]);
                } elseif ($action === 8) {
                    FinancieroPosting::where('status', FinancieroPostingStatus::FAILED)->update(['status' => FinancieroPostingStatus::PENDING]);
                } else {
                    $this->travel(mt_rand(1, 12))->minutes();
                }

                $payment = $payment->fresh();
            }

            $this->financiero = 'ok';

            for ($round = 0; $round < 30 && FinancieroPosting::whereIn('status', [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::FAILED])->exists(); $round++) {
                $this->travel(16)->minutes();
                app(FinancieroPostingDispatcher::class)->probe();
                FinancieroPosting::whereIn('status', [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::FAILED])->get()->each(fn (FinancieroPosting $posting) => $this->runJob($posting));
            }

            $this->travel(1)->hours();
            $this->finishInFlightCalls();

            $this->assertSame(
                $payment->status === TransactionStatus::SUCCEEDED,
                $this->booking !== null && ! $this->booking['reversed'],
                "Seed {$seed}: the payment is {$payment->status->value} after ".count($history).' changes; calls: '.implode(', ', $this->calls),
            );
        }
    }

    /**
     * The contract of the booking and reversal endpoints.
     *
     * @return array<string, mixed>
     */
    private function apply(Request $request): array
    {
        $cycle = $request['booking_cycle'];

        if (str_ends_with($request->url(), '-reversal')) {
            if ($this->booking === null || $this->booking['cycle'] !== $cycle) {
                return ['outcome' => 'nothing_to_reverse'];
            }

            $isReplay = $this->booking['reversed'];
            $this->booking['reversed'] = true;

            return ['outcome' => 'reversed', 'replayed' => $isReplay];
        }

        if ($this->booking !== null && ! $this->booking['reversed']) {
            return ['outcome' => 'booked', 'replayed' => true];
        }

        if ($this->booking !== null && $cycle <= $this->booking['cycle']) {
            return ['code' => 'data.booking_reversed'];
        }

        $this->booking = ['cycle' => $cycle, 'reversed' => false];

        return ['outcome' => 'booked', 'id_recibos' => 900 + $cycle];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function answer(array $result): PromiseInterface
    {
        return isset($result['code'])
            ? $this->refusal(409, $result['code'])
            : Http::response(['ok' => true, 'code' => null, 'retryable' => false, 'message' => 'Hecho.', ...$result]);
    }

    private function refusal(int $status, string $code): PromiseInterface
    {
        return Http::response(['ok' => false, 'outcome' => null, 'code' => $code, 'retryable' => false, 'message' => "Refused: {$code}", 'error' => "Refused: {$code}"], $status);
    }

    private function finishInFlightCalls(): void
    {
        foreach ($this->inFlight as $key => [$request, $finishesAt]) {
            if ($finishesAt <= now()->timestamp) {
                unset($this->inFlight[$key]);
                $this->apply($request);
            }
        }
    }

    /**
     * Runs a posting's job once, as a queue worker would.
     */
    private function runJob(FinancieroPosting $posting, ?string $triggeredBy = null): void
    {
        app()->call([(new ProcessFinancieroPosting($posting, $triggeredBy))->withFakeQueueInteractions(), 'handle']);
    }

    private function assertComesBackIn(FinancieroPosting $posting, int $seconds): void
    {
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->is($posting) && abs($job->delay - $seconds) <= 5);
    }

    /**
     * Retries the posting from its screen and runs the job that queues.
     */
    private function retryAs(OfficeUser $user, FinancieroPosting $posting): void
    {
        $this->actingAs($user, 'office')
            ->post(route('office.treasury.financiero_postings.retry', $posting))
            ->assertSessionHas('office.success');

        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->is($posting) && $job->triggeredBy === $user->id);
        $this->runJob($posting, $user->id);
    }

    /**
     * Runs every pending posting's job until none can go any further.
     */
    private function runPending(): void
    {
        do {
            $before = count($this->calls);
            FinancieroPosting::where('status', FinancieroPostingStatus::PENDING)->get()->each(fn (FinancieroPosting $posting) => $this->runJob($posting));
        } while (count($this->calls) > $before);
    }

    /**
     * The payment's own postings, without the copies of its invoice.
     *
     * @return Builder<FinancieroPosting>
     */
    private function bookings(): Builder
    {
        return FinancieroPosting::query()->where('operation', '!=', FinancieroPostingOperation::SYNC);
    }

    private function voucher(int $cycle): FinancieroPosting
    {
        return FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->where('booking_cycle', $cycle)->sole();
    }

    private function reversal(int $cycle): FinancieroPosting
    {
        return FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->where('booking_cycle', $cycle)->sole();
    }

    private function assertBooked(int $cycle): void
    {
        $this->assertSame(['cycle' => $cycle, 'reversed' => false], $this->booking);
    }

    private function assertNotBooked(): void
    {
        $this->assertTrue($this->booking === null || $this->booking['reversed']);
    }

    private function payment(string $kind = 'invoice', int $consecutive = 1): ElectronicPayment
    {
        $document = fn (): array => ['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => $consecutive, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()];
        $payable = match ($kind) {
            'invoice' => Invoice::create($document()),
            'authorized_invoice' => AuthorizedInvoice::create($document()),
            'ica' => IcaPayment::factory()->create(['amount' => 1000]),
        };

        return ElectronicPayment::create(['status' => 'created', 'provider' => 'ecollect', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $payable->id, 'payable_type' => $payable->getMorphClass()]);
    }
}

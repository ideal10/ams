<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\CompareWithFinanciero;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\Financiero\Comparison\BookingComparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroComparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroDifferences;
use App\Office\Services\Treasury\Financiero\Comparison\InvoiceComparison;
use App\Office\Services\Treasury\Financiero\Comparison\PastDataReport;
use App\Office\Services\Treasury\Financiero\Comparison\ReceiptComparison;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Support\LocalDate;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\IcaPaymentFactory;
use DomainException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

/**
 * What the comparison makes of the records Financiero lists, and what becomes
 * of a difference night after night. Against the real Financiero it is in
 * `tests/Bridge`.
 */
class ComparisonTest extends TenantTestCase
{
    /** @var array<string, list<array<string, mixed>>> What Financiero holds, by kind */
    private array $held = ['invoices' => [], 'bookings' => [], 'receipts' => []];

    private OfficeUser $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 12:00:00');
        $this->financieroSpeaks(capabilities: ['booking_cycles', 'electronic_reversal', 'invoice_state', 'bridge_records']);
        $this->staff = OfficeUserFactory::new()->create();

        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['*/bridge-records*' => function (Request $request) {
            $records = collect($this->held[$request['kind']])->filter(fn (array $record): bool => $this->positionOf($record) > (int) $request['after'])->take((int) $request['limit']);

            return Http::response(['ok' => true, 'outcome' => 'listed', 'items' => $records->values()->all(), 'next_after' => $records->isEmpty() ? (int) $request['after'] : $this->positionOf($records->last())]);
        }]);
    }

    /** An invoice whose copy is right, wrong, or missing. */
    public function test_the_copies_ams_sent_are_sent_again_when_they_are_wrong(): void
    {
        $this->invoice(1);
        $this->invoice(2);
        $this->invoice(3);
        $this->invoice(4, ['paid_at' => now()]);
        $this->invoice(5, ['annulled_at' => now()]);
        $this->held['invoices'] = [$this->copy(1), $this->copy(2, total: '999'), $this->copy(4)];

        $this->compare(InvoiceComparison::class);

        $this->assertSame([
            ['invoice_amount', '2', 'approved'],
            ['invoice_missing', '3', 'approved'],
            ['invoice_state', '4', 'approved'],
        ], $this->differences());
        $this->assertSame(['2', '3', '4'], FinancieroPosting::query()->where('booking_cycle', 2)->orderBy('document_number')->pluck('document_number')->all());
        Queue::assertPushed(ProcessFinancieroPosting::class, 3);
    }

    /** Who has the right copy of an invoice from before the log is not for AMS to say. */
    public function test_an_invoice_ams_never_sent_waits_for_staff(): void
    {
        $invoice = $this->invoice(1, isSent: false);
        $this->invoice(2, ['paid_at' => now()], isSent: false);
        $this->held['invoices'] = [$this->copy(1, state: 'N'), $this->copy(2, state: 'P', total: '999')];

        $this->compare(InvoiceComparison::class);
        $this->assertSame([['invoice_state', '1', 'open']], $this->differences());
        Queue::assertNothingPushed();

        $difference = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff);
        $this->assertSame([FinancieroDifferenceStatus::APPROVED, $this->staff->id, $invoice->id], [$difference->status, $difference->resolved_by, $difference->posting->postable_id]);
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    /** Each page is of every number up to its last, so what one lacks is missing. */
    public function test_it_reads_every_page(): void
    {
        $this->held['invoices'] = array_map(fn (int $number): array => $this->copy($number, state: 'N'), range(1, 1000));
        $this->invoice(501);
        $this->invoice(1001);

        $this->compare(InvoiceComparison::class);

        $this->assertSame([['invoice_state', '501', 'approved'], ['invoice_missing', '1001', 'approved']], $this->differences());
        Http::assertSentCount(3);
    }

    public function test_what_changed_a_moment_ago_or_is_on_its_way_is_left_for_the_next_day(): void
    {
        $changed = $this->invoice(1);
        $changed->forceFill(['updated_at' => now()->subMinutes(14)])->saveQuietly();
        $this->invoice(2);

        foreach ([FinancieroPostingStatus::PENDING, FinancieroPostingStatus::PROCESSING, FinancieroPostingStatus::WAITING] as $status) {
            FinancieroPosting::query()->where('document_number', '2')->update(['status' => $status]);
            $this->compare(InvoiceComparison::class);
            $this->assertSame([], $this->differences(), $status->value);
        }

        $this->travel(2)->minutes();
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::POSTED]);
        $this->compare(InvoiceComparison::class);
        $this->assertSame([['invoice_missing', '1', 'approved'], ['invoice_missing', '2', 'approved']], $this->differences());
    }

    public function test_what_was_refused_is_already_before_staff(): void
    {
        $this->invoice(1);
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::FAILED]);
        $this->payment();
        FinancieroPosting::query()->where('operation', FinancieroPostingOperation::VOUCHER)->update(['status' => FinancieroPostingStatus::FAILED]);

        $this->compare(BookingComparison::class);
        $this->compare(InvoiceComparison::class);

        $this->assertSame([['invoice_missing', '1', 'open']], $this->differences());
        Queue::assertNothingPushed();
    }

    /** A copy that is wrong again the next night was not the problem. */
    public function test_a_copy_is_repaired_by_itself_only_once(): void
    {
        $this->invoice(1);
        $this->compare(InvoiceComparison::class);
        FinancieroDifference::repairedBy(FinancieroPosting::query()->latest('id')->firstOrFail());
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::POSTED]);

        $this->travel(1)->days();
        $this->compare(InvoiceComparison::class);

        $this->assertSame([['invoice_missing', '1', 'repaired'], ['invoice_missing', '1', 'open']], $this->differences());
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    public function test_a_difference_not_seen_again_is_gone(): void
    {
        $payment = $this->payment();
        $this->compare(BookingComparison::class);
        $this->travel(1)->days();
        $this->compare(BookingComparison::class);
        $difference = FinancieroDifference::query()->sole();
        $this->assertEquals([now()->subDay(), now()], [$difference->first_seen_at, $difference->last_seen_at]);

        // Left for the next day, it is neither seen nor gone; and so it is of a comparison of some documents only.
        $payment->forceFill(['updated_at' => now()])->saveQuietly();
        $this->travel(1)->minutes();
        $this->compare(BookingComparison::class);
        $this->held['bookings'] = [$this->booking('electronic_payment', $payment->id)];
        $this->travel(1)->hours();
        app(FinancieroComparison::class)->record(BookingComparison::class, '2026-12-01');
        $this->assertSame(FinancieroDifferenceStatus::OPEN, $difference->refresh()->status);

        $this->compare(BookingComparison::class);
        $this->assertSame(FinancieroDifferenceStatus::GONE, $difference->refresh()->status);
    }

    public function test_a_dismissed_difference_comes_back_only_if_it_changes(): void
    {
        $payment = $this->payment();
        $this->held['bookings'] = [$this->booking('electronic_payment', $payment->id, ['amount' => '900'])];
        $this->compare(BookingComparison::class);
        $difference = app(FinancieroDifferences::class)->dismiss(FinancieroDifference::query()->sole(), $this->staff, 'Ajustado a mano.');

        $this->travel(1)->days();
        $this->compare(BookingComparison::class);
        $this->assertSame([FinancieroDifferenceStatus::DISMISSED, 'Ajustado a mano.'], [$difference->refresh()->status, $difference->note]);

        $this->held['bookings'] = [$this->booking('electronic_payment', $payment->id, ['amount' => '800'])];
        $this->compare(BookingComparison::class);
        $this->assertSame([FinancieroDifferenceStatus::OPEN, null], [$difference->refresh()->status, $difference->resolved_by]);

        // Who dismissed it is no longer in the row, and stays in the audit trail.
        $changes = Activity::query()->forSubject($difference)->oldest('id')->get()->map(fn (Activity $activity): array => $activity->attribute_changes['attributes']);
        $this->assertSame([
            ['status' => 'dismissed', 'resolved_by' => $this->staff->id, 'note' => 'Ajustado a mano.'],
            ['status' => 'open', 'resolved_by' => null],
        ], $changes->all());
    }

    /**
     * @param  array<string, mixed>|null  $booking  null when Financiero has none
     */
    #[DataProvider('bookingsOfAStandingPayment')]
    public function test_a_payment_is_compared_with_its_booking(?array $booking, ?string $kind): void
    {
        $payment = $this->payment();
        $this->held['bookings'] = $booking === null ? [] : [$this->booking('electronic_payment', strtoupper($payment->id), $booking)];

        $this->compare(BookingComparison::class);

        $this->assertSame($kind === null ? [] : [[$kind, $payment->id, 'open']], $this->differences());
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string|null}>
     */
    public static function bookingsOfAStandingPayment(): array
    {
        return [
            'the same' => [[], null],
            'none' => [null, 'booking_missing'],
            'reversed there' => [['active' => false, 'reversed_at' => '2026-12-20T10:00:00-05:00'], 'booking_reversed_only_there'],
            // `reversed_at` says nothing of it: staff annulled its voucher.
            'annulled by hand' => [['active' => false, 'debit' => '0', 'credit' => '0'], 'booking_reversed_only_there'],
            'for another amount' => [['amount' => '900', 'debit' => '900', 'credit' => '900'], 'booking_amount'],
            'less money in the bank' => [['debit' => '900'], 'debit_not_receipt'],
            'from before the registry kept amounts' => [['amount' => null, 'debit' => '0', 'credit' => '0'], null],
        ];
    }

    public function test_an_ica_payment_is_booked_by_installment(): void
    {
        $ica = IcaPaymentFactory::new()->create();
        $payment = $this->payment($ica);
        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_missing', $payment->id, 'open']], $this->differences());

        $this->travel(1)->days();
        $this->held['bookings'] = [$this->booking('ica_electronic_payment', "{$payment->id}:33:1")];
        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_missing', $payment->id, 'gone']], $this->differences());
    }

    /** What AMS does not know is told when it is its own, and only checked when it is not. */
    public function test_bookings_of_no_document_of_ams(): void
    {
        $this->held['bookings'] = [
            $this->booking('agreement_payment', '77'),
            $this->booking('declaration', '01JGF0000000000000000000DE'),
            $this->booking('declaration', '01JGF0000000000000000000DF', ['credit' => '900']),
            $this->booking('payroll_sheet', '5', ['amount' => null, 'credit' => '900']),
            $this->booking('forgiveness', '9', ['active' => false]),
        ];

        $this->compare(BookingComparison::class);

        $this->assertSame([['booking_active_after_reversal', '77', 'open'], ['booking_amount', '01JGF0000000000000000000DF', 'open']], $this->differences());
        $this->expectExceptionMessage('AMS no tiene este documento: anule el comprobante en Financiero.');
        app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->where('document_number', '77')->sole(), $this->staff);
    }

    public function test_receipts_are_compared_by_their_number(): void
    {
        $paid = $this->invoice(1);
        $owed = $this->invoice(2);
        $twice = $this->invoice(3);
        // Paid before AMS kept its receipts, and by one of an older release, which gave no number.
        $this->invoice(4, ['paid_at' => now()]);
        $numberless = $this->invoice(5, ['paid_at' => now()]);
        $lost = $this->invoice(6);
        $this->receipt($paid, 101);
        $this->receipt($twice, 103);
        $this->receipt($numberless, null);
        $this->receipt($lost, 110);
        Invoice::query()->update(['updated_at' => now()->subDay()]);
        $this->held['receipts'] = [
            $this->cashReceipt(101, 1),
            $this->cashReceipt(102, 2),
            $this->cashReceipt(103, 3),
            $this->cashReceipt(104, 3),
            $this->cashReceipt(105, 4),
            $this->cashReceipt(106, 5),
            $this->cashReceipt(107, 2, ['state' => 'N']),
            $this->cashReceipt(108, 2, ['collected_on' => LocalDate::today()]),
            $this->cashReceipt(109, null, ['source_type' => null]),
        ];

        $this->travel(1)->hours();
        $this->compare(ReceiptComparison::class);

        $this->assertSame([
            ['receipt_unknown_to_ams', '102', 'open'],
            ['double_receipt', '104', 'open'],
            ['payment_without_receipt', '110', 'open'],
        ], $this->differences());
        $this->assertNull($owed->fresh()->paid_at);
    }

    /** Sending the copy of an invoice again would hide that its receipt is the problem. */
    public function test_the_copy_of_an_invoice_with_a_receipt_to_settle_is_not_sent(): void
    {
        $this->invoice(1);
        $this->held['receipts'] = [$this->cashReceipt(101, 1)];
        $this->held['invoices'] = [$this->copy(1, state: 'P')];

        foreach (FinancieroComparison::PARTS as $part) {
            $this->compare($part);
        }

        $this->assertSame([['receipt_unknown_to_ams', '101', 'open']], $this->differences());
        Queue::assertNothingPushed();
    }

    public function test_only_what_ams_can_correct_is_approved_and_only_once(): void
    {
        $this->payment();
        $this->invoice(2);
        $this->held['receipts'] = [$this->cashReceipt(102, 2)];
        $this->compare(BookingComparison::class);
        $this->compare(ReceiptComparison::class);
        [$booking, $receipt] = FinancieroDifference::query()->orderBy('id')->get()->all();
        $differences = app(FinancieroDifferences::class);

        $differences->approve($booking, $this->staff);
        $posting = $booking->refresh()->posting;
        $this->assertSame(
            [FinancieroPostingStatus::PENDING, false, null, 'Corrección aprobada: No está contabilizado en Financiero.', $this->staff->id],
            [$posting->status, $posting->may_be_booked, $posting->payload, $posting->last_error, $posting->requested_by],
        );

        foreach ([$booking, $receipt] as $difference) {
            try {
                $differences->approve($difference, $this->staff);
                $this->fail("{$difference->kind->value} was approved.");
            } catch (DomainException) {
                $this->assertSame($posting->id, $booking->refresh()->posting_id);
            }
        }
    }

    /**
     * The document was restored after the comparison saw it annulled: what
     * counts in Financiero is its booking now, and must stay.
     */
    public function test_what_stands_again_is_not_undone_by_an_old_difference(): void
    {
        $payment = $this->payment();
        $payment->forceFill(['status' => TransactionStatus::CANCELLED, 'updated_at' => now()->subDays(2)])->saveQuietly();
        $this->held['bookings'] = [$this->booking('electronic_payment', $payment->id)];
        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_active_after_reversal', $payment->id, 'open']], $this->differences());
        $payment->forceFill(['status' => TransactionStatus::SUCCEEDED])->saveQuietly();

        try {
            app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff);
            $this->fail('It was approved.');
        } catch (DomainException $e) {
            $this->assertSame('El registro cambió desde la última comparación: espere a la siguiente.', $e->getMessage());
        }

        $this->assertSame([FinancieroPostingOperation::VOUCHER], FinancieroPosting::query()->pluck('operation')->all());
        Queue::assertNothingPushed();
    }

    /** As `BridgeCode::BOOKING_REVERSED` tells staff: nothing else books it again. */
    public function test_a_voucher_refused_as_reversed_is_booked_in_the_next_cycle_once_approved(): void
    {
        $payment = $this->payment();
        $voucher = FinancieroPosting::query()->sole();
        $voucher->update(['status' => FinancieroPostingStatus::FAILED, 'error_code' => 'data.booking_reversed']);
        // AMS comes from a backup: Financiero knows of later cycles.
        $this->held['bookings'] = [
            $this->booking('electronic_payment', $payment->id, ['active' => false]),
            $this->booking('electronic_payment', $payment->id, ['active' => false, 'booking_cycle' => 2]),
        ];

        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_reversed_only_there', $payment->id, 'open']], $this->differences());

        $difference = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff);
        $this->assertSame([3, FinancieroPostingStatus::PENDING, $this->staff->id], [$difference->posting->booking_cycle, $difference->posting->status, $difference->posting->requested_by]);
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $voucher->refresh()->status);
    }

    /** Of its second booking Financiero has nothing: only the first was reversed. */
    public function test_a_lost_booking_of_a_later_cycle_is_missing_and_not_reversed(): void
    {
        $payment = $this->payment();
        FinancieroPosting::query()->sole()->update(['booking_cycle' => 1]);
        $this->held['bookings'] = [$this->booking('electronic_payment', $payment->id, ['active' => false])];

        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_missing', $payment->id, 'open']], $this->differences());

        $posting = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff)->posting;
        $this->assertSame([1, FinancieroPostingStatus::PENDING], [$posting->booking_cycle, $posting->status]);
    }

    /** As after restoring AMS from a backup of before the payment went through. */
    public function test_a_booking_of_a_payment_ams_never_sent_is_told(): void
    {
        $owed = $this->payment();
        $owed->forceFill(['status' => TransactionStatus::CREATED, 'updated_at' => now()->subDays(2)])->saveQuietly();
        $standing = $this->payment();
        FinancieroPosting::query()->delete();
        $this->held['bookings'] = [$this->booking('electronic_payment', $owed->id), $this->booking('electronic_payment', $standing->id)];

        $this->compare(BookingComparison::class);
        $this->assertSame([['booking_active_after_reversal', $owed->id, 'open']], $this->differences());

        $posting = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff)->posting;
        $this->assertSame([FinancieroPostingOperation::VOUCHER_REVERSAL, 0, FinancieroPostingStatus::PENDING], [$posting->operation, $posting->booking_cycle, $posting->status]);
    }

    /** Its message went through, or another took its place, and it is still wrong. */
    public function test_a_difference_whose_repair_changed_nothing_is_left_to_staff(): void
    {
        $this->invoice(1);
        $this->compare(InvoiceComparison::class);
        $this->assertSame([['invoice_missing', '1', 'approved']], $this->differences());

        $this->travel(1)->days();
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::POSTED]);
        $this->compare(InvoiceComparison::class);

        $this->assertSame([['invoice_missing', '1', 'open']], $this->differences());
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    /** The list may have been read before it arrived. */
    public function test_what_went_through_a_moment_ago_is_left_for_the_next_day(): void
    {
        $this->invoice(1);
        $this->payment();
        FinancieroPosting::query()->update(['posted_at' => now()->subMinutes(14)]);
        $this->compare(InvoiceComparison::class);
        $this->compare(BookingComparison::class);
        $this->assertSame([], $this->differences());

        $this->travel(2)->minutes();
        $this->compare(InvoiceComparison::class);
        $this->compare(BookingComparison::class);
        $this->assertSame(['invoice_missing', 'booking_missing'], array_column($this->differences(), 0));
    }

    /** Each payment is known to both sides, so no receipt tells of it. */
    public function test_an_invoice_with_two_payments_in_ams_is_told_once(): void
    {
        $invoice = $this->invoice(1);
        $this->receipt($invoice, 101);
        $payment = $this->payment($invoice);
        $invoice->forceFill(['updated_at' => now()->subHours(20)])->saveQuietly();
        $this->held['receipts'] = [$this->cashReceipt(101, 1)];

        $this->compare(ReceiptComparison::class);

        $this->assertSame([['double_payment', '1', 'open']], $this->differences());
        $this->assertContains("electronic_payment {$payment->id}", FinancieroDifference::query()->sole()->ams['payments']);
    }

    /** What was refused is told by its message until staff settle it. */
    public function test_a_repair_that_was_refused_is_followed_until_it_ends(): void
    {
        $this->payment();
        $this->compare(BookingComparison::class);
        $difference = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff);
        $difference->posting->update(['status' => FinancieroPostingStatus::FAILED]);

        $this->travel(1)->days();
        $this->compare(BookingComparison::class);
        $this->assertSame(FinancieroDifferenceStatus::APPROVED, $difference->refresh()->status);

        $difference->posting->update(['status' => FinancieroPostingStatus::RESOLVED]);
        $this->travel(1)->days();
        $this->compare(BookingComparison::class);
        $this->assertSame(FinancieroDifferenceStatus::GONE, $difference->refresh()->status);
    }

    /** Its reversal is on its way: booking it again in the same cycle would be undone. */
    public function test_a_booking_being_undone_is_not_made_again(): void
    {
        $payment = $this->payment();
        $this->compare(BookingComparison::class);
        app(FinancieroPostingRecorder::class)->withdraw($payment);

        try {
            app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->staff);
            $this->fail('It was approved.');
        } catch (DomainException) {
            $this->assertSame([FinancieroPostingStatus::POSTED, FinancieroPostingStatus::PENDING], FinancieroPosting::query()->orderBy('id')->pluck('status')->all());
        }
    }

    /** With a worker for each comparison, no payment would leave until they end. */
    public function test_one_entity_is_compared_at_a_time(): void
    {
        $runs = 0;
        $run = function (string $tenantId) use (&$runs): CompareWithFinanciero {
            $job = (new CompareWithFinanciero($tenantId))->withFakeQueueInteractions();
            app(Pipeline::class)->send($job)->through($job->middleware())->then(function () use (&$runs): void {
                $runs++;
            });

            return $job;
        };
        $other = new CompareWithFinanciero('another');
        $lock = app(CacheRepository::class)->lock($other->middleware()[0]->getLockKey($other), 60);

        $this->assertTrue($lock->get());
        $run($this->tenant->id)->assertReleased(60);
        $this->assertSame(0, $runs);

        $lock->release();
        $run($this->tenant->id)->assertNotReleased();
        $this->assertSame(1, $runs);
    }

    public function test_every_night_one_part_follows_the_other_on_the_worker_of_the_bridge(): void
    {
        $this->artisan('financiero:compare', ['--queue' => true])->assertSuccessful();
        Queue::assertPushedOn('financiero', CompareWithFinanciero::class, fn (CompareWithFinanciero $job): bool => $job->tenantId === $this->tenant->id && $job->part === BookingComparison::class);
        Http::assertNothingSent();

        tenancy()->initialize($this->tenant);
        foreach (FinancieroComparison::PARTS as $index => $part) {
            $this->assertNull(FinancieroBridgeState::current()->compared_at);
            app()->call([new CompareWithFinanciero($this->tenant->id, $part), 'handle']);
            Queue::assertPushed(CompareWithFinanciero::class, min($index + 2, 3));
        }
        $this->assertEquals(now(), FinancieroBridgeState::current()->compared_at);
    }

    public function test_a_financiero_that_cannot_list_its_records_is_not_asked(): void
    {
        $this->financieroSpeaks(contract: 0);

        app()->call([new CompareWithFinanciero($this->tenant->id), 'handle']);
        Http::assertNothingSent();
        $this->assertNull(FinancieroBridgeState::current()->compared_at);

        $this->artisan('financiero:compare', ['--tenant' => $this->tenant->id])->expectsOutputToContain('Financiero todavía no lo permite.')->assertFailed();
    }

    public function test_the_command_only_prints_unless_it_is_asked_to_repair(): void
    {
        $this->invoice(1);
        $payment = $this->payment();

        $this->artisan('financiero:compare', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('2 differences')
            ->expectsOutputToContain('booking_missing')
            ->expectsOutputToContain('invoice_missing')
            ->assertSuccessful();
        tenancy()->initialize($this->tenant);
        $this->assertSame([], $this->differences());
        Queue::assertNothingPushed();

        $this->artisan('financiero:compare', ['--tenant' => $this->tenant->id, '--from' => '2026-12-30'])->expectsOutputToContain('0 differences')->assertSuccessful();
        $this->artisan('financiero:compare', ['--from' => '30/12/2026'])->assertExitCode(2);

        $this->artisan('financiero:compare', ['--tenant' => $this->tenant->id, '--repair' => true])->assertSuccessful();
        tenancy()->initialize($this->tenant);
        $this->assertSame([['booking_missing', $payment->id, 'open'], ['invoice_missing', '1', 'approved']], $this->differences());
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    /** What staff decide on before anything of the past is repaired. */
    public function test_the_report_of_past_data_groups_what_it_finds_and_changes_nothing(): void
    {
        $this->invoice(1, isSent: false);
        $this->invoice(2, ['paid_at' => now()], isSent: false);
        $this->invoice(3);
        $this->invoice(4);
        $lost = $this->payment();
        $reversed = $this->payment();
        $unsent = $this->payment();
        FinancieroPosting::query()->where('postable_id', $unsent->id)->update(['status' => FinancieroPostingStatus::FAILED]);
        $this->held = [
            'invoices' => [$this->copy(2), $this->copy(3, total: '999'), $this->copy(4, state: 'P')],
            'bookings' => [$this->booking('electronic_payment', $reversed->id, ['active' => false])],
            'receipts' => [$this->cashReceipt(104, 4)],
        ];
        $log = FinancieroPosting::query()->get()->toArray();
        Storage::fake('local');
        $path = Storage::disk('local')->path('past-data.csv');
        $expected = [
            [PastDataReport::INVOICES_MISSING, 'invoice', '1'],
            [PastDataReport::INVOICES_REOPENED, 'invoice', '2'],
            [PastDataReport::INVOICES_REOPENED, 'payment_receipt', '104'],
            [PastDataReport::INVOICES_REOPENED, 'invoice', '4'],
            [PastDataReport::UNBOOKED, 'electronic_payment', $lost->id],
            [PastDataReport::UNBOOKED, 'electronic_payment', $unsent->id],
            [PastDataReport::REVERSED, 'electronic_payment', $reversed->id],
            [PastDataReport::PESOS, 'invoice', '3'],
        ];

        $this->artisan('financiero:past-data-report', ['--tenant' => $this->tenant->id, '--out' => $path])
            ->expectsOutputToContain("{$this->tenant->id}: 8")
            ->assertSuccessful();

        $lines = array_map(fn (string $line): array => str_getcsv($line, escape: ''), file($path, FILE_IGNORE_NEW_LINES));
        $this->assertSame(['entidad', 'grupo', 'diferencia', 'tipo', 'documento'], array_shift($lines));
        $this->assertEqualsCanonicalizing($expected, array_map(fn (array $line): array => [$line[1], $line[3], $line[4]], $lines));

        $this->artisan('financiero:past-data-report', ['--out' => $path])->assertExitCode(2);
        $this->artisan('financiero:past-data-report', ['--from' => 'ayer'])->assertExitCode(2);
        $this->artisan('financiero:past-data-report')
            ->expectsOutputToContain("No está contabilizado en Financiero (electronic_payment): {$lost->id}")
            ->expectsOutputToContain("Fallido (electronic_payment): {$unsent->id}")
            ->assertSuccessful();
        $this->artisan('financiero:past-data-report', ['--from' => LocalDate::today()])->expectsOutputToContain("{$this->tenant->id}: 0")->assertSuccessful();

        tenancy()->initialize($this->tenant);
        $this->assertSame([], $this->differences());
        $this->assertSame($log, FinancieroPosting::query()->get()->toArray());
        Queue::assertNothingPushed();
    }

    /**
     * @param  class-string  $part
     */
    private function compare(string $part): void
    {
        app(FinancieroComparison::class)->record($part);
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function differences(): array
    {
        return FinancieroDifference::query()->orderBy('id')->get()
            ->map(fn (FinancieroDifference $difference): array => [$difference->kind->value, $difference->document_number, $difference->status->value])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $isSent  whether AMS has sent its copy
     */
    private function invoice(int $consecutive, array $attributes = [], bool $isSent = true): Invoice
    {
        $invoice = Invoice::withoutEvents(fn (): Invoice => Invoice::create(['consecutive' => $consecutive, 'amount' => 1000, 'years' => [2025], ...$attributes]));
        $invoice->forceFill(['created_at' => now()->subWeek(), 'updated_at' => now()->subDay()])->saveQuietly();

        if ($isSent) {
            FinancieroPosting::create([
                'type' => 'invoice_sync',
                'operation' => FinancieroPostingOperation::SYNC,
                'postable_type' => $invoice->getMorphClass(),
                'postable_id' => $invoice->id,
                'document_number' => (string) $consecutive,
                'booking_cycle' => 1,
                'status' => FinancieroPostingStatus::POSTED,
                'idempotency_key' => "invoice:{$consecutive}:sync:1",
            ]);
        }

        return $invoice;
    }

    /**
     * A payment that stands and was booked, as far as AMS knows.
     */
    private function payment(mixed $payable = null): ElectronicPayment
    {
        $payment = ElectronicPayment::withoutEvents(fn (): ElectronicPayment => ElectronicPayment::create([
            'payable_type' => $payable?->getMorphClass(),
            'payable_id' => $payable?->getKey(),
            'provider' => 'wompi',
            'amount' => 1000,
            'status' => TransactionStatus::SUCCEEDED,
        ]));
        $payment->forceFill(['created_at' => now()->subWeek(), 'updated_at' => now()->subDay()])->saveQuietly();
        FinancieroPosting::create([
            'type' => 'electronic_payment_voucher',
            'operation' => FinancieroPostingOperation::VOUCHER,
            'postable_type' => $payment->getMorphClass(),
            'postable_id' => $payment->id,
            'status' => FinancieroPostingStatus::POSTED,
            'payload' => ['old' => true],
            'may_be_booked' => true,
            'idempotency_key' => "electronic_payment:{$payment->id}:voucher:0",
        ]);

        return $payment;
    }

    private function receipt(Invoice $invoice, ?int $number): void
    {
        PaymentReceipt::record($invoice, $invoice->amount, financieroReceiptNumber: $number)->forceFill(['created_at' => now()->subDay()])->saveQuietly();
    }

    /**
     * @return array<string, mixed>
     */
    private function copy(int $consecutive, string $state = 'S', string $total = '1000'): array
    {
        return ['consecutive' => $consecutive, 'state' => $state, 'total' => $total, 'revision' => 1, 'synced_at' => '2026-12-20T10:00:00-05:00'];
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function booking(string $type, string $id, array $over = []): array
    {
        return [
            'document_type' => $type, 'document_id' => $id, 'booking_cycle' => 0, 'reference' => ['id_recibos' => 501],
            'amount' => '1000', 'debit' => '1000', 'credit' => '1000', 'booked_on' => '2026-12-20', 'reversed_at' => null, 'active' => true,
            ...$over,
        ];
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function cashReceipt(int $number, ?int $invoice, array $over = []): array
    {
        return [
            'receipt_number' => $number, 'source_type' => 'invoice', 'source_id' => $invoice === null ? null : (string) $invoice,
            'amount' => '1000', 'received' => '1000', 'collected_on' => '2026-12-20', 'state' => 'S',
            ...$over,
        ];
    }

    /**
     * Where a record is in its list: a booking, by its row.
     *
     * @param  array<string, mixed>  $record
     */
    private function positionOf(array $record): int
    {
        return $record['consecutive'] ?? $record['receipt_number'] ?? array_search($record, $this->held['bookings'], true) + 1;
    }
}

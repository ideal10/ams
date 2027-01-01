<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

/**
 * The copy Financiero keeps of an invoice: which changes make a new revision
 * of it, which revisions go out, and how an old Financiero takes one. Jobs are
 * run by hand, so each test decides when.
 */
class InvoiceSyncTest extends TenantTestCase
{
    use MakesBillableProperty, ReadsBridgeExamples;

    private const string CONTENT = '/api/property-tax-liquidations';

    private const string STATE = '/api/property-tax-liquidation-state';

    /** @var list<array{string, array<string, mixed>}> The path and body of each message Financiero received */
    private array $received = [];

    /** @var Closure(Request): PromiseInterface */
    private Closure $answer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financieroSpeaks();
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null]);
        Queue::fake();
        Http::fake(function (Request $request) {
            $this->received[] = [parse_url($request->url(), PHP_URL_PATH), $request->data()];

            return ($this->answer)($request);
        });
    }

    /**
     * @param  callable(self): (Invoice|AuthorizedInvoice)  $create
     */
    #[DataProvider('invoices')]
    public function test_what_is_built_from_an_invoice_has_the_shape_of_its_example(callable $create): void
    {
        $invoice = $create($this);
        $posting = $this->recorder()->sync($invoice);

        $this->assertSame(['invoice:7:sync:1', 'invoice_sync', 'out', '7', 1], [$posting->idempotency_key, $posting->type, $posting->direction, $posting->document_number, $posting->booking_cycle]);
        $this->runJob($posting);

        [$path, $body] = $this->received[0];
        $this->assertSame(self::CONTENT, $path);
        $this->assertSame(self::shape(self::example('invoice_sync')['request']), self::shape($body));
        $this->assertSame([$invoice->getMorphClass(), $invoice->id, 7, 1, 'S'], [$body['document_type'], $body['document_id'], $body['consecutive'], $body['revision'], $body['state']]);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    /**
     * @return array<string, array{callable(self): (Invoice|AuthorizedInvoice)}>
     */
    public static function invoices(): array
    {
        return [
            'invoice' => [fn (self $test) => $test->invoice()],
            'authorized invoice' => [fn (self $test) => $test->invoice(AuthorizedInvoice::class)],
        ];
    }

    public function test_dates_are_the_days_the_citizen_sees(): void
    {
        $invoice = $this->invoice();
        // The end of 15 January and the evening of 30 December in Bogota.
        $invoice->forceFill(['due_date' => '2027-01-16 04:59:59', 'created_at' => '2026-12-31 01:00:00'])->saveQuietly();

        $this->runJob($this->recorder()->sync($invoice));

        $this->assertSame(['2026-12-30', '2027-01-15'], [$this->received[0][1]['issued_at'], $this->received[0][1]['due_date']]);
    }

    public function test_every_change_of_an_invoice_reaches_its_copy_with_a_new_revision(): void
    {
        $invoice = $this->invoice();
        $reconciliation = app(PaymentReconciliationService::class);

        foreach ([
            'P' => fn () => $reconciliation->markPaid($invoice->fresh()),
            'S' => fn () => $reconciliation->markUnpaid($invoice->fresh()),
            'N' => fn () => $invoice->fresh()->annul(),
            'S again' => fn () => $invoice->fresh()->reinstate(),
        ] as $state => $change) {
            $change();
            $this->runPending();
            $this->assertSame($state[0], last($this->received)[1]['state']);
        }

        $this->assertSame([1, 2, 3, 4], array_column(array_column($this->received, 1), 'revision'));
        $this->assertSame([FinancieroPostingStatus::POSTED], FinancieroPosting::pluck('status')->unique()->all());
    }

    public function test_changes_made_before_the_copy_leaves_share_one_revision(): void
    {
        $invoice = $this->invoice();

        $this->recorder()->sync($invoice);
        app(PaymentReconciliationService::class)->markPaid($invoice);

        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
        $this->runJob(FinancieroPosting::sole());
        $this->assertSame([[1, 'P']], array_map(fn (array $message): array => [$message[1]['revision'], $message[1]['state']], $this->received));
    }

    public function test_annulling_twice_makes_one_revision(): void
    {
        $invoice = $this->invoice();

        $this->assertTrue($invoice->annul());
        $this->runPending();
        $this->assertFalse($invoice->fresh()->annul());

        $this->assertSame(1, FinancieroPosting::sole()->booking_cycle);
    }

    public function test_a_change_while_the_copy_is_being_sent_gets_its_own_revision_and_waits_for_it(): void
    {
        $invoice = $this->invoice();
        $first = $this->recorder()->sync($invoice);
        $second = null;
        $meanwhile = null;
        $this->answer = function () use ($invoice, &$second, &$meanwhile) {
            if ($second === null) {
                app(PaymentReconciliationService::class)->markPaid($invoice);
                $second = FinancieroPosting::where('booking_cycle', 2)->sole();
                $this->runJob($second);
                // Checked below: the job would take a failure in here for one of its own.
                $meanwhile = [$second->fresh()->status, $second->fresh()->attempts];
                Queue::fake();
            }

            return Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null]);
        };

        $this->runJob($first);

        $this->assertSame([FinancieroPostingStatus::PENDING, 0], $meanwhile);
        $this->assertSame(FinancieroPostingStatus::POSTED, $first->fresh()->status);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->is($second));
        $this->runJob($second);
        $this->assertSame([[1, 'S'], [2, 'P']], array_map(fn (array $message): array => [$message[1]['revision'], $message[1]['state']], $this->received));
    }

    public function test_an_earlier_revision_that_never_got_through_is_called_off(): void
    {
        $invoice = $this->invoice();

        foreach ([FinancieroPostingStatus::FAILED, FinancieroPostingStatus::WAITING, FinancieroPostingStatus::PENDING] as $status) {
            $earlier = $this->recorder()->sync($invoice);
            $earlier->update(['status' => $status, 'attempts' => 1]);

            $later = $this->recorder()->sync($invoice);

            $this->assertSame($earlier->booking_cycle + 1, $later->booking_cycle);
            $this->assertSame(FinancieroPostingStatus::SKIPPED, $earlier->fresh()->status);
            $later->update(['status' => FinancieroPostingStatus::POSTED]);
        }

        $this->assertSame([], $this->received);
    }

    public function test_one_that_fails_after_a_later_one_was_recorded_is_left_to_it(): void
    {
        $invoice = $this->invoice();
        $first = $this->recorder()->sync($invoice);
        $this->answer = function () use ($invoice) {
            $this->recorder()->sync($invoice);

            throw new ConnectionException('timed out');
        };

        $this->runJob($first);

        $this->assertSame(FinancieroPostingStatus::SKIPPED, $first->fresh()->status);
    }

    public function test_an_undone_change_leaves_no_revision(): void
    {
        $invoice = $this->invoice();

        try {
            DB::transaction(function () use ($invoice): void {
                $invoice->annul();

                throw new RuntimeException('undone');
            });
        } catch (RuntimeException) {
        }

        $this->assertFalse($invoice->fresh()->isAnnulled());
        $this->assertSame(0, FinancieroPosting::count());
    }

    public function test_what_is_not_an_invoice_has_no_copy(): void
    {
        Exemption::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, 'kind' => 'exoneration'])->annul();

        $this->assertSame(0, FinancieroPosting::count());
    }

    public function test_an_invoice_and_its_copy_are_created_together(): void
    {
        $this->travelTo('2026-02-01 12:00:00');
        $property = $this->makeBillablePropertyForYears([2024, 2025, 2026]);
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty($property);
        $this->assertSame("invoice:{$invoice->consecutive}:sync:1", FinancieroPosting::sole()->idempotency_key);
        $invoice->annul();

        $this->mock(FinancieroPostingRecorder::class, fn ($mock) => $mock->shouldReceive('sync')->andThrow(new RuntimeException('no copy')));

        try {
            app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty($property);
            $this->fail('The copy could not be recorded.');
        } catch (RuntimeException $e) {
            $this->assertSame('no copy', $e->getMessage());
        }

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, DB::table('property_tax_assessments_documents')->distinct()->count('document_id'));
    }

    public function test_a_restored_backup_catches_up_with_what_financiero_holds(): void
    {
        $invoice = $this->invoice();
        $first = $this->recorder()->sync($invoice);
        $this->answer = fn (Request $request) => $request['revision'] > 5
            ? Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null, 'revision' => $request['revision']])
            : Http::response(['ok' => true, 'outcome' => 'superseded', 'code' => null, 'revision' => 5, 'skipped' => true]);

        $this->runJob($first);

        $next = FinancieroPosting::where('booking_cycle', 6)->sole();
        $this->assertSame([FinancieroPostingStatus::POSTED, 'invoice:7:sync:6'], [$first->fresh()->status, $next->idempotency_key]);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->is($next));
        $this->runJob($next);
        $this->assertSame([1, 6], array_column(array_column($this->received, 1), 'revision'));
        $this->assertSame(2, FinancieroPosting::count());
    }

    public function test_an_old_revision_overtaken_by_a_later_one_of_ams_needs_no_other(): void
    {
        $invoice = $this->invoice();
        $first = $this->recorder()->sync($invoice);
        $this->answer = function () use ($invoice) {
            $this->recorder()->sync($invoice);

            return Http::response(['ok' => true, 'outcome' => 'superseded', 'code' => null, 'revision' => 2]);
        };

        $this->runJob($first);

        $this->assertSame([1, 2], FinancieroPosting::orderBy('booking_cycle')->pluck('booking_cycle')->all());
    }

    public function test_the_copy_of_a_deleted_invoice_is_annulled(): void
    {
        $invoice = $this->invoice();
        $this->recorder()->sync($invoice);
        $this->runPending();
        $invoice->forceDelete();

        $posting = $this->recorder()->syncNumber(7);

        $this->assertSame(['invoice_sync_deleted', 'invoice:7:sync:2', $invoice->id], [$posting->type, $posting->idempotency_key, $posting->postable_id]);
        $this->runJob($posting);
        $this->assertSame(['document_type' => 'invoice', 'document_id' => $invoice->id, 'consecutive' => 7, 'revision' => 2, 'state' => 'N', 'deleted' => true], last($this->received)[1]);

        // One AMS never sent has only its number.
        $unknown = $this->recorder()->syncNumber(99);
        $this->assertNull($unknown->postable_type);
        $this->runJob($unknown);
        $this->assertSame(self::shape(self::example('invoice_sync_deleted')['request']), self::shape(last($this->received)[1]));
        $this->artisan('treasury:list-unposted-vouchers', ['--tenant' => $this->tenant->id])->assertExitCode(0);
    }

    public function test_an_invoice_with_nobody_to_pay_it_goes_out_again_once_an_owner_is_saved(): void
    {
        $property = $this->property(withOwner: false);
        $invoice = $this->invoice(property: $property);
        $posting = $this->recorder()->sync($invoice);
        $this->answer = fn () => Http::response(['ok' => false, 'outcome' => null, 'code' => 'data.payer_missing', 'message' => 'El predio no tiene propietario principal.'], 422);
        $this->runJob($posting);
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.payer_missing'], [$posting->fresh()->status, $posting->fresh()->error_code]);
        $this->assertSame([null, null], [$this->received[0][1]['payer_identification'], $this->received[0][1]['owner_order']]);

        // Another property's owner changes nothing.
        $this->property(cadastralCode: '02');
        $this->assertSame(1, FinancieroPosting::count());

        $owner = PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '900100', 'order' => '1']);
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null]);
        $this->runPending();

        $this->assertSame(['900100', 1, 1, 2], [last($this->received)[1]['payer_identification'], last($this->received)[1]['owner_order'], last($this->received)[1]['owner_total'], last($this->received)[1]['revision']]);

        // It is not refused any more, so the next change of the owner sends nothing.
        $owner->update(['name' => 'Otro nombre']);
        $this->assertSame(2, FinancieroPosting::count());
    }

    public function test_an_owner_without_an_identification_is_nobody_to_pay_it(): void
    {
        $property = $this->property(withOwner: false);
        $owner = PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '', 'order' => '1']);
        $posting = $this->recorder()->sync($this->invoice(property: $property));
        $this->answer = fn () => Http::response(['ok' => false, 'outcome' => null, 'code' => 'data.payer_missing'], 422);
        $this->runJob($posting);

        $owner->update(['identification_number' => '900100']);
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null]);
        $this->runPending();

        $this->assertSame([null, '900100'], array_column(array_column($this->received, 1), 'payer_identification'));
    }

    public function test_deleting_an_invoice_annuls_it(): void
    {
        $invoice = $this->invoice();

        $this->actingAs(OfficeUserFactory::new()->create(), 'office')
            ->delete(route('office.treasury.properties.invoices.destroy', [$invoice->property_id, $invoice->id]))
            ->assertRedirect(route('office.treasury.properties.invoices.index', $invoice->property_id));

        $this->assertTrue($invoice->fresh()->isAnnulled());
        $this->assertNotSame(7, Invoice::nextConsecutive());
        $this->runPending();
        $this->assertSame('N', $this->received[0][1]['state']);
    }

    public function test_the_postings_screen_shows_the_copies(): void
    {
        $invoice = $this->invoice();
        $this->recorder()->sync($invoice);
        $this->recorder()->syncNumber(99);
        $user = OfficeUserFactory::new()->create();

        $this->actingAs($user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['operation' => 'sync', 'source' => 'invoice']))
            ->assertInertia(fn ($page) => $page
                ->has('postings.data', 1)
                ->where('postings.data.0.document', 'Nro. 7')
                ->where('postings.data.0.source_label', 'Factura predial'));
        $this->actingAs($user, 'office')
            ->get(route('office.treasury.financiero_postings.show', FinancieroPosting::where('document_number', '99')->sole()))
            ->assertInertia(fn ($page) => $page->where('posting.document', 'Nro. 99'));
    }

    public function test_an_old_financiero_takes_the_content_and_then_the_state(): void
    {
        $posting = $this->onOldFinanciero(['ok' => true], ['ok' => true, 'state' => 'P']);

        $this->assertSame([self::CONTENT, self::STATE], array_column($this->received, 0));
        $this->assertSame(['consecutive' => 7, 'state' => 'P'], $this->received[1][1]);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
    }

    public function test_an_old_financiero_whose_state_call_fails_gets_both_again(): void
    {
        $posting = $this->onOldFinanciero(['ok' => true], ['error' => 'Internal'], stateStatus: 500);

        $this->assertSame([FinancieroPostingStatus::PENDING, 'temporary.internal'], [$posting->status, $posting->error_code]);

        $this->travelTo($posting->next_attempt_at);
        $this->answer = fn () => Http::response(['ok' => true]);
        $this->runJob($posting);

        $this->assertSame([self::CONTENT, self::STATE, self::CONTENT, self::STATE], array_column($this->received, 0));
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_an_old_financiero_that_refuses_the_content_of_a_paid_invoice_still_gets_its_state(): void
    {
        $posting = $this->onOldFinanciero(['error' => 'Missing field: payer_identification'], ['ok' => true], contentStatus: 422);

        $this->assertSame([self::CONTENT, self::STATE], array_column($this->received, 0));
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.payload_invalid', 'Missing field: payer_identification'], [$posting->status, $posting->error_code, $posting->last_error]);
    }

    public function test_an_old_financiero_that_refuses_the_content_of_an_open_invoice_gets_nothing_else(): void
    {
        $posting = $this->onOldFinanciero(['error' => 'Missing field'], ['ok' => true], contentStatus: 422, paid: false);

        $this->assertSame([self::CONTENT], array_column($this->received, 0));
        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->status);
    }

    public function test_an_old_financiero_that_is_down_is_not_told_the_state(): void
    {
        $posting = $this->onOldFinanciero(['error' => 'down'], ['ok' => true], contentStatus: 503);

        $this->assertSame([self::CONTENT], array_column($this->received, 0));
        $this->assertSame(FinancieroPostingStatus::PENDING, $posting->status);
    }

    public function test_an_old_financiero_only_gets_the_state_of_a_deleted_invoice(): void
    {
        $this->financieroSpeaks(contract: 0);
        $this->answer = fn () => Http::response(['error' => 'No liquidation 99.'], 404);

        $posting = $this->recorder()->syncNumber(99);
        $this->runJob($posting);

        $this->assertSame([[self::STATE, ['consecutive' => 99, 'state' => 'N']]], $this->received);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
        $this->assertFalse(FinancieroBridgeState::current()->isPaused());
    }

    public function test_a_financiero_updated_meanwhile_takes_it_in_one_call(): void
    {
        $this->financieroSpeaks(contract: 0);
        $posting = $this->recorder()->sync($this->invoice());
        $this->answer = fn () => Http::response(self::example('invoice_sync')['answers'][0]['body']);

        $this->runJob($posting);

        $this->assertSame([self::CONTENT], array_values(array_diff(array_column($this->received, 0), ['/api/health'])));
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_a_financiero_that_does_not_take_the_state_yet_gets_it_apart(): void
    {
        // It speaks the contract, but writes every copy as open and says so.
        $this->financieroSpeaks(capabilities: ['electronic_reversal']);
        $invoice = $this->invoice();
        $invoice->forceFill(['paid_at' => now()])->saveQuietly();
        $this->answer = fn (Request $request) => Http::response(['ok' => true, 'outcome' => 'synced', 'code' => null, 'state' => str_ends_with($request->url(), self::STATE) ? $request['state'] : 'S']);

        $posting = $this->recorder()->sync($invoice);
        $this->runJob($posting);

        $this->assertSame([self::CONTENT, self::STATE], array_column($this->received, 0));
        $this->assertSame(['consecutive' => 7, 'state' => 'P'], $this->received[1][1]);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);

        // Neither does it when its health is not known yet.
        $this->financieroSpeaks(contract: 0);
        $this->received = [];
        $this->runJob($this->recorder()->sync($invoice));
        $this->assertSame([self::CONTENT, self::STATE], array_slice(array_column($this->received, 0), 0, 2));

        $this->financieroSpeaks(capabilities: ['electronic_reversal']);
        $this->received = [];
        $this->runJob($this->recorder()->syncNumber(99));
        $this->assertSame([[self::STATE, ['consecutive' => 99, 'state' => 'N']]], $this->received);
    }

    public function test_a_worker_that_dies_before_recording_what_follows_a_restored_backup_leaves_it_to_the_sweep(): void
    {
        $first = $this->recorder()->sync($this->invoice());
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'superseded', 'code' => null, 'revision' => 5, 'skipped' => true]);
        $isBroken = true;
        FinancieroPosting::creating(function () use (&$isBroken): void {
            if ($isBroken) {
                throw new RuntimeException('the database went away');
            }
        });

        try {
            $this->runJob($first);
        } catch (RuntimeException) {
        }

        $isBroken = false;
        $this->assertNotSame(FinancieroPostingStatus::POSTED, $first->fresh()->status);

        $this->travel(FinancieroPosting::STALE_AFTER_MINUTES + 1)->minutes();
        $this->runJob($first);

        $this->assertSame(6, FinancieroPosting::where('status', FinancieroPostingStatus::PENDING)->sole()->booking_cycle);
    }

    public function test_a_copy_does_not_leave_while_a_change_of_its_invoice_is_being_recorded(): void
    {
        $invoice = $this->invoice();
        $posting = $this->recorder()->sync($invoice);
        $connection = DB::getDefaultConnection();
        config(['database.connections.worker' => config("database.connections.{$connection}")]);
        DB::connection('worker')->statement('set innodb_lock_wait_timeout = 1');

        DB::transaction(function () use ($invoice, $posting, $connection): void {
            app(PaymentReconciliationService::class)->markPaid($invoice);
            $this->assertSame(1, FinancieroPosting::count());

            try {
                DB::setDefaultConnection('worker');
                $this->runJob($posting);
                $this->fail('The worker took the copy before the change was committed.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
            } finally {
                DB::setDefaultConnection($connection);
                DB::purge('worker');
            }
        });

        $this->assertSame([], $this->received);
        $this->runJob($posting);
        $this->assertSame('P', $this->received[0][1]['state']);
    }

    public function test_a_locking_read_gives_the_current_row_on_every_connection(): void
    {
        foreach (['mysql', DB::getDefaultConnection()] as $connection) {
            $setting = DB::connection($connection)->selectOne("show session variables like 'innodb_snapshot_isolation'");

            $this->assertNotSame('ON', $setting?->Value, $connection);
        }
    }

    /**
     * A newer MariaDB refuses to lock a row that changed since the transaction
     * started reading unless the connection asks it not to, and the worker's
     * rows change while an invoice just issued is paid or annulled at once.
     *
     * @param  class-string<Model>  $written  what is saved right before the copy is asked for
     * @param  callable(Invoice): mixed  $change
     * @param  callable(Invoice): Model|null  $before  what stands before the change, which is made on it instead
     */
    #[DataProvider('changesThatMeetTheWorker')]
    public function test_a_change_that_meets_the_worker_on_the_copys_row_is_recorded(string $written, callable $change, string $state, ?callable $before = null): void
    {
        $invoice = $this->invoice();
        $subject = $before === null ? $invoice : $before($invoice);
        $posting = $this->recorder()->sync($invoice);
        $revision = $posting->booking_cycle;
        config(['database.connections.worker' => config('database.connections.'.DB::getDefaultConnection())]);
        $hasMet = false;
        $written::updated(function () use ($posting, &$hasMet): void {
            if (! $hasMet) {
                $hasMet = true;
                DB::connection('worker')->table('financiero_postings')->where('id', $posting->id)->update(['status' => 'posted', 'attempts' => 1]);
            }
        });

        try {
            $change($subject);
        } finally {
            DB::purge('worker');
        }

        $this->assertTrue($hasMet);
        $this->assertSame($revision + 1, FinancieroPosting::where('operation', FinancieroPostingOperation::SYNC)->max('booking_cycle'));
        $this->runPending();
        $this->assertSame($state, last($this->received)[1]['state']);
    }

    /**
     * @return array<string, array{0: class-string<Model>, 1: callable(Model): mixed, 2: string, 3?: callable(Invoice): Model}>
     */
    public static function changesThatMeetTheWorker(): array
    {
        $payment = function (Invoice $invoice): ElectronicPayment {
            $payment = ElectronicPayment::fromPayable($invoice, ['provider' => 'ecollect', 'currency' => 'COP']);
            $payment->save();

            return $payment;
        };
        $succeeded = function (Invoice $invoice) use ($payment): ElectronicPayment {
            $payment = $payment($invoice);
            $payment->updateStatus(TransactionStatus::SUCCEEDED);

            return $payment;
        };

        return [
            'gateway payment' => [PropertyRecord::class, fn (ElectronicPayment $payment) => $payment->updateStatus(TransactionStatus::SUCCEEDED), 'P', $payment],
            'gateway payment undone' => [PropertyRecord::class, fn (ElectronicPayment $payment) => $payment->updateStatus(TransactionStatus::DECLINED), 'S', $succeeded],
            'cash receipt reversed' => [PropertyRecord::class, fn (PaymentReceipt $receipt) => $receipt->reverse(), 'S', fn (Invoice $invoice) => PaymentReceipt::record($invoice, 1000)],
            'cash receipt' => [PropertyRecord::class, fn (Invoice $invoice) => PaymentReceipt::record($invoice, 1000), 'P'],
            'annulment' => [Invoice::class, fn (Invoice $invoice) => $invoice->annul(), 'N'],
        ];
    }

    /**
     * Sends the copy of an invoice to a Financiero from before the contract.
     *
     * @param  array<string, mixed>  $content  its answer to the content
     * @param  array<string, mixed>  $state  its answer to the state
     */
    private function onOldFinanciero(array $content, array $state, int $contentStatus = 200, int $stateStatus = 200, bool $paid = true): FinancieroPosting
    {
        $this->financieroSpeaks(contract: 0);
        $invoice = $this->invoice();
        $invoice->forceFill(['paid_at' => $paid ? now() : null])->saveQuietly();
        $posting = $this->recorder()->sync($invoice);
        $this->answer = fn (Request $request) => str_ends_with($request->url(), self::STATE)
            ? Http::response($state, $stateStatus)
            : Http::response($content, $contentStatus);

        $this->runJob($posting);

        return $posting->fresh();
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    private function invoice(string $class = Invoice::class, mixed $property = null): Invoice|AuthorizedInvoice
    {
        $property ??= $this->property();
        $invoice = $class::create(['property_id' => $property->id, 'consecutive' => 7, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);
        $invoice->assessments()->attach($this->assessment($property, 2024));

        return $invoice->refresh();
    }

    private function assessment(mixed $property, int $year): Assessment
    {
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => $year]);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year]);
        $assessment = Assessment::forceCreate(['fiscal_year' => $year, 'total_value' => 1000, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 1000, 'net_value' => 1000, 'total' => 1000, 'assessment_id' => $assessment->id]);

        return $assessment;
    }

    private function property(bool $withOwner = true, string $cadastralCode = '01'): mixed
    {
        $property = PropertyFactory::new()->create(['cadastral_code' => $cadastralCode]);

        if ($withOwner) {
            PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '900100', 'order' => '1']);
        }

        return $property;
    }

    private function recorder(): FinancieroPostingRecorder
    {
        return app(FinancieroPostingRecorder::class);
    }

    private function runPending(): void
    {
        FinancieroPosting::where('operation', FinancieroPostingOperation::SYNC)
            ->where('status', FinancieroPostingStatus::PENDING)
            ->get()
            ->each(fn (FinancieroPosting $posting) => $this->runJob($posting));
    }

    private function runJob(FinancieroPosting $posting): void
    {
        app()->call([(new ProcessFinancieroPosting($posting))->withFakeQueueInteractions(), 'handle']);
    }
}

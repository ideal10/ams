<?php

namespace Tests\Bridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroDifferences;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Bridge\Support\MakesDocuments;

/**
 * The connection is cut while AMS tells Financiero something, before it
 * arrives or after it was done: the books end as if nothing had happened.
 */
#[Group('bridge')]
class LostAnswersTest extends BridgeTestCase
{
    use MakesDocuments;

    /**
     * @param  callable(self): Model  $book
     */
    #[DataProvider('bookings')]
    public function test_a_booking_and_its_reversal_go_through_once(string $endpoint, callable $book, string $cut): void
    {
        $this->toFinanciero->{$cut}($endpoint);
        $document = $book($this);
        $this->work();
        $this->assertSame($cut === 'loseNextAnswerFrom', $this->balances() !== []);

        $this->travel(1)->minutes();
        $this->work();
        $booked = $this->balances();
        $this->assertSame(0, array_sum($booked));
        $this->assertNotSame([], $booked);
        $this->assertSame([['1']], array_map(array_values(...), $this->financiero->rows('SELECT COUNT(*) FROM ams_registro_contable')));

        $this->toFinanciero->{$cut}("{$endpoint}-reversal");
        $this->undo($document);
        $this->work();
        $this->assertSame($cut === 'loseNextAnswerFrom' ? [] : $booked, $this->balances());

        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @return iterable<string, array{string, callable(self): Model, string}>
     */
    public static function bookings(): iterable
    {
        $bookings = [
            'online payment' => ['/electronic-payment-voucher', fn (self $test): ElectronicPayment => $test->payOnline($test->invoice())],
            'agreement payment' => ['/agreement-payment-voucher', fn (self $test): AgreementPayment => $test->payAgreement()],
            'forgiveness' => ['/forgiveness-voucher', fn (self $test): Forgiveness => $test->forgiveness()],
            'exemption' => ['/exemption-voucher', fn (self $test): Exemption => $test->exemption(ExemptionKind::EXEMPTION)],
        ];

        foreach ($bookings as $name => $booking) {
            yield "{$name}, the calls are lost" => [...$booking, 'loseNextCallTo'];
            yield "{$name}, the answers are lost" => [...$booking, 'loseNextAnswerFrom'];
        }
    }

    /**
     * The payment is undone before AMS learns whether it was booked. Its
     * reversal waits until the booking can no longer be on its way.
     */
    #[DataProvider('cuts')]
    public function test_a_payment_undone_while_its_booking_is_in_doubt_leaves_nothing_in_the_books(string $cut): void
    {
        $this->toFinanciero->{$cut}('/electronic-payment-voucher');
        $payment = $this->payOnline($this->invoice());
        $this->work();

        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame(FinancieroPostingStatus::PENDING, FinancieroPosting::query()->where('type', 'electronic_payment_voucher_reversal')->sole()->status);

        $this->travel(16)->minutes();
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertSame(['S'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    #[DataProvider('cuts')]
    public function test_the_last_state_of_an_invoice_wins(string $cut): void
    {
        $this->toFinanciero->{$cut}('/property-tax-liquidations');
        $invoice = $this->invoice();
        $this->work();
        $invoice->annul();
        $this->work();

        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame(['N'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /**
     * The invoice is annulled while a worker takes its copy, on two real
     * connections: the worker waits for that change to end, and so sends it.
     */
    public function test_a_worker_reads_the_invoice_only_once_its_change_is_committed(): void
    {
        $invoice = $this->invoice();
        // `annul()` opens a transaction of its own inside this one.
        DB::beginTransaction();
        $invoice->annul();

        $worker = $this->startWorker();
        $this->waitUntil(fn (): bool => ! $worker->isRunning() || DB::selectOne("SELECT COUNT(*) AS waiting FROM information_schema.innodb_trx WHERE trx_state = 'LOCK WAIT'")->waiting > 0);
        $this->assertTrue($worker->isRunning(), 'The worker did not wait: '.$worker->getOutput().$worker->getErrorOutput());
        $this->assertSame([], $this->copies());

        DB::commit();
        $worker->wait();

        $this->assertSame(['N'], array_column($this->copies(), 'estado'));
        $this->work();
        $this->assertEverythingIsTold();
    }

    /** Two workers find the same voucher due: one sends it, and the other leaves it. */
    public function test_two_workers_book_a_payment_once(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $payment = $this->payOnline($invoice);
        $voucher = FinancieroPosting::query()->where('postable_id', $payment->id)->sole();

        foreach (range(1, 6) as $ignored) {
            ProcessFinancieroPosting::dispatch($voucher);
        }

        $workers = [$this->startWorker(), $this->startWorker(), $this->startWorker()];
        array_walk($workers, fn (Process $worker) => $worker->wait());

        $this->assertSame([1, 1], [$voucher->refresh()->attempts, $voucher->attemptLog()->count()]);
        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->work();
        $this->assertEverythingIsTold();
    }

    /**
     * A booking went through without AMS knowing, and staff annulled its
     * voucher in Financiero before it was asked again. The advice for that
     * refusal is to approve it in the comparison.
     */
    public function test_a_booking_in_doubt_that_was_annulled_there_is_booked_again_once_approved(): void
    {
        $this->toFinanciero->loseNextAnswerFrom('/electronic-payment-voucher');
        $invoice = $this->invoice();
        $this->payOnline($invoice);
        $this->work();
        $this->financiero->books->exec("UPDATE comprobante_cab SET estado = '0'");
        $this->financiero->books->exec("UPDATE tesoreciboscaja SET estado = 'N'");
        $this->travel(1)->minutes();
        $this->work();
        $refused = FinancieroPosting::query()->where('type', 'electronic_payment_voucher')->sole();
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.booking_reversed'], [$refused->status, $refused->error_code]);

        $this->assertSame(['booking_reversed_only_there'], array_column($this->compareTomorrow(), 0));
        app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), $this->user);
        $this->work();

        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertEverythingIsTold();
    }

    /** The worker died and the jobs are gone: what is pending is found again. */
    public function test_what_lost_its_job_is_sent_by_the_sweep(): void
    {
        $invoice = $this->invoice();
        $this->payOnline($invoice);
        $this->app['queue']->connection()->clear('financiero');
        $this->work();
        $this->assertSame([], $this->copies());

        $this->maintain(afterMinutes: 11);

        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /** An account nobody set up stops the entity until it is. */
    public function test_a_missing_account_pauses_and_what_waited_is_booked_once_it_is_set_up(): void
    {
        $this->financiero->books->exec("UPDATE conceptoscontables_det SET estado = 'N'");
        $paid = $this->invoice(7);
        $this->payOnline($paid);
        $this->work();
        $this->invoice(8);
        $this->work();
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertBooked([]);

        $this->financiero->books->exec("UPDATE conceptoscontables_det SET estado = 'S'");
        $this->maintain(afterMinutes: 6);

        $this->assertBooked([$this->pesos($paid->amount)]);
        $this->assertSame(['P', 'S'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuts(): array
    {
        return ['the call' => ['loseNextCallTo'], 'the answer' => ['loseNextAnswerFrom']];
    }

    /**
     * A worker that is another process, with its own connections.
     */
    private function startWorker(): Process
    {
        $worker = new Process(
            [(new PhpExecutableFinder)->find(), base_path('artisan'), 'queue:work', 'database', '--queue=financiero', '--stop-when-empty', '--sleep=0'],
            base_path(),
            [
                'QUEUE_CONNECTION' => 'database',
                'LOG_CHANNEL' => 'stderr',
                'DB_DATABASE' => config('database.connections.mysql.database'),
                'FINANCIERO_APP_SCHEME' => 'http',
                'FINANCIERO_APP_HOST' => 'localhost',
                'FINANCIERO_APP_PORT' => (string) $this->toFinanciero->port(),
            ],
            timeout: 60,
        );
        $worker->start();

        return $worker;
    }

    /**
     * @param  callable(): bool  $isSo
     */
    private function waitUntil(callable $isSo): void
    {
        for ($attempt = 0; $attempt < 200 && ! $isSo(); $attempt++) {
            usleep(50_000);
        }
    }

    private function payAgreement(): AgreementPayment
    {
        $agreement = $this->agreement([100]);
        $installment = $agreement->installments()->sole();

        return AgreementPayment::record($agreement, [$installment->id => MoneyFactory::toDecimalString($installment->amount)], officeUserId: $this->user->id);
    }

    private function undo(Model $document): void
    {
        match (true) {
            $document instanceof ElectronicPayment => $document->updateStatus(TransactionStatus::CANCELLED),
            $document instanceof AgreementPayment => $document->reverse(),
            default => app(PropertyTaxSettlementDocumentService::class)->annul($document),
        };
    }
}

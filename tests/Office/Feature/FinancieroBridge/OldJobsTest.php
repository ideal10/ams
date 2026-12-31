<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

/**
 * Jobs as the release before the bridge left them in the queue still do their
 * work: each is read back as it was stored, not built here.
 */
class OldJobsTest extends TenantTestCase
{
    private const string ID = '01JGF0000000000000000000ID';

    private const string INVOICE = 'O:51:"App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation":16:{s:5:"tries";i:5;s:18:"invoiceConsecutive";i:7;s:3:"job";N;s:10:"connection";N;s:5:"queue";N;s:12:"messageGroup";N;s:12:"deduplicator";N;s:13:"debounceOwner";s:0:"";s:15:"uniqueLockOwner";s:0:"";s:5:"delay";N;s:11:"afterCommit";b:1;s:10:"middleware";a:0:{}s:7:"chained";a:0:{}s:15:"chainConnection";N;s:10:"chainQueue";N;s:19:"chainCatchCallbacks";N;}';

    private const string ELECTRONIC_PAYMENT = 'O:53:"App\Office\Jobs\Treasury\PostElectronicPaymentVoucher":2:{s:17:"electronicPayment";O:45:"Illuminate\Contracts\Database\ModelIdentifier":5:{s:5:"class";s:44:"App\Office\Models\Treasury\ElectronicPayment";s:2:"id";s:26:"01JGF0000000000000000000ID";s:9:"relations";a:0:{}s:10:"connection";N;s:15:"collectionClass";N;}s:11:"afterCommit";b:1;}';

    private const string AGREEMENT_PAYMENT_REVERSAL = 'O:52:"App\Office\Jobs\Treasury\PostAgreementPaymentVoucher":3:{s:7:"payment";O:45:"Illuminate\Contracts\Database\ModelIdentifier":5:{s:5:"class";s:55:"App\Office\Models\Treasury\PropertyTax\AgreementPayment";s:2:"id";s:26:"01JGF0000000000000000000ID";s:9:"relations";a:0:{}s:10:"connection";N;s:15:"collectionClass";N;}s:8:"reversal";b:1;s:11:"afterCommit";b:1;}';

    private const string FORGIVENESS = 'O:46:"App\Office\Jobs\Treasury\PostSettlementVoucher":3:{s:8:"document";O:45:"Illuminate\Contracts\Database\ModelIdentifier":5:{s:5:"class";s:50:"App\Office\Models\Treasury\PropertyTax\Forgiveness";s:2:"id";s:26:"01JGF0000000000000000000ID";s:9:"relations";a:0:{}s:10:"connection";N;s:15:"collectionClass";N;}s:8:"reversal";b:0;s:11:"afterCommit";b:1;}';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_an_invoices_job_brings_its_copy_in_line(): void
    {
        $this->handleStored(self::INVOICE);
        $this->assertSame(['invoice_sync_deleted', 'invoice:7:sync:1'], [FinancieroPosting::sole()->type, FinancieroPosting::sole()->idempotency_key]);

        FinancieroPosting::query()->delete();
        $this->invoice(7);
        $this->handleStored(self::INVOICE);
        $this->assertSame(['invoice_sync', 'invoice:7:sync:1'], [FinancieroPosting::sole()->type, FinancieroPosting::sole()->idempotency_key]);
    }

    /**
     * @param  callable(self): Model  $document
     */
    #[DataProvider('bookings')]
    public function test_a_bookings_job_hands_it_to_the_posting_log(string $job, callable $document, string $type, string $operation): void
    {
        $document($this);
        FinancieroPosting::query()->delete();

        $this->handleStored($job);

        $posting = FinancieroPosting::sole();
        $this->assertSame([$type, self::ID, FinancieroPostingStatus::PENDING], [$posting->type, $posting->postable_id, $posting->status]);
        $this->assertStringEndsWith(":{$operation}:0", $posting->idempotency_key);
    }

    /**
     * @return array<string, array{string, callable(self): Model, string, string}>
     */
    public static function bookings(): array
    {
        return [
            'electronic payment' => [self::ELECTRONIC_PAYMENT, fn (self $test): Model => $test->electronicPayment(), 'electronic_payment_voucher', 'voucher'],
            'agreement payment reversal' => [self::AGREEMENT_PAYMENT_REVERSAL, fn (self $test): Model => $test->agreementPayment(['reversed_at' => now()]), 'agreement_payment_voucher_reversal', 'voucher_reversal'],
            'forgiveness' => [self::FORGIVENESS, fn (self $test): Model => $test->settlement(Forgiveness::class, ['years' => [2024]]), 'forgiveness_voucher', 'voucher'],
        ];
    }

    /**
     * The backfill runs once, right after the deploy, for every entity. What
     * was annulled in between was already told to Financiero.
     */
    public function test_the_backfill_covers_every_kind_of_document_whatever_happened_since_the_deploy(): void
    {
        $synced = ['financiero_synced_at' => now()];
        $documents = [
            $this->electronicPayment(['service_data' => [['action' => 'financiero_voucher', 'data' => ['posted' => true]]]]),
            $this->agreementPayment($synced),
            $this->settlement(Forgiveness::class, $synced + ['years' => [2024]]),
            $this->settlement(Exemption::class, $synced + ['kind' => ExemptionKind::EXONERATION]),
        ];
        FinancieroPosting::query()->delete();

        // One that was withdrawn before the backfill has its reversal already, and gets no voucher.
        $withdrawn = $this->agreementPayment($synced, id: '01JGF00000000000000000WITH');
        FinancieroPosting::query()->delete();
        $withdrawn->reverse();
        $this->assertStringEndsWith(':voucher_reversal:0', FinancieroPosting::sole()->idempotency_key);

        foreach (range(1, 2) as $run) {
            $this->artisan('treasury:backfill-financiero-postings')->assertExitCode(0);
            tenancy()->initialize($this->tenant);

            foreach ($documents as $document) {
                $posting = FinancieroPosting::where('postable_type', $document->getMorphClass())->where('postable_id', $document->getKey())->sole();
                $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status, $document::class);
            }

            $this->assertSame(5, FinancieroPosting::count());
        }
    }

    private function handleStored(string $job): void
    {
        app()->call([unserialize($job), 'handle']);
    }

    private function invoice(int $consecutive): Invoice
    {
        return Invoice::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => $consecutive, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function electronicPayment(array $attributes = []): ElectronicPayment
    {
        $invoice = $this->invoice(1);

        return tap((new ElectronicPayment)->forceFill(['id' => self::ID, 'status' => TransactionStatus::SUCCEEDED, 'provider' => 'ecollect', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass(), ...$attributes]))->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function agreementPayment(array $attributes = [], string $id = self::ID): AgreementPayment
    {
        $agreement = Agreement::create(['consecutive' => Agreement::count() + 1, 'total_amount' => 1000, 'years' => [2024], 'agreed_at' => now()]);

        return tap((new AgreementPayment)->forceFill(['id' => $id, 'agreement_id' => $agreement->id, 'consecutive' => AgreementPayment::nextConsecutive(), 'amount' => 400, ...$attributes]))->save();
    }

    /**
     * @template T of Forgiveness|Exemption
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $attributes
     * @return T
     */
    private function settlement(string $class, array $attributes = []): Forgiveness|Exemption
    {
        return tap((new $class)->forceFill(['id' => self::ID, 'property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, ...$attributes]))->save();
    }
}

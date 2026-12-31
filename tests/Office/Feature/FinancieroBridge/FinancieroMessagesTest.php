<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Treasury\Financiero\FinancieroPostingHandlers;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\FinancieroPostingHandler;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

/**
 * What leaves AMS looks like the example files, and each answer they list ends
 * where the contract says.
 */
class FinancieroMessagesTest extends TenantTestCase
{
    use ReadsBridgeExamples;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->financieroSpeaks();
        $this->updateEntitySettings(['bank_account' => '11100501']);
        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');
    }

    /**
     * @param  class-string<BridgeMessage>  $class
     */
    #[DataProvider('messages')]
    public function test_each_listed_answer_leads_to_its_state(string $class): void
    {
        $example = self::example($class::TYPE);
        $message = new $class(...collect($example['request'])->mapWithKeys(fn (mixed $value, string $key): array => [Str::camel($key) => $value])->all());
        $this->sendAlways($message);

        foreach ($example['answers'] as $answer) {
            FinancieroPosting::query()->delete();
            $this->resetPause();
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response($answer['body'], $answer['status'])]);

            $posting = $this->posting($class, $example['headers']['Idempotency-Key']);
            app()->call([(new ProcessFinancieroPosting($posting))->withFakeQueueInteractions(), 'handle']);
            $posting->refresh();

            $code = $answer['body']['code'];
            $isSimulation = $answer['body']['outcome'] === 'would_book';
            $expected = match (true) {
                $isSimulation => FinancieroPostingStatus::PENDING,
                $code === null => FinancieroPostingStatus::POSTED,
                str_starts_with($code, 'data.') => FinancieroPostingStatus::FAILED,
                default => FinancieroPostingStatus::PENDING,
            };
            $context = $class::TYPE.": {$answer['name']}";

            $this->assertSame($expected, $posting->status, $context);
            $this->assertSame($isSimulation ? 'temporary.unreadable' : $code, $posting->error_code, $context);
            $this->assertSame(str_starts_with((string) $code, 'config.'), FinancieroBridgeState::current()->isPaused(), $context);
            $this->assertSame($isSimulation || str_starts_with((string) $code, 'temporary.'), $posting->next_attempt_at !== null, $context);
            $this->assertSame($example['content_hash'], $posting->content_hash, $context);

            $attempt = $posting->attemptLog()->sole();
            $this->assertSame([$answer['status'], $posting->error_code], [$attempt->http_status, $attempt->error_code], $context);
            $this->assertSame($example['request'], $attempt->payload, $context);
        }

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), $example['path'])
            && $request->header('Idempotency-Key') === [$example['headers']['Idempotency-Key']]
            && $request->header('X-Bridge-Contract') === ['1']
            && $request->header('X-Correlation-Id') === [$posting->correlation_id]
            && $request->data() === $example['request']);
    }

    /**
     * @return array<string, array{class-string<BridgeMessage>}>
     */
    public static function messages(): array
    {
        return ContractTest::messages();
    }

    /**
     * @param  callable(self): Model  $document
     */
    #[DataProvider('documents')]
    public function test_what_is_built_from_a_document_has_the_shape_of_its_example(string $voucher, string $reversal, callable $document): void
    {
        Queue::fake();
        $postable = $document($this);
        $recorder = app(FinancieroPostingRecorder::class);
        $handlers = app(FinancieroPostingHandlers::class);

        foreach ([[$voucher, FinancieroPostingOperation::VOUCHER], [$reversal, FinancieroPostingOperation::VOUCHER_REVERSAL]] as [$type, $operation]) {
            $posting = $recorder->queue($postable, $operation);
            $this->assertSame($type, $posting->type);
            $this->assertSame('out', $posting->direction);

            $message = $handlers->for($posting)->message($posting);

            $this->assertInstanceOf(Contract::message($type), $message);
            $this->assertSame(self::shape(self::example($type)['request']), self::shape($message->body()));
        }

        $this->assertSame(1, preg_match('/^[a-z_]+:[0-9a-z]{26}:voucher_reversal:0$/i', $posting->idempotency_key));
    }

    /**
     * @return array<string, array{string, string, callable(self): Model}>
     */
    public static function documents(): array
    {
        return [
            'electronic payment' => ['electronic_payment_voucher', 'electronic_payment_voucher_reversal', fn (self $test): Model => $test->electronicPayment($test->invoice())],
            'ICA electronic payment' => ['ica_electronic_payment_voucher', 'electronic_payment_voucher_reversal', fn (self $test): Model => $test->electronicPayment(IcaPayment::factory()->create())],
            'agreement payment' => ['agreement_payment_voucher', 'agreement_payment_voucher_reversal', fn (self $test): Model => $test->agreementPayment()],
            'forgiveness' => ['forgiveness_voucher', 'forgiveness_voucher_reversal', fn (self $test): Model => $test->withAssessment(Forgiveness::create(['property_id' => $test->property()->id, 'consecutive' => 1, 'years' => [2024], 'amount' => 1000]))],
            'exemption' => ['exemption_voucher', 'exemption_voucher_reversal', fn (self $test): Model => $test->withAssessment(Exemption::create(['property_id' => $test->property()->id, 'consecutive' => 1, 'amount' => 1000, 'kind' => ExemptionKind::EXONERATION]))],
        ];
    }

    private function sendAlways(BridgeMessage $message): void
    {
        $handler = new class($message) implements FinancieroPostingHandler
        {
            public function __construct(private BridgeMessage $message) {}

            public function supports(FinancieroPosting $posting): bool
            {
                return true;
            }

            public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): BridgeMessage
            {
                return $this->message;
            }

            public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void {}
        };

        $this->mock(FinancieroPostingHandlers::class, fn ($mock) => $mock->shouldReceive('for')->andReturn($handler));
    }

    /**
     * @param  class-string<BridgeMessage>  $class
     */
    private function posting(string $class, string $key): FinancieroPosting
    {
        return FinancieroPosting::create([
            'type' => $class::TYPE,
            'operation' => str_ends_with($class::TYPE, '_reversal') ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER,
            'status' => FinancieroPostingStatus::PENDING,
            'idempotency_key' => $key,
        ]);
    }

    private function resetPause(): void
    {
        FinancieroBridgeState::current()->update(['paused_at' => null, 'paused_code' => null, 'paused_message' => null, 'paused_by_posting_id' => null]);
    }

    private function property(): Model
    {
        $property = PropertyFactory::new()->create(['cadastral_code' => '010203']);
        PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '900100']);

        return $property;
    }

    private function invoice(): Model
    {
        return $this->withAssessment(Invoice::create(['property_id' => $this->property()->id, 'consecutive' => 1, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]));
    }

    private function electronicPayment(Model $payable): Model
    {
        return ElectronicPayment::create(['status' => 'succeeded', 'provider' => 'ecollect', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $payable->getKey(), 'payable_type' => $payable->getMorphClass()]);
    }

    private function agreementPayment(): Model
    {
        $agreement = $this->withAssessment(Agreement::create(['property_id' => $this->property()->id, 'consecutive' => 3, 'total_amount' => 1000, 'years' => [2024], 'agreed_at' => now()]));
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);
        $payment = AgreementPayment::record($agreement, [$installment->id => 1000], syncToFinanciero: false);
        FinancieroPosting::query()->delete();

        return $payment;
    }

    private function withAssessment(Model $document): Model
    {
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $record = PropertyRecordFactory::new()->for($document->property)->create(['fiscal_year' => 2024]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2024, 'total_value' => 1000, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 1000, 'net_value' => 1000, 'total' => 1000, 'assessment_id' => $assessment->id]);
        $document->assessments()->attach($assessment);

        return $document;
    }
}

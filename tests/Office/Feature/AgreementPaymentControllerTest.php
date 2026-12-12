<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class AgreementPaymentControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    private Property $property;

    private Agreement $agreement;

    private AgreementInstallment $installmentOne;

    private AgreementInstallment $installmentTwo;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        Http::fake();

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->property = PropertyFactory::new()->create();

        $record = PropertyRecordFactory::new()->for($this->property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $conceptRate = $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);

        AssessmentDetail::forceCreate([
            'type' => 'property',
            'value' => 1000,
            'net_value' => 1000,
            'total' => 1000,
            'concept_rate_id' => $conceptRate->id,
            'assessment_id' => $assessment->id,
        ]);

        $accountStatement = AccountStatement::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        $this->agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $this->agreement->assessments()->attach($assessment);

        $this->installmentOne = $this->agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 500]);
        $this->installmentTwo = $this->agreement->installments()->create(['number' => 2, 'due_date' => now()->addMonths(2), 'amount' => 500]);
    }

    /**
     * @return array<string, string>
     */
    private function collection(): array
    {
        return ['payment_method' => 'cash', 'paid_on' => '2026-10-21'];
    }

    public function test_create_renders_with_unpaid_installments(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.payments.create', [$this->property, $this->agreement]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/agreements/payments/Create')
            ->has('installments', 2));
    }

    public function test_store_records_payment_and_marks_installment_paid(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                ],
                ...$this->collection(),
            ]);

        $payment = AgreementPayment::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.agreements.show', [$this->property, $this->agreement]));

        $this->assertSame($this->agreement->id, $payment->agreement_id);
        $this->assertSame($this->user->id, $payment->office_user_id);
        $this->assertNotNull($this->installmentOne->fresh()->paid_at);
        $this->assertNull($this->installmentTwo->fresh()->paid_at);
        $this->assertNull($this->agreement->fresh()->paid_at);
    }

    public function test_store_marks_agreement_paid_when_all_installments_covered(): void
    {
        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                    ['id' => $this->installmentTwo->id, 'amount' => 500],
                ],
                ...$this->collection(),
            ]);

        $this->assertNotNull($this->agreement->fresh()->paid_at);
    }

    public function test_reverse_unmarks_installment_paid(): void
    {
        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                ],
                ...$this->collection(),
            ]);

        $payment = AgreementPayment::firstOrFail();

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.reverse', [$this->property, $this->agreement, $payment]));

        $response->assertRedirect();
        $this->assertNull($this->installmentOne->fresh()->paid_at);
        $this->assertNotNull($payment->fresh()->reversed_at);
    }

    public function test_store_keeps_the_collection_details_and_queues_the_financiero_voucher(): void
    {
        Queue::fake();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [['id' => $this->installmentOne->id, 'amount' => 500]],
                'payment_method' => 'bank',
                'bank_account' => '1110050001',
                'paid_on' => '2026-10-21',
                'concept' => 'Abono de prueba',
            ])
            ->assertSessionHasNoErrors();

        $payment = AgreementPayment::firstOrFail();

        $this->assertSame('bank', $payment->payment_method);
        $this->assertSame('1110050001', $payment->bank_account);
        $this->assertSame('2026-10-21', $payment->paid_on->toDateString());
        $this->assertSame('Abono de prueba', $payment->concept);
        $this->assertSame([], $payment->settled_years);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->operation === FinancieroPostingOperation::VOUCHER && $job->posting->postable_id === $payment->id);
    }

    public function test_store_requires_a_bank_account_when_paying_by_bank(): void
    {
        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [['id' => $this->installmentOne->id, 'amount' => 500]],
                'payment_method' => 'bank',
                'paid_on' => '2026-10-21',
            ])
            ->assertSessionHasErrors('bank_account');

        $this->assertSame(0, AgreementPayment::count());
    }

    public function test_a_payment_that_covers_the_fiscal_year_marks_it_settled(): void
    {
        Queue::fake();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [['id' => $this->installmentOne->id, 'amount' => 500]],
                ...$this->collection(),
            ]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [['id' => $this->installmentTwo->id, 'amount' => 500]],
                ...$this->collection(),
            ]);

        $this->assertSame([], AgreementPayment::orderBy('consecutive')->first()->settled_years);
        $this->assertSame([2024], AgreementPayment::orderByDesc('consecutive')->first()->settled_years);
    }

    public function test_only_the_latest_active_payment_can_be_reversed(): void
    {
        Queue::fake();

        $first = AgreementPayment::record($this->agreement, [$this->installmentOne->id => 500]);
        $second = AgreementPayment::record($this->agreement, [$this->installmentTwo->id => 500]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.reverse', [$this->property, $this->agreement, $first]))
            ->assertSessionHas('office.error');
        $this->assertNull($first->fresh()->reversed_at);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.reverse', [$this->property, $this->agreement, $second]));
        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.payments.reverse', [$this->property, $this->agreement, $first]));

        $this->assertNotNull($first->fresh()->reversed_at);
    }

    public function test_reversing_a_synced_payment_queues_the_financiero_reversal(): void
    {
        Queue::fake();

        $payment = AgreementPayment::record($this->agreement, [$this->installmentOne->id => 500]);
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::POSTED]);

        $payment->reverse();

        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job) => $job->posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL);
    }

    public function test_reversing_a_payment_that_never_reached_financiero_queues_nothing_extra(): void
    {
        Queue::fake();

        $payment = AgreementPayment::record($this->agreement, [$this->installmentOne->id => 500], syncToFinanciero: false);
        $payment->reverse();

        Queue::assertNothingPushed();
    }
}

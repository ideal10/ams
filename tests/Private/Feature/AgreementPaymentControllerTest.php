<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class AgreementPaymentControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    private Property $property;

    private Agreement $agreement;

    private AgreementInstallment $installmentOne;

    private AgreementInstallment $installmentTwo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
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

    public function test_create_renders_with_unpaid_installments(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.agreements.payments.create', [$this->property, $this->agreement]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/agreements/payments/Create')
            ->has('installments', 2));
    }

    public function test_store_records_payment_and_marks_installment_paid(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                ],
            ]);

        $payment = AgreementPayment::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.agreements.show', [$this->property, $this->agreement]));

        $this->assertSame($this->agreement->id, $payment->agreement_id);
        $this->assertSame($this->user->id, $payment->private_user_id);
        $this->assertNotNull($this->installmentOne->fresh()->paid_at);
        $this->assertNull($this->installmentTwo->fresh()->paid_at);
        $this->assertNull($this->agreement->fresh()->paid_at);
    }

    public function test_store_marks_agreement_paid_when_all_installments_covered(): void
    {
        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                    ['id' => $this->installmentTwo->id, 'amount' => 500],
                ],
            ]);

        $this->assertNotNull($this->agreement->fresh()->paid_at);
    }

    public function test_reverse_unmarks_installment_paid(): void
    {
        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.agreements.payments.store', [$this->property, $this->agreement]), [
                'installments' => [
                    ['id' => $this->installmentOne->id, 'amount' => 500],
                ],
            ]);

        $payment = AgreementPayment::firstOrFail();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.agreements.payments.reverse', [$this->property, $this->agreement, $payment]));

        $response->assertRedirect();
        $this->assertNull($this->installmentOne->fresh()->paid_at);
        $this->assertNotNull($payment->fresh()->reversed_at);
    }
}
